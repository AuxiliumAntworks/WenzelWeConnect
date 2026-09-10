<?php
declare(strict_types=1);
namespace App\Services;

use PDO;
use DomainException;
use JsonException;
use Throwable;

final class IntermodalConnectionService
{
    public function ready(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT id,status FROM offer_intermodal_rail_segments LIMIT 1');
            $pdo->query('SELECT id FROM offer_intermodal_connections LIMIT 1');
            return true;
        } catch (Throwable) { return false; }
    }

    public function terminals(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM offer_intermodal_terminals ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function segments(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM offer_intermodal_rail_segments ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function connections(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM offer_intermodal_connections ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
    }

    /** GeoJSON uses longitude, latitude; our map snapshots use latitude, longitude. */
    public static function geometry(string $json): array
    {
        if (strlen($json) > 5_000_000) { throw new DomainException('Die Streckendatei darf höchstens 5 MB groß sein.'); }
        try { $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new DomainException('Ungültige GeoJSON-Datei.'); }
        if (($data['type'] ?? '') === 'FeatureCollection') {
            if (count($data['features'] ?? []) !== 1) { throw new DomainException('Bitte genau einen zusammenhängenden Streckenverlauf importieren.'); }
            $data = $data['features'][0];
        }
        if (($data['type'] ?? '') === 'Feature') { $data = $data['geometry'] ?? []; }
        if (($data['type'] ?? '') !== 'LineString') { throw new DomainException('Die Datei muss eine GeoJSON-LineString enthalten.'); }
        $points = $data['coordinates'] ?? [];
        if (!is_array($points) || count($points) < 2 || count($points) > 50000) { throw new DomainException('Der Streckenverlauf benötigt 2 bis 50.000 Punkte.'); }
        $out = [];
        foreach ($points as $point) {
            if (!is_array($point) || count($point) < 2 || !is_numeric($point[0]) || !is_numeric($point[1])
                || abs((float)$point[0]) > 180 || abs((float)$point[1]) > 90) {
                throw new DomainException('Die Streckendatei enthält ungültige Kartenpunkte.');
            }
            $out[] = [(float)$point[1], (float)$point[0]];
        }
        return $out;
    }

    public static function templates(): array
    {
        return IntermodalMapService::pdfRailStaticLines();
    }

    /**
     * Verlauf, den die Editor-Vorschau nach einem abgelehnten Speichern weiter
     * zeigt: bevorzugt der übermittelte GeoJSON-Verlauf (als [lat,lng]-JSON),
     * sonst der bereits gespeicherte Verlauf des Abschnitts. So verschwindet die
     * Strecke bei einem Validierungsfehler nicht aus Karte und Formular.
     */
    public static function editorPreviewGeometry(string $postedGeoJson, string $storedJson = '[]'): string
    {
        if (trim($postedGeoJson) !== '') {
            try { return json_encode(self::geometry($postedGeoJson), JSON_THROW_ON_ERROR); }
            catch (Throwable) { /* auf den gespeicherten Verlauf zurückfallen */ }
        }
        $decoded = json_decode($storedJson, true);
        return is_array($decoded) && $decoded !== [] ? $storedJson : '[]';
    }

    public function proposal(PDO $pdo, int $fromId, int $toId): array
    {
        $terminals=array_column($this->terminals($pdo),null,'id');
        $from=IntermodalMapService::stationPoint($terminals[$fromId] ?? []);
        $to=IntermodalMapService::stationPoint($terminals[$toId] ?? []);
        if (!$from || !$to || $fromId===$toId) { throw new DomainException('Zwei verschiedene Terminals mit hinterlegter Kartenposition auswählen.'); }
        $coords=IntermodalMapService::pdfRailRouteGeometry($from[0],$from[1],$to[0],$to[1]);
        if (count($coords)<2) { throw new DomainException('Kein durchgehender Netzvorschlag innerhalb der kurzen Suchzeit verfügbar. Bitte eine passende Vorlage wählen oder einen Streckenverlauf importieren.'); }
        IntermodalRailGeometry::requireComplete($coords);
        return $coords;
    }

    /**
     * Zweiter, unabhängiger Vorschlag aus dem externen Bahn-Router. Wird in der
     * Streckenverwaltung dem Overpass-/Netzvorschlag gegenübergestellt; der bessere
     * Verlauf wird vom Bearbeiter übernommen und gespeichert. Kein Angebotszugriff.
     */
    public function routerProposal(PDO $pdo, int $fromId, int $toId, ?callable $transport = null): array
    {
        $terminals = array_column($this->terminals($pdo), null, 'id');
        $from = IntermodalMapService::stationPoint($terminals[$fromId] ?? []);
        $to = IntermodalMapService::stationPoint($terminals[$toId] ?? []);
        if (!$from || !$to || $fromId === $toId) { throw new DomainException('Zwei verschiedene Terminals mit hinterlegter Kartenposition auswählen.'); }
        $result = IntermodalRoutingService::railRoute($from[0], $from[1], $to[0], $to[1], $transport, 10);
        if (empty($result['ok'])) { throw new DomainException((string)($result['message'] ?? 'Der Bahn-Router lieferte keinen Streckenverlauf.')); }
        $coords = is_array($result['coords'] ?? null) ? $result['coords'] : [];
        IntermodalRailGeometry::terminalOffsets($coords, $from, $to);
        return $coords;
    }

    public function saveSegment(PDO $pdo, array $post, string $upload, int $userId): int
    {
        $id = (int)($post['id'] ?? 0);
        $old = $id > 0 ? $this->row($pdo, 'offer_intermodal_rail_segments', $id) : null;
        if ($id > 0 && !$old) { throw new DomainException('Streckenabschnitt nicht gefunden.'); }
        $name = trim((string)($post['name'] ?? ''));
        if ($name === '') { throw new DomainException('Bitte den Abschnitt benennen.'); }
        $terminals = array_column($this->terminals($pdo), null, 'id');
        $from = $terminals[(int)($post['from_terminal_id'] ?? 0)] ?? null;
        $to = $terminals[(int)($post['to_terminal_id'] ?? 0)] ?? null;
        if (!$from || !$to || $from['id'] === $to['id']) { throw new DomainException('Zwei unterschiedliche, vorhandene Terminals auswählen.'); }
        if ($upload === '' && trim((string)($post['geometry_geojson'] ?? '')) !== '') { $upload=(string)$post['geometry_geojson']; }
        $template = (string)($post['template'] ?? '');
        if ($upload !== '') { $geometry = self::geometry($upload); }
        elseif ($template !== '') {
            $geometry = self::templates()[$template]['path'] ?? [];
            if (!$geometry) { throw new DomainException('Streckenvorlage nicht gefunden.'); }
        } else { $geometry = json_decode((string)($old['geometry_json'] ?? '[]'), true); }
        if (!is_array($geometry) || count($geometry) < 2) { throw new DomainException('Bitte einen Streckenverlauf als GeoJSON importieren oder eine Vorlage wählen.'); }
        if (isset($post['reverse_geometry'])) { $geometry = array_reverse($geometry); }
        $status = IntermodalSegmentStatus::validate($post['status'] ?? 'unreviewed');
        $verified = $status === 'verified';
        $source = mb_substr(trim((string)($post['source_note'] ?? '')), 0, 500);
        if ($status !== 'unreviewed') {
            IntermodalRailGeometry::requireComplete($geometry);
            if ($verified && $source === '') { throw new DomainException('Bitte die Quelle beziehungsweise Grundlage der Streckenprüfung angeben.'); }
            $fromPoint=IntermodalMapService::stationPoint($from);$toPoint=IntermodalMapService::stationPoint($to);
            if (!$fromPoint || !$toPoint) { throw new DomainException('Die gewählten Terminals benötigen eine Kartenposition.'); }
            IntermodalRailGeometry::terminalOffsets($geometry,$fromPoint,$toPoint);
            if (empty($from['is_active']) || empty($to['is_active'])) { throw new DomainException('Die Terminals müssen aktiv sein.'); }
        }
        return $this->saveRow($pdo, 'offer_intermodal_rail_segments', $old, [
            'name'=>mb_substr($name,0,190), 'from_terminal_id'=>$from['id'], 'to_terminal_id'=>$to['id'],
            'geometry_json'=>json_encode($geometry, JSON_THROW_ON_ERROR), 'source_note'=>$source,
            'status'=>$status, 'is_verified'=>(int)$verified, 'is_active'=>(int)isset($post['is_active']),
        ], (int)($post['revision'] ?? 0), $userId);
    }

    public function saveConnection(PDO $pdo, array $post, int $userId): int
    {
        $id = (int)($post['id'] ?? 0);
        $old = $id > 0 ? $this->row($pdo, 'offer_intermodal_connections', $id) : null;
        if ($id > 0 && !$old) { throw new DomainException('Bahnverbindung nicht gefunden.'); }
        $name = trim((string)($post['name'] ?? ''));
        if ($name === '') { throw new DomainException('Bitte die Bahnverbindung benennen.'); }
        $ids = array_values(array_filter(array_map('intval', (array)($post['segment_ids'] ?? []))));
        if (isset($post['is_active']) || !$old) {
            $this->compose($ids, array_column($this->segments($pdo), null, 'id'), array_column($this->terminals($pdo), null, 'id'));
        }
        return $this->saveRow($pdo, 'offer_intermodal_connections', $old, [
            'name'=>mb_substr($name,0,190), 'segment_ids_json'=>json_encode($ids, JSON_THROW_ON_ERROR),
            'is_active'=>(int)isset($post['is_active']),
        ], (int)($post['revision'] ?? 0), $userId);
    }

    /** Functional or reviewed connected legs are eligible; geometries remain separate. */
    public function compose(array $ids, array $segments, array $terminals): array
    {
        if (!$ids || count($ids) > 30 || count(array_unique($ids)) !== count($ids)) { throw new DomainException('Bitte 1 bis 30 unterschiedliche Streckenabschnitte in Fahrtrichtung auswählen.'); }
        $out=[]; $stops=[]; $last=null;
        foreach ($ids as $id) {
            $leg=$segments[$id] ?? null;
            if (!$leg || !IntermodalSegmentStatus::usable($leg)) { throw new DomainException('Alle Streckenabschnitte müssen aktiv und funktional oder geprüft sein.'); }
            $from=$terminals[$leg['from_terminal_id']] ?? null; $to=$terminals[$leg['to_terminal_id']] ?? null;
            if (!$from || !$to || empty($from['is_active']) || empty($to['is_active'])) { throw new DomainException('Ein Terminal fehlt oder ist inaktiv.'); }
            if ($last !== null && $last !== (int)$from['id']) { throw new DomainException('Die Streckenabschnitte schließen nicht aneinander an. Zielterminal und nächstes Abgangsterminal müssen gleich sein.'); }
            $coords=json_decode($leg['geometry_json'],true);
            if (!is_array($coords) || count($coords)<2) { throw new DomainException('Ein vollständiger Streckenverlauf fehlt.'); }
            IntermodalRailGeometry::requireComplete($coords);
            $fromPoint=IntermodalMapService::stationPoint($from);$toPoint=IntermodalMapService::stationPoint($to);
            if (!$fromPoint || !$toPoint) { throw new DomainException('Die gewählten Terminals benötigen eine Kartenposition.'); }
            IntermodalRailGeometry::terminalOffsets($coords,$fromPoint,$toPoint);
            if ($out) {
                $previous=$out[count($out)-1]['coords']; $end=$previous[count($previous)-1]; $start=$coords[0];
                if (IntermodalMapService::haversineKm($end[0],$end[1],$start[0],$start[1]) > 0.25) { throw new DomainException('Die Streckenverläufe schließen am Zwischenterminal nicht zusammen (mehr als 250 m Abstand).'); }
            }
            if (!$stops) { $stops[]=IntermodalOfferService::stationFromTerminal($from,'road_to_rail'); }
            $stops[]=IntermodalOfferService::stationFromTerminal($to,'rail_to_road');
            $out[]=['id'=>(int)$id,'name'=>$leg['name'],'revision'=>(int)$leg['revision'],'status'=>IntermodalSegmentStatus::fromRow($leg),'source_note'=>$leg['source_note'],'coords'=>$coords];
            $last=(int)$to['id'];
        }
        $first=$terminals[$segments[$ids[0]]['from_terminal_id']]; $end=$terminals[$last];
        if (!in_array($first['direction'],['both','road_to_rail',''],true) || !in_array($end['direction'],['both','rail_to_road',''],true)) { throw new DomainException('Die Terminal-Freigaben passen nicht zur Fahrtrichtung.'); }
        return ['terminals'=>$stops,'segments'=>$out];
    }

    public function snapshot(PDO $pdo, int $id): array
    {
        $row=$this->row($pdo,'offer_intermodal_connections',$id);
        if (!$row || empty($row['is_active'])) { throw new DomainException('Bitte eine aktive Bahnverbindung auswählen.'); }
        $snapshot=$this->compose(json_decode($row['segment_ids_json'],true), array_column($this->segments($pdo),null,'id'), array_column($this->terminals($pdo),null,'id'));
        return ['id'=>$id,'name'=>$row['name'],'revision'=>(int)$row['revision']] + $snapshot;
    }

    public function options(PDO $pdo): array
    {
        if (!$this->ready($pdo)) { return []; }
        $segments=array_column($this->segments($pdo),null,'id'); $terminals=array_column($this->terminals($pdo),null,'id');$out=[];
        foreach ($this->connections($pdo) as $row) {
            if (empty($row['is_active'])) { continue; }
            try { $snapshot=$this->compose(json_decode($row['segment_ids_json'],true),$segments,$terminals); }
            catch (DomainException) { continue; }
            $out[]=['id'=>(int)$row['id'],'name'=>$row['name'],'terminals'=>$snapshot['terminals']];
        }
        return $out;
    }

    private function row(PDO $pdo, string $table, int $id): ?array
    {
        $stmt=$pdo->prepare('SELECT * FROM '.$table.' WHERE id=:id');$stmt->execute([':id'=>$id]);return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function saveRow(PDO $pdo, string $table, ?array $old, array $values, int $revision, int $userId): int
    {
        $values['updated_by']=$userId; $values['updated_at']=date('Y-m-d H:i:s');
        if ($old) {
            if ($revision !== (int)$old['revision']) { throw new DomainException('Zwischenzeitlich geändert. Bitte neu laden.'); }
            $values['revision']=$revision+1;
            $stmt=$pdo->prepare('UPDATE '.$table.' SET '.implode(',',array_map(static fn($key)=>$key.'=:'.$key,array_keys($values))).' WHERE id=:id AND revision=:previous_revision');
            $stmt->execute($values+['id'=>$old['id'],'previous_revision'=>$revision]);
            if ($stmt->rowCount()!==1) { throw new DomainException('Zwischenzeitlich geändert. Bitte neu laden.'); }
            return (int)$old['id'];
        }
        $pdo->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($values)).') VALUES (:'.implode(',:',array_keys($values)).')')->execute($values);
        return (int)(method_exists($pdo,'lastInsertIdForTable') ? $pdo->lastInsertIdForTable($table) : $pdo->lastInsertId());
    }
}
