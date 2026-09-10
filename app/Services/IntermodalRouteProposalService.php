<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;
use PDO;
use Throwable;

/** Resolve proposals without changing terminal positions or offer snapshots. */
final class IntermodalRouteProposalService
{
    private const SEARCH_SECONDS = 10;
    private const SUCCESS_CACHE_SECONDS = 86400;
    private const FAILURE_CACHE_SECONDS = 120;

    public function __construct(private readonly ?string $cacheDirectory = null) {}

    public function resolve(PDO $pdo, int $fromId, int $toId, string $source = 'auto', int $excludeId = 0,
        ?callable $transport = null, ?callable $network = null, ?callable $clock = null): array
    {
        if (!in_array($source,['auto','router','network'],true)) { throw new DomainException('Unbekanntes Suchverfahren.'); }
        $catalog=new IntermodalConnectionService();
        $terminals=array_column($catalog->terminals($pdo),null,'id');
        $from=IntermodalMapService::stationPoint($terminals[$fromId] ?? []);
        $to=IntermodalMapService::stationPoint($terminals[$toId] ?? []);
        if ($fromId===$toId || !$from || !$to || empty($terminals[$fromId]['is_active']) || empty($terminals[$toId]['is_active'])) {
            throw new DomainException('Zwei verschiedene aktive Terminals mit Kartenposition auswählen.');
        }
        $clock ??= static fn(): float => hrtime(true)/1e9;
        $deadline=$clock()+self::SEARCH_SECONDS;
        if ($source==='auto') {
            $local=$this->local($pdo,$fromId,$toId,$from,$to,$excludeId);
            if ($local) { return $local; }
        }
        $cached=$this->cachedResult($from,$to,$source);
        if ($cached) { return $cached; }
        $lock=$this->lock($from,$to,$source);
        try {
            // Another request may have finished between the first read and the lock.
            $cached=$this->cachedResult($from,$to,$source);
            if ($cached) { return $cached; }
            $errors=[];
            IntermodalMapService::$overpassUnreachable=false;
            foreach ($source==='auto'?['router','network']:[$source] as $provider) {
                $seconds=(int)floor($deadline-$clock());
                if ($seconds<1) { break; }
                try {
                    if ($provider==='router') {
                        if ($transport===null && !IntermodalRoutingService::railRouterConfigured()) {
                            if ($source==='auto') { continue; }
                            throw new DomainException('Es ist kein Bahn-Router konfiguriert. Bitte die automatische Ermittlung verwenden.');
                        }
                        $result=IntermodalRoutingService::railRoute(...$from,...$to,transport:$transport,timeout:$source==='auto'?min(4,$seconds):$seconds);
                        if (empty($result['ok'])) { throw new DomainException($result['message'] ?? 'Bahn-Router nicht verfügbar.'); }
                        $coords=$result['coords'];
                    } else {
                        if ($network) {
                            $coords=$network($from,$to,$seconds);
                        } else {
                            $coords=IntermodalMapService::pdfRailRoutePath(...$from,...$to,clock:$clock,budget:[
                                'total_seconds'=>$seconds,
                                'first_call_ms'=>max(500,(int)($seconds*1000)-2000),
                                'max_direct_km'=>1200,
                                'extend_km'=>10.0,
                                'graph_caps'=>['max_elements'=>40000,'max_nodes'=>60000,'max_iterations'=>500000,'snap_km'=>IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM],
                            ]);
                        }
                    }
                    if ($clock()>$deadline) { throw new DomainException('Die kurze Suchzeit wurde überschritten.'); }
                    if (!is_array($coords) || count($coords)<2) {
                        if ($provider==='router') { throw new DomainException('Der Bahn-Router lieferte keinen Verlauf.'); }
                        if (IntermodalMapService::$overpassUnreachable) {
                            throw new DomainException('Der Kartendienst (Overpass) ist derzeit nicht erreichbar oder ausgelastet. Gespeicherte Strecken bleiben verfügbar.');
                        }
                        throw new DomainException('Im geladenen Schienennetz wurde kein durchgehender Verlauf gefunden.');
                    }
                    $result=$this->result($coords,$from,$to,$provider,$provider==='router'?'Bahn-Router':'Bahnnetz-Suche');
                    $this->writeCache($from,$to,$source,['result'=>$result]);
                    return $result;
                } catch (DomainException $error) { $errors[]=$error->getMessage(); }
                catch (Throwable $error) {
                    error_log('Intermodal proposal '.$provider.' failed: '.$error->getMessage());
                    $errors[]='Der Kartendienst konnte die Anfrage derzeit nicht verarbeiten.';
                }
            }
            // A comparison request can finish while the automatic search is
            // running. Its success must win over a concurrently produced failure.
            if ($source==='auto') {
                foreach (['router','network'] as $provider) {
                    $cached=$this->readCache($from,$to,$provider,false);
                    if ($cached) { return $cached; }
                }
            }
            $message='Kein passender durchgehender Verlauf gefunden. '.implode(' ',array_unique($errors));
            $message.=' Eine erneute externe Suche ist in zwei Minuten möglich. Alternativ einen gespeicherten Verlauf oder eine Vorlage wählen.';
            $this->writeCache($from,$to,$source,['error'=>$message]);
            throw new DomainException($message);
        } finally {
            if (is_resource($lock)) { flock($lock,LOCK_UN);fclose($lock); }
        }
    }

    public function local(PDO $pdo, int $fromId, int $toId, array $from, array $to, int $excludeId = 0): ?array
    {
        $stmt=$pdo->prepare('SELECT id,name,from_terminal_id,to_terminal_id,status,is_active,LENGTH(geometry_json) AS geometry_bytes FROM offer_intermodal_rail_segments WHERE is_active=1 AND id<>? AND status IN (\'functional\',\'verified\') AND ((from_terminal_id=? AND to_terminal_id=?) OR (from_terminal_id=? AND to_terminal_id=?)) LIMIT 500');
        $stmt->execute([$excludeId,$fromId,$toId,$toId,$fromId]);
        $rows=$stmt->fetchAll(PDO::FETCH_ASSOC);
        $rank=static fn(array $row): int => ((int)$row['from_terminal_id']===$fromId?0:2)+(IntermodalSegmentStatus::fromRow($row)==='verified'?0:1);
        usort($rows,static fn(array $a,array $b): int => [$rank($a),(int)$a['id']] <=> [$rank($b),(int)$b['id']]);
        $read=$pdo->prepare('SELECT geometry_json FROM offer_intermodal_rail_segments WHERE id=?');
        $bytes=0;
        foreach ($rows as $row) {
            if (!IntermodalSegmentStatus::usable($row)) { continue; }
            $size=(int)$row['geometry_bytes'];
            if ($size<1 || $size>5_000_000 || $bytes+$size>16_000_000) { continue; }
            $read->execute([(int)$row['id']]);$json=(string)$read->fetchColumn();$bytes+=strlen($json);
            if (strlen($json)>5_000_000 || $bytes>16_000_000) { continue; }
            $coords=json_decode($json,true,32);
            if (!is_array($coords) || !array_is_list($coords)) { continue; }
            $reverse=(int)$row['from_terminal_id']!==$fromId;
            if ($reverse) { $coords=array_reverse($coords); }
            try {
                return $this->result($coords,$from,$to,'catalog','Gespeicherter Abschnitt: '.$row['name'].($reverse?' (Gegenrichtung)':''));
            } catch (DomainException) { /* A stale terminal or invalid geometry is not reusable. */ }
        }
        $chain=(new IntermodalCatalogRouteService())->find($pdo,$fromId,$toId,$excludeId);
        if ($chain) {
            try { return $this->result($chain['coords'],$from,$to,'catalog',$chain['label']); }
            catch (DomainException) { /* Fall through to local templates. */ }
        }
        $coords=IntermodalMapService::pdfRailStaticRoute(...$from,...$to);
        try { return $this->result($coords,$from,$to,'template','Passende Streckenvorlage'); }
        catch (DomainException) { return null; }
    }

    private function result(array $coords,array $from,array $to,string $source,string $label): array
    {
        if (count($coords)>50000) { throw new DomainException('Der Vorschlag enthält zu viele Gleispunkte (maximal 50.000).'); }
        $offsets=IntermodalRailGeometry::terminalOffsets($coords,$from,$to);
        $length=0;
        for ($i=1;$i<count($coords);$i++) { $length+=IntermodalMapService::haversineKm(...$coords[$i-1],...$coords[$i]); }
        $positions=[];
        foreach (['from'=>[$from,$coords[0]],'to'=>[$to,$coords[count($coords)-1]]] as $key=>[$terminal,$rail]) {
            $positions[$key]=['terminal'=>$terminal,'rail'=>$rail,'distance_m'=>$offsets[$key.'_m'],'approximated'=>$offsets[$key.'_m']>20];
        }
        return ['coords'=>$coords,'source'=>$source,'label'=>$label,'source_note'=>$label.'; Verlauf noch zu prüfen',
            'metrics'=>$offsets+['length_km'=>$length],'terminal_positions'=>$positions,'cache_hit'=>false];
    }

    private function cachePath(array $from,array $to,string $source): string
    {
        $dir=$this->cacheDirectory ?? IntermodalMapService::pdfMapStorageRoot().'/proposals';
        $key=hash('sha256',json_encode(['terminal-proposal-v2-real-rail',$source,$from,$to,IntermodalRoutingService::railRouterBaseUrl(),IntermodalRoutingService::railRouterProfile(),IntermodalMapService::overpassUrl()]));
        return $dir.'/'.$key.'.json';
    }

    private function cachedResult(array $from,array $to,string $source): ?array
    {
        if ($source==='auto') {
            foreach (['router','network'] as $provider) {
                $cached=$this->readCache($from,$to,$provider,false);
                if ($cached) { return $cached; }
            }
        }
        return $this->readCache($from,$to,$source);
    }

    private function readCache(array $from,array $to,string $source,bool $throwFailure=true): ?array
    {
        $path=$this->cachePath($from,$to,$source);
        if (!is_file($path)) { return null; }
        $json=@file_get_contents($path,false,null,0,5_000_001);
        if ($json===false || strlen($json)>5_000_000) { return null; }
        $row=json_decode($json,true,32);
        if (!is_array($row)) { return null; }
        if ($throwFailure && !empty($row['error']) && (int)($row['ts'] ?? 0)>time()-self::FAILURE_CACHE_SECONDS) { throw new DomainException((string)$row['error']); }
        if ((int)($row['ts'] ?? 0)<time()-self::SUCCESS_CACHE_SECONDS || !is_array($row['result']['coords'] ?? null)) { return null; }
        try {
            $result=$this->result($row['result']['coords'],$from,$to,(string)$row['result']['source'],(string)$row['result']['label']);
            $result['cache_hit']=true;
            return $result;
        } catch (DomainException) { return null; }
    }

    private function writeCache(array $from,array $to,string $source,array $value): void
    {
        $path=$this->cachePath($from,$to,$source);
        if (!is_dir(dirname($path))) { @mkdir(dirname($path),0775,true); }
        $temporary=$path.'.'.bin2hex(random_bytes(6)).'.tmp';
        if (@file_put_contents($temporary,json_encode(['ts'=>time()]+$value),LOCK_EX)!==false) { @rename($temporary,$path); }
        if (is_file($temporary)) { @unlink($temporary); }
    }

    private function lock(array $from,array $to,string $source): mixed
    {
        $path=$this->cachePath($from,$to,$source);
        if (!is_dir(dirname($path))) { @mkdir(dirname($path),0775,true); }
        $handle=@fopen($path.'.lock','c');
        if ($handle===false) { return null; }
        if (!flock($handle,LOCK_EX|LOCK_NB)) {
            fclose($handle);
            throw new DomainException('Diese Strecke wird bereits ermittelt. Bitte in wenigen Sekunden erneut öffnen.');
        }
        return $handle;
    }
}
