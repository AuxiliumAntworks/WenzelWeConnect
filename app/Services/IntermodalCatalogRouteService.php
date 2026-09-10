<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;
use SplPriorityQueue;

/** Fast, read-only proposals assembled from existing usable rail geometries. */
final class IntermodalCatalogRouteService
{
    private const MAX_SEGMENTS = 500;
    private const MAX_CATALOG_POINTS = 250000;
    private const MAX_JSON_BYTES = 16000000;
    private const MAX_ROUTE_POINTS = 50000;
    private const MAX_ROUTE_SEGMENTS = 30;
    private const MAX_SEARCH_STEPS = 20000;
    private const MAX_LABELS_PER_EDGE = 32;
    private const JOIN_TOLERANCE_KM = 0.001;

    /** Directional reuse is a proposal; it does not confer a review status. */
    public function find(PDO $pdo, int $fromId, int $toId, int $excludeId = 0): ?array
    {
        if ($fromId <= 0 || $toId <= 0 || $fromId === $toId) { return null; }
        // Fetch geometry separately: a buffered PDO result must not retain hundreds
        // of potentially large JSON documents before the resource limits apply.
        $stmt = $pdo->prepare('SELECT s.id,s.name,s.from_terminal_id,s.to_terminal_id,s.status,s.is_active,
            a.latitude AS from_lat,a.longitude AS from_lng,b.latitude AS to_lat,b.longitude AS to_lng,
            LENGTH(s.geometry_json) AS geometry_bytes
            FROM offer_intermodal_rail_segments s
            JOIN offer_intermodal_terminals a ON a.id=s.from_terminal_id AND a.is_active=1
            JOIN offer_intermodal_terminals b ON b.id=s.to_terminal_id AND b.is_active=1
            WHERE s.is_active=1 AND s.status IN (\'functional\',\'verified\') AND s.id<>?
            ORDER BY CASE WHEN s.status=\'verified\' THEN 0 ELSE 1 END,s.id LIMIT '.self::MAX_SEGMENTS);
        $stmt->execute([$excludeId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $read = $pdo->prepare('SELECT geometry_json FROM offer_intermodal_rail_segments WHERE id=?');
        $segments = []; $edges = []; $outgoing = []; $totalPoints = 0; $jsonBytes = 0;
        foreach ($rows as $row) {
            if (!IntermodalSegmentStatus::usable($row) || (int)$row['from_terminal_id'] === (int)$row['to_terminal_id']) { continue; }
            $size = (int)$row['geometry_bytes'];
            if ($size <= 0 || $size > 5000000 || $jsonBytes + $size > self::MAX_JSON_BYTES) { continue; }
            $from = IntermodalMapService::stationPoint(['latitude'=>$row['from_lat'],'longitude'=>$row['from_lng']]);
            $to = IntermodalMapService::stationPoint(['latitude'=>$row['to_lat'],'longitude'=>$row['to_lng']]);
            if (!$from || !$to) { continue; }
            $read->execute([(int)$row['id']]);
            $json = (string)$read->fetchColumn();
            $jsonBytes += strlen($json);
            if ($jsonBytes > self::MAX_JSON_BYTES || strlen($json) > 5000000) { continue; }
            $coords = json_decode($json, true, 32);
            if (!is_array($coords) || !array_is_list($coords) || count($coords) > self::MAX_ROUTE_POINTS
                || $totalPoints + count($coords) > self::MAX_CATALOG_POINTS) { continue; }
            // Invalid documents consume the read budget, but never enter the graph.
            try { IntermodalRailGeometry::terminalOffsets($coords, $from, $to); }
            catch (DomainException) { continue; }
            $coords = array_map(static fn(array $point): array => [(float)$point[0],(float)$point[1]], $coords);
            $length = 0.0;
            for ($i = 1, $count = count($coords); $i < $count; $i++) {
                $length += self::distance($coords[$i - 1], $coords[$i]);
            }
            $totalPoints += count($coords);
            $segmentId = count($segments);
            $segments[] = ['coords'=>$coords,'name'=>(string)$row['name']];
            foreach ([false,true] as $reverse) {
                $edge = ['segment'=>$segmentId,'reverse'=>$reverse,'length'=>$length,'points'=>count($coords),
                    'from'=>(int)$row[$reverse ? 'to_terminal_id' : 'from_terminal_id'],
                    'to'=>(int)$row[$reverse ? 'from_terminal_id' : 'to_terminal_id'],
                    'start'=>$coords[$reverse ? count($coords) - 1 : 0],
                    'end'=>$coords[$reverse ? 0 : count($coords) - 1]];
                $edgeId = count($edges); $edges[] = $edge; $outgoing[$edge['from']][] = $edgeId;
            }
        }
        if (empty($outgoing[$fromId])) { return null; }

        $queue = new SplPriorityQueue();
        $queue->setExtractFlags(SplPriorityQueue::EXTR_DATA);
        $queue->insert(['terminal'=>$fromId,'end'=>null,'length'=>0.0,'points'=>0,'path'=>[],
            'visited'=>[$fromId=>true]], [0.0,0,0]);
        $labels = []; $serial = 0; $steps = 0;
        while (!$queue->isEmpty() && $steps < self::MAX_SEARCH_STEPS) {
            $state = $queue->extract();
            if ($state['terminal'] === $toId) { return $this->assemble($state['path'], $edges, $segments); }
            if (count($state['path']) >= self::MAX_ROUTE_SEGMENTS) { continue; }
            foreach ($outgoing[$state['terminal']] ?? [] as $edgeId) {
                if (++$steps > self::MAX_SEARCH_STEPS) { break; }
                $edge = $edges[$edgeId];
                if (isset($state['visited'][$edge['to']])) { continue; }
                if ($state['end'] !== null && self::distance($state['end'], $edge['start']) > self::JOIN_TOLERANCE_KM) { continue; }
                $points = $state['points'] + $edge['points'] - ($state['end'] === null ? 0 : 1);
                if ($points > self::MAX_ROUTE_POINTS) { continue; }
                $length = $state['length'] + $edge['length'];
                $hops = count($state['path']) + 1;
                // A shorter path must not hide an alternative using fewer points
                // or sections, since either limit can matter farther downstream.
                $dominated = false;
                foreach ($labels[$edgeId] ?? [] as $label) {
                    if ($label['length'] <= $length && $label['points'] <= $points && $label['hops'] <= $hops
                        && array_diff_key($label['visited'], $state['visited']) === []) { $dominated = true; break; }
                }
                if ($dominated || count($labels[$edgeId] ?? []) >= self::MAX_LABELS_PER_EDGE) { continue; }
                $visited = $state['visited']; $visited[$edge['to']] = true;
                $labels[$edgeId][] = ['length'=>$length,'points'=>$points,'hops'=>$hops,'visited'=>$state['visited']];
                $path = $state['path']; $path[] = $edgeId;
                $queue->insert(['terminal'=>$edge['to'],'end'=>$edge['end'],'length'=>$length,
                    'points'=>$points,'path'=>$path,'visited'=>$visited], [-$length,-$hops,-++$serial]);
            }
        }
        return null;
    }

    private function assemble(array $path, array $edges, array $segments): array
    {
        $coords = []; $names = [];
        foreach ($path as $edgeId) {
            $edge = $edges[$edgeId]; $segment = $segments[$edge['segment']];
            $part = $edge['reverse'] ? array_reverse($segment['coords']) : $segment['coords'];
            // At a rounded shared endpoint retain the previous section's point.
            // Never insert a connector between two different terminal tracks.
            if ($coords !== []) { array_shift($part); }
            foreach ($part as $point) { $coords[] = $point; }
            $names[] = $segment['name'].($edge['reverse'] ? ' (Gegenrichtung)' : '');
        }
        return ['coords'=>$coords,'label'=>'Gespeicherte Abschnitte: '.implode(' → ', $names)];
    }

    private static function distance(array $a, array $b): float
    {
        return IntermodalMapService::haversineKm($a[0], $a[1], $b[0], $b[1]);
    }
}
