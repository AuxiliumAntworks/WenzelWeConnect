<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Database;
use PDO;
use Throwable;

final class IntermodalController extends AbstractController
{
    public function placeSearch(): never
    {
        require_offers_ready();
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo json_encode(offer_intermodal_nominatim_search(trim((string) ($_GET['q'] ?? '')), trim((string) ($_GET['country'] ?? ''))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Suche fehlgeschlagen.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function roadRoute(): never
    {
        require_offers_ready();
        header('Content-Type: application/json; charset=utf-8');
        $number = static fn (mixed $value): float => (float) str_replace(',', '.', (string) $value);
        try {
            echo json_encode(offer_intermodal_road_route($number($_GET['from_lat'] ?? ''), $number($_GET['from_lng'] ?? ''), $number($_GET['to_lat'] ?? ''), $number($_GET['to_lng'] ?? '')), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Routenberechnung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function geocode(): never
    {
        require_offers_ready();
        header('Content-Type: application/json; charset=utf-8');
        try {
            echo json_encode(offer_intermodal_geocode_address(trim((string) ($_GET['q'] ?? '')), trim((string) ($_GET['country'] ?? ''))), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'message' => 'Geokodierung fehlgeschlagen.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function pdfMapDiagnostics(): void
    {
        require_offers_ready();
        $checks = [];
        $checks[] = ['GD-Bilderweiterung (für Kachel-Kompositing)', function_exists('imagecreatetruecolor')];
        $checks[] = ['cURL-Erweiterung (für Kacheln/OSRM/Overpass)', function_exists('curl_init')];
    
        $storageDir = offer_intermodal_pdf_map_storage_root();
        $checks[] = ['Speicherverzeichnis beschreibbar: ' . $storageDir, is_dir($storageDir) && is_writable($storageDir)];
    
        $tmpDir = sys_get_temp_dir() . '/wenzel_intermodal_pdf_maps';
        if (!is_dir($tmpDir)) { @mkdir($tmpDir, 0775, true); }
        $checks[] = ['Temp-Verzeichnis beschreibbar: ' . $tmpDir, is_dir($tmpDir) && is_writable($tmpDir)];
    
        $railFile = dirname(__DIR__, 2) . '/data/intermodal-rail-lines.json';
        $railLines = offer_intermodal_pdf_rail_static_lines();
        $railInfo = [];
        foreach ($railLines as $key => $line) { $railInfo[] = $key . ': ' . count($line['path'] ?? []) . ' Punkte'; }
        $checks[] = ['Bahnlinien-Datei geladen (' . $railFile . '): ' . ($railInfo ? implode(', ', $railInfo) : 'keine Linien gefunden'), count($railLines) > 0];
    
        $netCheck = static function (string $url): array {
            if (!function_exists('curl_init')) { return [false, 'kein cURL']; }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 8,
                CURLOPT_USERAGENT => 'WenzelOfferIntermodal/1.1 (weconnect.wenzel-logistics.com)',
            ]);
            $ok = curl_exec($ch) !== false;
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            return [$ok && $code > 0 && $code < 500, 'HTTP ' . $code . ($err !== '' ? ' (' . $err . ')' : '')];
        };
        [$tileOk, $tileMsg] = $netCheck('https://tile.openstreetmap.org/0/0/0.png');
        $checks[] = ['Erreichbarkeit tile.openstreetmap.org (' . $tileMsg . ')', $tileOk];
        [$osrmOk, $osrmMsg] = $netCheck(offer_intermodal_osrm_base_url() . '/route/v1/driving/13.4,52.5;13.5,52.5');
        $checks[] = ['Erreichbarkeit OSRM (' . $osrmMsg . ')', $osrmOk];
    
        // Standard-Testpaar: Duisburg -> Köln (liegt auf der Linie "duisburg_wels",
        // sollte daher sofort - ohne Netzwerk - echte Gleisgeometrie liefern).
        // Per ?from_terminal=<id>&to_terminal=<id> lässt sich stattdessen jedes
        // real angelegte Umschlagplatz-Paar exakt mit seinen gespeicherten
        // Koordinaten nachstellen, um ein konkretes Problem im Angebot zu prüfen.
        $fromName = 'Test Umschlag Duisburg'; $fromLat = 51.4344; $fromLng = 6.7623;
        $toName = 'Test Umschlag Köln'; $toLat = 50.9413; $toLng = 6.9583;
        $usedCustomPair = false;
        $fromTerminalId = (int)($_GET['from_terminal'] ?? 0);
        $toTerminalId = (int)($_GET['to_terminal'] ?? 0);
        if ($fromTerminalId > 0 && $toTerminalId > 0) {
            $fromT = offer_intermodal_terminal_by_id($fromTerminalId);
            $toT = offer_intermodal_terminal_by_id($toTerminalId);
            if ($fromT !== null && $toT !== null) {
                $fromName = (string)$fromT['name']; $fromLat = (float)$fromT['latitude']; $fromLng = (float)$fromT['longitude'];
                $toName = (string)$toT['name']; $toLat = (float)$toT['latitude']; $toLng = (float)$toT['longitude'];
                $usedCustomPair = true;
            }
        }
    
        $testData = ['stops' => [
            'pickup' => ['name' => 'Test Ladestelle', 'latitude' => (string)$fromLat, 'longitude' => (string)$fromLng],
            'road_to_rail' => ['name' => $fromName, 'latitude' => (string)$fromLat, 'longitude' => (string)$fromLng],
            'rail_to_road' => ['name' => $toName, 'latitude' => (string)$toLat, 'longitude' => (string)$toLng],
            'delivery' => ['name' => 'Test Abladeort', 'latitude' => (string)$toLat, 'longitude' => (string)$toLng],
        ]];
        $t0 = microtime(true);
        $testPlan = null; $testPng = null; $testErr = '';
        try {
            $testPlan = offer_intermodal_pdf_real_map_plan($testData);
            if ($testPlan !== null) { $testPng = offer_intermodal_pdf_real_map_tiles_png_binary($testPlan); }
        } catch (Throwable $e) { $testErr = $e->getMessage(); }
        $renderMs = round((microtime(true) - $t0) * 1000);
        $railPoints = 0; $roadPoints = 0;
        if ($testPlan !== null) {
            foreach ($testPlan['points'] as $p) {
                if (!empty($p['segment_route'])) {
                    if ((string)($p['mode_after'] ?? '') === 'rail') { $railPoints = count($p['segment_route']); }
                    else { $roadPoints = count($p['segment_route']); }
                }
            }
        }
        // Direkter Blick auf die statische Zuordnung, unabhängig vom Rasterbild -
        // zeigt sofort, ob/warum die Projektion auf eine der 3 Linien scheitert.
        $staticDirect = offer_intermodal_pdf_rail_static_route($fromLat, $fromLng, $toLat, $toLng);
        $staticLineDetail = [];
        foreach (offer_intermodal_pdf_rail_static_lines() as $lineKey => $line) {
            $poly = $line['path'] ?? [];
            if (count($poly) < 2) { continue; }
            $pf = offer_intermodal_project_point_onto_polyline($fromLat, $fromLng, $poly);
            $pt = offer_intermodal_project_point_onto_polyline($toLat, $toLng, $poly);
            $staticLineDetail[] = $lineKey . ': Abstand ' . $fromName . ' = ' . ($pf !== null ? round($pf['distanceKm'], 2) . ' km' : '?') . ', Abstand ' . $toName . ' = ' . ($pt !== null ? round($pt['distanceKm'], 2) . ' km' : '?') . ' (Toleranz: 10 km)';
        }
    
        $checks[] = ['Test: Kartenbild gerendert (' . $renderMs . ' ms' . ($testErr !== '' ? ', Fehler: ' . $testErr : '') . ')', $testPng !== null];
        $checks[] = ['Test: Schienenabschnitt "' . $fromName . '" → "' . $toName . '" folgt echtem Gleisverlauf (' . $railPoints . ' Stützpunkte, ' . ($railPoints > 2 ? 'statisch' : 'Luftlinie') . ')', $railPoints > 2];
        $checks[] = ['Test: Straßenabschnitt folgt echter OSRM-Route (' . $roadPoints . ' Stützpunkte, live)', $roadPoints > 2];
        $checks[] = ['Statische Linien-Zuordnung: direkter Abgleich (' . count($staticDirect) . ' Punkte gefunden)', count($staticDirect) > 2];
    
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html><head><meta charset="utf-8"><title>Intermodal PDF-Karte: Diagnose</title>';
        echo '<style>body{font-family:-apple-system,Arial,sans-serif;padding:24px;max-width:900px;margin:0 auto;color:#111429;}';
        echo 'table{width:100%;border-collapse:collapse;margin-bottom:20px;}td{padding:9px 6px;border-bottom:1px solid #e2e7ef;font-size:14px;vertical-align:top;}';
        echo '.ok{color:#2d7a2d;font-weight:bold;white-space:nowrap;}.fail{color:#c0392b;font-weight:bold;white-space:nowrap;}';
        echo 'img{max-width:100%;border:1px solid #d9dee7;display:block;margin-top:8px;}';
        echo 'select,button{font-size:14px;padding:6px;}ul.linedetail{font-size:13px;color:#2d3340;background:#f5f7fa;padding:10px 16px;border-radius:6px;}</style></head><body>';
        echo '<h1>Intermodal PDF-Karte: Diagnose</h1>';
        echo '<p>Diese Seite prüft auf diesem Server alle Voraussetzungen für die echte OpenStreetMap-Karte im PDF-Export und testet ein konkretes Bahnhofspaar.</p>';
    
        try {
            $allTerminals = Database::pdo()->query('SELECT id, name FROM offer_intermodal_terminals WHERE is_active=1 ORDER BY sort_order, name')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { $allTerminals = []; }
        if ($allTerminals) {
            echo '<form method="get" style="margin-bottom:20px;background:#f5f7fa;padding:14px;border-radius:8px;">';
            echo '<div style="margin-bottom:8px;"><label>Von: <select name="from_terminal">';
            foreach ($allTerminals as $t) { echo '<option value="' . (int)$t['id'] . '"' . ($fromTerminalId === (int)$t['id'] ? ' selected' : '') . '>' . e((string)$t['name']) . '</option>'; }
            echo '</select></label> <label>Nach: <select name="to_terminal">';
            foreach ($allTerminals as $t) { echo '<option value="' . (int)$t['id'] . '"' . ($toTerminalId === (int)$t['id'] ? ' selected' : '') . '>' . e((string)$t['name']) . '</option>'; }
            echo '</select></label> <button type="submit">Testen</button></div>';
            echo '</form>';
        }
        if ($usedCustomPair) {
            echo '<p><strong>Getestetes Paar:</strong> ' . e($fromName) . ' (' . $fromLat . ', ' . $fromLng . ') → ' . e($toName) . ' (' . $toLat . ', ' . $toLng . ')</p>';
        }
        if ($staticLineDetail) {
            echo '<ul class="linedetail">';
            foreach ($staticLineDetail as $d) { echo '<li>' . e($d) . '</li>'; }
            echo '</ul>';
        }
    
        echo '<table>';
        foreach ($checks as [$label, $pass]) {
            echo '<tr><td>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</td><td class="' . ($pass ? 'ok' : 'fail') . '">' . ($pass ? 'OK' : 'FEHLER') . '</td></tr>';
        }
        echo '</table>';
        if ($testPng !== null) {
            echo '<h2>Testkarte (' . e($fromName) . ' → ' . e($toName) . ')</h2>';
            echo '<img src="data:image/png;base64,' . base64_encode($testPng) . '" alt="Testkarte">';
            echo '<p style="font-size:13px;color:#555b66;">Hinweis: Route/Marker sind hier bewusst nicht eingezeichnet (die werden im PDF als separates SVG-Overlay ergänzt) - diese Ansicht prüft ausschließlich, ob der Kachel-Untergrund erfolgreich geladen wird.</p>';
        }
        echo '</body></html>';
    }
}

