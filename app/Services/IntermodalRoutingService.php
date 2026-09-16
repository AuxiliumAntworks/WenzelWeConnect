<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use DomainException;
use PDO;
use SplPriorityQueue;
use Throwable;

final class IntermodalRoutingService
{
    /**
     * Prüft/normalisiert eine externe Dienst-URL aus dem Einstellungsformular.
     * Leer ist erlaubt und bedeutet „Vorgabe verwenden bzw. Funktion aus".
     */
    public static function normalizeServiceUrl(string $url, bool $requireTileTokens = false): string
    {
        $url = trim($url);
        if ($url === '') { return ''; }
        if (!preg_match('#^https://[^\s<>"]+$#i', $url)) {
            throw new DomainException('Bitte eine vollständige https://-Adresse angeben oder das Feld leer lassen.');
        }
        if ($requireTileTokens && !(str_contains($url, '{z}') && str_contains($url, '{x}') && str_contains($url, '{y}'))) {
            throw new DomainException('Die Kachel-URL muss die Platzhalter {z}, {x} und {y} enthalten.');
        }
        return $url;
    }


    public static function geocodeAddress(string $address, string $countryCode = ''): array {
        $address = trim(preg_replace('/\s+/u', ' ', $address) ?? $address);
        $countryCode = strtolower(substr(trim($countryCode), 0, 2));
        if ($address === '') { return ['ok'=>false, 'message'=>'Keine Adresse für die Geokodierung übergeben.']; }
        $countryCodes = preg_match('/^[a-z]{2}$/', $countryCode) ? $countryCode : '';
        $cacheKey = sha1(mb_strtolower($address.'|'.$countryCodes, 'UTF-8'));
        try {
            $pdo = Database::pdo();
            $pdo->exec("CREATE TABLE IF NOT EXISTS offer_intermodal_geocode_cache (
                cache_key CHAR(40) NOT NULL PRIMARY KEY,
                query_text VARCHAR(500) NOT NULL,
                country_codes VARCHAR(40) NULL,
                latitude DECIMAL(10,7) NULL,
                longitude DECIMAL(10,7) NULL,
                display_name VARCHAR(500) NULL,
                raw_json LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $st = $pdo->prepare('SELECT latitude,longitude,display_name FROM offer_intermodal_geocode_cache WHERE cache_key=:k LIMIT 1');
            $st->execute([':k'=>$cacheKey]);
            $cached = $st->fetch();
            if ($cached && $cached['latitude'] !== null && $cached['longitude'] !== null) {
                return ['ok'=>true, 'cached'=>true, 'lat'=>(string)$cached['latitude'], 'lng'=>(string)$cached['longitude'], 'display_name'=>(string)($cached['display_name'] ?? '')];
            }
        } catch (Throwable) {
            $pdo = null;
        }
        if (!function_exists('curl_init')) { return ['ok'=>false, 'message'=>'Geokodierung konnte nicht ausgeführt werden: cURL ist nicht verfügbar.']; }
        $url = 'https://nominatim.openstreetmap.org/search?'.http_build_query([
            'format'=>'jsonv2',
            'limit'=>1,
            'q'=>$address,
            'countrycodes'=>$countryCodes,
            'addressdetails'=>1,
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>12,
            CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_HTTPHEADER=>['Accept: application/json'],
            CURLOPT_USERAGENT=>'WenzelOfferIntermodal/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        if ($body === false || $status < 200 || $status >= 300) {
            return ['ok'=>false, 'message'=>'Adresse konnte nicht geokodiert werden.'.($error ? ' '.$error : '')];
        }
        $rows = json_decode((string)$body, true);
        if (!is_array($rows) || empty($rows[0]) || !isset($rows[0]['lat'], $rows[0]['lon'])) {
            return ['ok'=>false, 'message'=>'Keine Koordinaten für diese Adresse gefunden. Bitte Adresse prüfen oder Latitude/Longitude manuell eintragen.'];
        }
        $lat = (string)$rows[0]['lat'];
        $lng = (string)$rows[0]['lon'];
        $display = (string)($rows[0]['display_name'] ?? '');
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $pdo->prepare('REPLACE INTO offer_intermodal_geocode_cache (cache_key,query_text,country_codes,latitude,longitude,display_name,raw_json,created_at,updated_at) VALUES (:k,:q,:c,:lat,:lng,:display,:raw,NOW(),NOW())')->execute([
                    ':k'=>$cacheKey,
                    ':q'=>$address,
                    ':c'=>$countryCodes,
                    ':lat'=>$lat,
                    ':lng'=>$lng,
                    ':display'=>$display,
                    ':raw'=>json_encode($rows[0], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ]);
            }
        } catch (Throwable) {}
        return ['ok'=>true, 'cached'=>false, 'lat'=>$lat, 'lng'=>$lng, 'display_name'=>$display];
    }
    
    
    public static function httpGetJson(string $url, int $timeout = 12): array {
        if (!function_exists('curl_init')) { return ['ok'=>false, 'message'=>'cURL ist nicht verfügbar.']; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_TIMEOUT=>$timeout,
            CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_HTTPHEADER=>['Accept: application/json'],
            CURLOPT_USERAGENT=>'WenzelOfferIntermodal/1.1 (weconnect.wenzel-logistics.com)',
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        if ($body === false || $status < 200 || $status >= 300) {
            return ['ok'=>false, 'message'=>'Externer Kartendienst konnte nicht erreicht werden.'.($error ? ' '.$error : ''), 'status'=>$status];
        }
        $json = json_decode((string)$body, true);
        if (!is_array($json)) { return ['ok'=>false, 'message'=>'Externer Kartendienst lieferte keine gültige JSON-Antwort.']; }
        return ['ok'=>true, 'json'=>$json];
    }
    
    public static function nominatimSearch(string $query, string $countryCode = ''): array {
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
        $countryCode = strtolower(substr(trim($countryCode), 0, 2));
        if (mb_strlen($query, 'UTF-8') < 3) { return ['ok'=>false, 'message'=>'Bitte mindestens 3 Zeichen für die Suche eingeben.']; }
        $countryCodes = preg_match('/^[a-z]{2}$/', $countryCode) ? $countryCode : '';
        $cacheKey = sha1(mb_strtolower($query.'|'.$countryCodes.'|search-v2', 'UTF-8'));
        try {
            $pdo = Database::pdo();
            $pdo->exec("CREATE TABLE IF NOT EXISTS offer_intermodal_place_search_cache (
                cache_key CHAR(40) NOT NULL PRIMARY KEY,
                query_text VARCHAR(500) NOT NULL,
                country_codes VARCHAR(40) NULL,
                raw_json LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $st = $pdo->prepare('SELECT raw_json FROM offer_intermodal_place_search_cache WHERE cache_key=:k AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) LIMIT 1');
            $st->execute([':k'=>$cacheKey]);
            $cached = $st->fetchColumn();
            if (is_string($cached) && $cached !== '') {
                $rows = json_decode($cached, true);
                if (is_array($rows)) { return ['ok'=>true, 'cached'=>true, 'results'=>IntermodalRoutingService::normalizePlaceResults($rows)]; }
            }
        } catch (Throwable) { $pdo = null; }
        $url = 'https://nominatim.openstreetmap.org/search?'.http_build_query([
            'format'=>'jsonv2',
            'limit'=>5,
            'q'=>$query,
            'countrycodes'=>$countryCodes,
            'addressdetails'=>1,
        ]);
        $res = IntermodalRoutingService::httpGetJson($url, 12);
        if (empty($res['ok'])) { return $res; }
        $rows = is_array($res['json'] ?? null) ? $res['json'] : [];
        try {
            if (isset($pdo) && $pdo instanceof PDO) {
                $pdo->prepare('REPLACE INTO offer_intermodal_place_search_cache (cache_key,query_text,country_codes,raw_json,created_at,updated_at) VALUES (:k,:q,:c,:raw,NOW(),NOW())')->execute([
                    ':k'=>$cacheKey,
                    ':q'=>$query,
                    ':c'=>$countryCodes,
                    ':raw'=>json_encode($rows, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                ]);
            }
        } catch (Throwable) {}
        return ['ok'=>true, 'cached'=>false, 'results'=>IntermodalRoutingService::normalizePlaceResults($rows)];
    }
    
    public static function normalizePlaceResults(array $rows): array {
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r) || !isset($r['lat'], $r['lon'])) { continue; }
            $addr = is_array($r['address'] ?? null) ? $r['address'] : [];
            $road = trim((string)($addr['road'] ?? $addr['pedestrian'] ?? $addr['industrial'] ?? ''));
            $house = trim((string)($addr['house_number'] ?? ''));
            $street = trim($road.($house !== '' ? ' '.$house : ''));
            $city = trim((string)($addr['city'] ?? $addr['town'] ?? $addr['village'] ?? $addr['municipality'] ?? $addr['hamlet'] ?? ''));
            $zip = trim((string)($addr['postcode'] ?? ''));
            $country = strtoupper(substr((string)($addr['country_code'] ?? ''), 0, 2));
            $name = trim((string)($r['name'] ?? ''));
            if ($name === '') {
                $name = trim((string)($addr['railway'] ?? $addr['station'] ?? $addr['amenity'] ?? ''));
            }
            if ($name === '') {
                $displayParts = explode(',', (string)($r['display_name'] ?? ''));
                $name = trim((string)($displayParts[0] ?? ''));
            }
            $out[] = [
                'label'=>(string)($r['display_name'] ?? trim($name.' '.$zip.' '.$city)),
                'name'=>$name,
                'street'=>$street,
                'zip'=>$zip,
                'city'=>$city,
                'country'=>in_array($country, ['DE','AT','PL','RS'], true) ? $country : '',
                'lat'=>(string)$r['lat'],
                'lng'=>(string)$r['lon'],
                'type'=>(string)($r['type'] ?? ''),
                'category'=>(string)($r['category'] ?? ''),
            ];
        }
        return $out;
    }
    
    public static function osrmBaseUrl(): string {
        $base = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'intermodal_osrm_base_url', 'https://router.project-osrm.org'));
        return rtrim($base !== '' ? $base : 'https://router.project-osrm.org', '/');
    }
    
    public static function osmTileUrl(): string {
        $url = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'intermodal_tile_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'));
        return $url !== '' ? $url : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    }

    // OpenRailwayMap-Kachel-Overlay zum Ermitteln und Prüfen des Streckenverlaufs
    // über dem tatsächlichen Schienennetz. Leerer Wert schaltet das Overlay ab.
    // Kommerzielle Nutzung setzt laut OpenRailwayMap einen eigenen Kachelserver
    // voraus - dann diese Einstellung auf die interne URL zeigen lassen.
    public static function railwayOverlayUrl(): string {
        return trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'intermodal_railway_overlay_url', 'https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png'));
    }
    
    // Optionaler, selbst gehosteter OSRM-kompatibler Bahn-Router. Standardmäßig
    // nicht gesetzt: der öffentliche Dienst signal.eu.org ist unzuverlässig
    // erreichbar, daher wird der Verlauf über das OpenStreetMap-/OpenRailwayMap-
    // Schienennetz (Overpass-Suche) ermittelt. Wird hier eine eigene Instanz
    // hinterlegt, steht der Bahn-Router wieder als Vergleichsverfahren bereit.
    public static function railRouterBaseUrl(): string {
        return rtrim(trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'intermodal_rail_router_url', '')), '/');
    }

    public static function railRouterConfigured(): bool {
        return IntermodalRoutingService::railRouterBaseUrl() !== '';
    }

    public static function railRouterProfile(): string {
        $profile = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'intermodal_rail_router_profile', 'train'));
        return preg_match('/^[a-z_]{1,30}$/', $profile) ? $profile : 'train';
    }

    // Zweite, vom Overpass-/Dijkstra-Vorschlag unabhängige Streckenermittlung: ein
    // vorberechneter, OSRM-kompatibler Bahn-Routing-Dienst (Vorgabe signal.eu.org
    // "OSM routing for trains"). Antwortform entspricht OSRM v1, daher identisch zu
    // roadRoute() ausgewertet. Kein Runtime-Aufruf im Angebot/PDF - nur die
    // Benutzeraktion in der Streckenverwaltung. $transport ist für Tests injizierbar.
    public static function railRoute(float $fromLat, float $fromLng, float $toLat, float $toLng, ?callable $transport = null, int $timeout = 10): array {
        if ($transport === null && !IntermodalRoutingService::railRouterConfigured()) {
            return ['ok'=>false, 'message'=>'Kein Bahn-Router konfiguriert. Der Verlauf wird über das OpenStreetMap-/OpenRailwayMap-Schienennetz ermittelt; für ein zweites Verfahren eine eigene OSRM-Rail-Instanz unter intermodal_rail_router_url hinterlegen.'];
        }
        foreach ([$fromLat, $toLat] as $lat) { if (!is_finite($lat) || $lat < -90 || $lat > 90) { return ['ok'=>false, 'message'=>'Ungültige Latitude.']; } }
        foreach ([$fromLng, $toLng] as $lng) { if (!is_finite($lng) || $lng < -180 || $lng > 180) { return ['ok'=>false, 'message'=>'Ungültige Longitude.']; } }
        $transport ??= static fn(string $url, int $timeout): array => IntermodalRoutingService::httpGetJson($url, $timeout);
        $coords = $fromLng.','.$fromLat.';'.$toLng.','.$toLat;
        $url = IntermodalRoutingService::railRouterBaseUrl().'/route/v1/'.IntermodalRoutingService::railRouterProfile().'/'.$coords.'?'.http_build_query([
            'overview'=>'full',
            'geometries'=>'geojson',
            'steps'=>'false',
            'alternatives'=>'false',
            'radiuses'=>implode(';',array_fill(0,2,(int)(IntermodalRailGeometry::MAX_TERMINAL_OFFSET_KM*1000))),
        ]);
        $res = $transport($url, max(1,min(10,$timeout)));
        if (empty($res['ok'])) { return ['ok'=>false, 'message'=>(string)($res['message'] ?? 'Der Bahn-Router konnte nicht erreicht werden.')]; }
        $json = is_array($res['json'] ?? null) ? $res['json'] : [];
        if (($json['code'] ?? '') !== 'Ok') {
            $code = (string)($json['message'] ?? $json['code'] ?? 'keine Route');
            return ['ok'=>false, 'message'=>'Der Bahn-Router lieferte keine Strecke ('.$code.').'];
        }
        $route = $json['routes'][0] ?? null;
        if (!is_array($route) || !isset($route['geometry']['coordinates']) || !is_array($route['geometry']['coordinates'])) {
            return ['ok'=>false, 'message'=>'Der Bahn-Router lieferte keinen Streckenverlauf.'];
        }
        if (($route['geometry']['type'] ?? '') !== 'LineString' || count($route['geometry']['coordinates'])>50000) {
            return ['ok'=>false,'message'=>'Der Bahn-Router lieferte keinen verwendbaren Streckenverlauf.'];
        }
        $latLngs = [];
        foreach ($route['geometry']['coordinates'] as $c) {
            if (!is_array($c) || !isset($c[0],$c[1]) || !is_numeric($c[0]) || !is_numeric($c[1])
                || !is_finite((float)$c[0]) || !is_finite((float)$c[1]) || abs((float)$c[0])>180 || abs((float)$c[1])>90) {
                return ['ok'=>false,'message'=>'Der Bahn-Router lieferte ungültige Gleispunkte.'];
            }
            $latLngs[] = [(float)$c[1], (float)$c[0]];
        }
        if (count($latLngs) < 2) { return ['ok'=>false, 'message'=>'Der Bahn-Router lieferte einen zu kurzen Streckenverlauf.']; }
        return [
            'ok'=>true,
            'distance_m'=>(float)($route['distance'] ?? 0),
            'duration_s'=>(float)($route['duration'] ?? 0),
            'coords'=>$latLngs,
            'provider'=>IntermodalRoutingService::railRouterBaseUrl(),
        ];
    }

    public static function roadRoute(float $fromLat, float $fromLng, float $toLat, float $toLng): array {
        foreach ([$fromLat,$toLat] as $lat) { if ($lat < -90 || $lat > 90) { return ['ok'=>false, 'message'=>'Ungültige Latitude.']; } }
        foreach ([$fromLng,$toLng] as $lng) { if ($lng < -180 || $lng > 180) { return ['ok'=>false, 'message'=>'Ungültige Longitude.']; } }
        $coords = $fromLng.','.$fromLat.';'.$toLng.','.$toLat;
        $url = IntermodalRoutingService::osrmBaseUrl().'/route/v1/driving/'.$coords.'?'.http_build_query([
            'overview'=>'full',
            'geometries'=>'geojson',
            'steps'=>'false',
            'alternatives'=>'false',
        ]);
        $res = IntermodalRoutingService::httpGetJson($url, 12);
        if (empty($res['ok'])) { return $res; }
        $json = $res['json'];
        $route = $json['routes'][0] ?? null;
        if (!is_array($route) || !isset($route['geometry']['coordinates']) || !is_array($route['geometry']['coordinates'])) {
            return ['ok'=>false, 'message'=>'Keine Route gefunden.'];
        }
        $latLngs = [];
        foreach ($route['geometry']['coordinates'] as $c) {
            if (is_array($c) && isset($c[0], $c[1])) { $latLngs[] = [(float)$c[1], (float)$c[0]]; }
        }
        return [
            'ok'=>true,
            'distance_m'=>(float)($route['distance'] ?? 0),
            'duration_s'=>(float)($route['duration'] ?? 0),
            'coords'=>$latLngs,
        ];
    }
}
