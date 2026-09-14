<?php
declare(strict_types=1);

namespace App\Services;

use DomainException;
use PDO;
use Throwable;

/** Creates every usable, directed, loop-free segment chain without external routing. */
final class IntermodalConnectionGenerationService
{
    private const MAX_PATHS = 10000;
    private const MAX_VISITS = 50000;
    private const MAX_SECONDS = 10;

    public function __construct(private readonly IntermodalConnectionService $catalog = new IntermodalConnectionService()) {}

    /** @return array{created:int,existing:int,usable_segments:int,excluded_segments:int,disconnected_junctions:int,junction_terminals:array<int,string>} */
    public function generate(PDO $pdo, int $userId): array
    {
        if ($pdo->inTransaction()) { throw new DomainException('Die Erstellung benötigt eine eigene Transaktion.'); }
        $lock = null;
        try {
            // Serialize generators across workers. No schema change or server-wide table lock.
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $lock = 'intermodal-connections:'.sha1((string)$pdo->query('SELECT DATABASE()')->fetchColumn());
                $stmt = $pdo->prepare('SELECT GET_LOCK(:name,0)');
                $stmt->execute(['name'=>$lock]);
                if ((int)$stmt->fetchColumn() !== 1) {
                    $lock = null;
                    throw new DomainException('Bahnverbindungen werden bereits erstellt. Bitte anschließend neu laden.');
                }
            }
            $pdo->beginTransaction();
            // Lock the input snapshot against edits until its derived rows are committed.
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                foreach (['offer_intermodal_terminals','offer_intermodal_rail_segments','offer_intermodal_connections'] as $table) {
                    $pdo->query('SELECT id FROM '.$table.' ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN);
                }
            }
            $segments = array_column($this->catalog->segments($pdo), null, 'id');
            $terminals = array_column($this->catalog->terminals($pdo), null, 'id');
            $plan = $this->plan($segments, $terminals);
            $known = [];
            foreach ($this->catalog->connections($pdo) as $row) {
                $ids = json_decode((string)$row['segment_ids_json'], true);
                if (is_array($ids)) { $known[$this->key($ids)] = true; }
            }
            $insert = $pdo->prepare('INSERT INTO offer_intermodal_connections (name,segment_ids_json,is_active,updated_by,updated_at) VALUES (:name,:segments,1,:user,:updated)');
            $created = 0; $existing = 0;
            $updated = date('Y-m-d H:i:s');
            foreach ($plan['paths'] as $ids) {
                $key = $this->key($ids);
                if (isset($known[$key])) { $existing++; continue; }
                $names = [$terminals[$segments[$ids[0]]['from_terminal_id']]['name']];
                foreach ($ids as $id) { $names[] = $terminals[$segments[$id]['to_terminal_id']]['name']; }
                $name = implode(' → ', $names);
                // Retain a deterministic identifier when a long itinerary needs shortening.
                if (mb_strlen($name) > 190) { $name = mb_substr($name,0,173).' … '.substr(sha1($key),0,12); }
                $insert->execute(['name'=>$name,'segments'=>json_encode($ids,JSON_THROW_ON_ERROR),'user'=>$userId,'updated'=>$updated]);
                $known[$key] = true; $created++;
            }
            $pdo->commit();
            return ['created'=>$created,'existing'=>$existing,'usable_segments'=>$plan['usable_segments'],'excluded_segments'=>count($segments)-$plan['usable_segments'],'disconnected_junctions'=>$plan['disconnected_junctions'],'junction_terminals'=>$plan['junction_terminals']];
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $error;
        } finally {
            if ($lock !== null) {
                try { $pdo->prepare('SELECT RELEASE_LOCK(:name)')->execute(['name'=>$lock]); }
                catch (Throwable) { /* Connection teardown releases the advisory lock. */ }
            }
        }
    }

    /** @return array{paths:array<int,array<int,int>>,usable_segments:int,disconnected_junctions:int,junction_terminals:array<int,string>} */
    public function plan(array $segments, array $terminals): array
    {
        $deadline = microtime(true) + self::MAX_SECONDS;
        $segments = array_column($segments, null, 'id');
        $terminals = array_column($terminals, null, 'id');
        // Direction restrictions apply to a connection's start/end, not to intermediate terminals.
        $transitTerminals = $terminals;
        foreach ($transitTerminals as &$terminal) { $terminal['direction'] = 'both'; }
        unset($terminal);
        $edges = []; $fromIndex = [];
        ksort($segments, SORT_NUMERIC);
        foreach ($segments as $id=>$segment) {
            $this->withinBudget($deadline);
            $from = (int)$segment['from_terminal_id']; $to = (int)$segment['to_terminal_id'];
            if ($id <= 0 || $from === $to) { continue; }
            try { $snapshot = $this->catalog->compose([(int)$id], $segments, $transitTerminals); }
            catch (DomainException) { continue; }
            $coords = $snapshot['segments'][0]['coords'];
            $edges[$id] = ['from'=>$from,'to'=>$to,'start'=>$coords[0],'end'=>$coords[count($coords)-1]];
            $fromIndex[$from][] = (int)$id;
        }
        // Test each junction once; matching terminal IDs alone do not imply connected tracks.
        $next = []; $disconnected = 0; $junctionTerminals = [];
        foreach ($edges as $id=>$edge) {
            foreach ($fromIndex[$edge['to']] ?? [] as $candidate) {
                $this->withinBudget($deadline);
                $start = $edges[$candidate]['start'];
                if (IntermodalMapService::haversineKm($edge['end'][0],$edge['end'][1],$start[0],$start[1]) <= 0.25) {
                    $next[$id][] = $candidate;
                } else {
                    $disconnected++;
                    $junctionTerminals[$edge['to']] = (string)$terminals[$edge['to']]['name'];
                }
            }
        }
        $paths = []; $visits = 0;
        $walk = function (int $id, array $path, array $seen) use (&$walk,&$paths,&$visits,$edges,$next,$terminals,$deadline): void {
            $this->withinBudget($deadline);
            if (++$visits > self::MAX_VISITS) { $this->tooLarge(); }
            $to = $edges[$id]['to'];
            if (isset($seen[$to])) { return; }
            $path[] = $id; $seen[$to] = true;
            if (in_array($terminals[$to]['direction'], ['both','rail_to_road',''], true)) {
                if (count($paths) >= self::MAX_PATHS) { $this->tooLarge(); }
                $paths[] = $path;
            }
            // The existing catalog supports at most 30 segments per connection.
            if (count($path) >= 30) { return; }
            foreach ($next[$id] ?? [] as $candidate) { $walk($candidate, $path, $seen); }
        };
        foreach ($edges as $id=>$edge) {
            if (in_array($terminals[$edge['from']]['direction'], ['both','road_to_rail',''], true)) {
                $walk((int)$id, [], [$edge['from']=>true]);
            }
        }
        return ['paths'=>$paths,'usable_segments'=>count($edges),'disconnected_junctions'=>$disconnected,'junction_terminals'=>array_values($junctionTerminals)];
    }

    private function key(array $ids): string { return implode(',',array_map('intval',$ids)); }

    private function withinBudget(float $deadline): void
    {
        if (microtime(true) > $deadline) { $this->tooLarge(); }
    }

    private function tooLarge(): never
    {
        throw new DomainException('Das Abschnittsnetz enthält zu viele Kombinationen für einen vollständigen Sofortlauf (maximal 10.000 Verbindungen, 50.000 Suchschritte oder 10 Sekunden Planung). Es wurden keine Bahnverbindungen angelegt. Bitte das aktive Netz eingrenzen.');
    }
}
