<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class IntermodalDiagnosticsService
{
    public static function build(array $query): array
    {
        $checks = [
            ['GD-Bilderweiterung (für Kachel-Kompositing)', function_exists('imagecreatetruecolor')],
            ['cURL-Erweiterung (für Kacheln/OSRM/Overpass)', function_exists('curl_init')],
        ];

        $storageDir = IntermodalMapService::pdfMapStorageRoot();
        $checks[] = ['Speicherverzeichnis beschreibbar: '.$storageDir, is_dir($storageDir) && is_writable($storageDir)];

        $tmpDir = sys_get_temp_dir().'/wenzel_intermodal_pdf_maps';
        if (!is_dir($tmpDir)) { @mkdir($tmpDir, 0775, true); }
        $checks[] = ['Temp-Verzeichnis beschreibbar: '.$tmpDir, is_dir($tmpDir) && is_writable($tmpDir)];

        $railFile = dirname(__DIR__).'/data/intermodal-rail-lines.json';
        $railLines = IntermodalMapService::pdfRailStaticLines();
        $railInfo = [];
        foreach ($railLines as $key => $line) {
            $railInfo[] = $key.': '.count($line['path'] ?? []).' Punkte';
        }
        $checks[] = ['Bahnlinien-Datei geladen ('.$railFile.'): '.($railInfo ? implode(', ', $railInfo) : 'keine Linien gefunden'), count($railLines) > 0];

        [$tileOk, $tileMsg] = self::networkCheck('https://tile.openstreetmap.org/0/0/0.png');
        $checks[] = ['Erreichbarkeit tile.openstreetmap.org ('.$tileMsg.')', $tileOk];
        [$osrmOk, $osrmMsg] = self::networkCheck(IntermodalRoutingService::osrmBaseUrl().'/route/v1/driving/13.4,52.5;13.5,52.5');
        $checks[] = ['Erreichbarkeit OSRM ('.$osrmMsg.')', $osrmOk];

        $fromName = 'Test Umschlag Duisburg';
        $fromLat = 51.4344;
        $fromLng = 6.7623;
        $toName = 'Test Umschlag Köln';
        $toLat = 50.9413;
        $toLng = 6.9583;
        $usedCustomPair = false;
        $fromTerminalId = (int)($query['from_terminal'] ?? 0);
        $toTerminalId = (int)($query['to_terminal'] ?? 0);
        if ($fromTerminalId > 0 && $toTerminalId > 0) {
            $fromTerminal = IntermodalOfferService::terminalById($fromTerminalId);
            $toTerminal = IntermodalOfferService::terminalById($toTerminalId);
            if ($fromTerminal !== null && $toTerminal !== null) {
                $fromName = (string)$fromTerminal['name'];
                $fromLat = (float)$fromTerminal['latitude'];
                $fromLng = (float)$fromTerminal['longitude'];
                $toName = (string)$toTerminal['name'];
                $toLat = (float)$toTerminal['latitude'];
                $toLng = (float)$toTerminal['longitude'];
                $usedCustomPair = true;
            }
        }

        $testData = ['stops' => [
            'pickup' => ['name' => 'Test Ladestelle', 'latitude' => (string)$fromLat, 'longitude' => (string)$fromLng],
            'road_to_rail' => ['name' => $fromName, 'latitude' => (string)$fromLat, 'longitude' => (string)$fromLng],
            'rail_to_road' => ['name' => $toName, 'latitude' => (string)$toLat, 'longitude' => (string)$toLng],
            'delivery' => ['name' => 'Test Abladeort', 'latitude' => (string)$toLat, 'longitude' => (string)$toLng],
        ]];

        $startedAt = microtime(true);
        $testPlan = null;
        $testPng = null;
        $testError = '';
        try {
            $testPlan = IntermodalMapService::pdfRealMapPlan($testData);
            if ($testPlan !== null) {
                $testPng = IntermodalMapService::pdfRealMapTilesPngBinary($testPlan);
            }
        } catch (Throwable $e) {
            $testError = $e->getMessage();
        }
        $renderMs = round((microtime(true) - $startedAt) * 1000);

        $railPoints = 0;
        $roadPoints = 0;
        if ($testPlan !== null) {
            foreach ($testPlan['points'] as $point) {
                if (empty($point['segment_route'])) { continue; }
                if ((string)($point['mode_after'] ?? '') === 'rail') {
                    $railPoints = count($point['segment_route']);
                } else {
                    $roadPoints = count($point['segment_route']);
                }
            }
        }

        $staticDirect = IntermodalMapService::pdfRailStaticRoute($fromLat, $fromLng, $toLat, $toLng);
        $staticLineDetail = [];
        foreach (IntermodalMapService::pdfRailStaticLines() as $lineKey => $line) {
            $polyline = $line['path'] ?? [];
            if (count($polyline) < 2) { continue; }
            $fromProjection = IntermodalMapService::projectPointOntoPolyline($fromLat, $fromLng, $polyline);
            $toProjection = IntermodalMapService::projectPointOntoPolyline($toLat, $toLng, $polyline);
            $staticLineDetail[] = $lineKey.': Abstand '.$fromName.' = '.($fromProjection !== null ? round($fromProjection['distanceKm'], 2).' km' : '?')
                .', Abstand '.$toName.' = '.($toProjection !== null ? round($toProjection['distanceKm'], 2).' km' : '?').' (Toleranz: 10 km)';
        }

        $checks[] = ['Test: Kartenbild gerendert ('.$renderMs.' ms'.($testError !== '' ? ', Fehler: '.$testError : '').')', $testPng !== null];
        $checks[] = ['Test: Schienenabschnitt "'.$fromName.'" → "'.$toName.'" folgt echtem Gleisverlauf ('.$railPoints.' Stützpunkte, '.($railPoints > 2 ? 'statisch' : 'Luftlinie').')', $railPoints > 2];
        $checks[] = ['Test: Straßenabschnitt folgt echter OSRM-Route ('.$roadPoints.' Stützpunkte, live)', $roadPoints > 2];
        $checks[] = ['Statische Linien-Zuordnung: direkter Abgleich ('.count($staticDirect).' Punkte gefunden)', count($staticDirect) > 2];

        try {
            $allTerminals = Database::pdo()
                ->query('SELECT id, name FROM offer_intermodal_terminals WHERE is_active=1 ORDER BY sort_order, name')
                ->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            $allTerminals = [];
        }

        return compact(
            'checks',
            'allTerminals',
            'fromTerminalId',
            'toTerminalId',
            'fromName',
            'fromLat',
            'fromLng',
            'toName',
            'toLat',
            'toLng',
            'usedCustomPair',
            'staticLineDetail',
            'testPng'
        );
    }

    private static function networkCheck(string $url): array
    {
        if (!function_exists('curl_init')) { return [false, 'kein cURL']; }
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'WenzelOfferIntermodal/1.1 (weconnect.wenzel-logistics.com)',
        ]);
        $ok = curl_exec($handle) !== false;
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);

        return [$ok && $status > 0 && $status < 500, 'HTTP '.$status.($error !== '' ? ' ('.$error.')' : '')];
    }
}
