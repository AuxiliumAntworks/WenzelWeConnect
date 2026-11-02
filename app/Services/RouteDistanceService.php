<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class RouteDistanceService
{
    public const PROVIDER = 'OSRM / OpenStreetMap';

    private static bool $schemaEnsured = false;

    public static function ensureSchema(PDO $pdo): void
    {
        if (self::$schemaEnsured) {
            return;
        }
        $pdo->exec("CREATE TABLE IF NOT EXISTS route_distance_geocode_cache (
            cache_key CHAR(64) NOT NULL PRIMARY KEY,
            query_text VARCHAR(700) NOT NULL,
            country_code CHAR(2) NULL,
            latitude DECIMAL(10,7) NULL,
            longitude DECIMAL(10,7) NULL,
            display_name VARCHAR(700) NULL,
            precision_code VARCHAR(30) NOT NULL DEFAULT 'address',
            raw_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_route_geocode_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS route_distance_cache (
            cache_key CHAR(64) NOT NULL PRIMARY KEY,
            sender_latitude DECIMAL(10,7) NOT NULL,
            sender_longitude DECIMAL(10,7) NOT NULL,
            recipient_latitude DECIMAL(10,7) NOT NULL,
            recipient_longitude DECIMAL(10,7) NOT NULL,
            distance_m INT UNSIGNED NOT NULL,
            duration_s INT UNSIGNED NOT NULL DEFAULT 0,
            provider VARCHAR(100) NOT NULL,
            raw_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_route_distance_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_routes (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL,
            route_name VARCHAR(255) NOT NULL,
            sender_customer_address_id INT UNSIGNED NULL,
            recipient_customer_id INT UNSIGNED NULL,
            recipient_customer_address_id INT UNSIGNED NULL,
            sender_company VARCHAR(255) NULL,
            sender_address_label VARCHAR(180) NULL,
            sender_street VARCHAR(255) NOT NULL,
            sender_zip VARCHAR(30) NOT NULL,
            sender_city VARCHAR(180) NOT NULL,
            sender_country_code CHAR(2) NOT NULL,
            sender_latitude DECIMAL(10,7) NOT NULL,
            sender_longitude DECIMAL(10,7) NOT NULL,
            recipient_company VARCHAR(255) NULL,
            recipient_address_label VARCHAR(180) NULL,
            recipient_street VARCHAR(255) NOT NULL,
            recipient_zip VARCHAR(30) NOT NULL,
            recipient_city VARCHAR(180) NOT NULL,
            recipient_country_code CHAR(2) NOT NULL,
            recipient_latitude DECIMAL(10,7) NOT NULL,
            recipient_longitude DECIMAL(10,7) NOT NULL,
            distance_m INT UNSIGNED NOT NULL,
            duration_s INT UNSIGNED NOT NULL DEFAULT 0,
            route_provider VARCHAR(100) NOT NULL,
            route_cache_key CHAR(64) NOT NULL,
            sender_precision_code VARCHAR(30) NOT NULL DEFAULT 'address',
            recipient_precision_code VARCHAR(30) NOT NULL DEFAULT 'address',
            calculated_at DATETIME NOT NULL,
            created_by INT UNSIGNED NULL,
            updated_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            INDEX idx_customer_routes_customer (customer_id, updated_at, id),
            INDEX idx_customer_routes_sender_address (sender_customer_address_id),
            INDEX idx_customer_routes_recipient_customer (recipient_customer_id),
            INDEX idx_customer_routes_recipient_address (recipient_customer_address_id),
            INDEX idx_customer_routes_cache (route_cache_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$schemaEnsured = true;
    }

    /** @return array<string,mixed> */
    public static function normalizeAddress(array $address): array
    {
        return [
            'customer_id' => max(0, (int)($address['customer_id'] ?? 0)),
            'customer_address_id' => max(0, (int)($address['customer_address_id'] ?? 0)),
            'company' => self::clean((string)($address['company'] ?? '')),
            'address_label' => self::clean((string)($address['address_label'] ?? $address['label'] ?? '')),
            'street' => self::clean((string)($address['street'] ?? '')),
            'zip' => self::clean((string)($address['zip'] ?? '')),
            'city' => self::clean((string)($address['city'] ?? '')),
            'country_code' => strtoupper(substr(self::clean((string)($address['country_code'] ?? $address['country'] ?? '')), 0, 2)),
        ];
    }

    /** @return array<string,mixed> */
    public static function calculate(PDO $pdo, array $senderInput, array $recipientInput, ?string $osrmBaseUrl = null, ?string $travelDate = null): array
    {
        self::ensureSchema($pdo);
        $sender = self::normalizeAddress($senderInput);
        $recipient = self::normalizeAddress($recipientInput);
        self::validateAddress($sender, 'Absender');
        self::validateAddress($recipient, 'Empfänger');

        $senderGeo = self::geocode($pdo, $sender);
        $recipientGeo = self::geocode($pdo, $recipient);
        $route = self::roadRoute(
            $pdo,
            (float)$senderGeo['lat'],
            (float)$senderGeo['lng'],
            (float)$recipientGeo['lat'],
            (float)$recipientGeo['lng'],
            $osrmBaseUrl,
            $travelDate
        );

        return [
            'ok' => true,
            'sender' => $sender + [
                'lat' => (string)$senderGeo['lat'],
                'lng' => (string)$senderGeo['lng'],
                'display_name' => (string)($senderGeo['display_name'] ?? ''),
                'precision_code' => (string)($senderGeo['precision_code'] ?? 'address'),
            ],
            'recipient' => $recipient + [
                'lat' => (string)$recipientGeo['lat'],
                'lng' => (string)$recipientGeo['lng'],
                'display_name' => (string)($recipientGeo['display_name'] ?? ''),
                'precision_code' => (string)($recipientGeo['precision_code'] ?? 'address'),
            ],
            'distance_m' => (int)$route['distance_m'],
            'distance_km' => round(((int)$route['distance_m']) / 1000, 1),
            'duration_s' => (int)$route['duration_s'],
            'provider' => self::PROVIDER,
            'route_cache_key' => (string)$route['cache_key'],
            'cached' => (bool)($route['cached'] ?? false),
            'calculated_at' => date('Y-m-d H:i:s'),
            'breakdown' => $route['breakdown'] ?? null,
            'toll_network' => $route['toll_network'] ?? null,
            'warnings' => self::precisionWarnings($senderGeo, $recipientGeo),
        ];
    }

    /** @return array<string,mixed> */
    public static function saveForCustomer(PDO $pdo, int $customerId, string $routeName, array $calculation, int $userId): array
    {
        self::ensureSchema($pdo);
        if ($customerId <= 0) {
            throw new RuntimeException('Für die Speicherung muss ein Kunde ausgewählt sein.');
        }
        $customerStmt = $pdo->prepare('SELECT id, name FROM customers WHERE id=:id LIMIT 1');
        $customerStmt->execute([':id' => $customerId]);
        $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);
        if (!$customer) {
            throw new RuntimeException('Der ausgewählte Kunde wurde nicht gefunden.');
        }

        // Old open forms omit this key and must not erase a saved vehicle profile.
        $vehicleColumns = '';
        $vehicleValue = '';
        $vehicleUpdate = '';
        $vehicleParams = [];
        if (array_key_exists('toll_vehicle', $calculation)) {
            $vehicle = \App\Services\Toll\VehicleProfile::normalize($calculation['toll_vehicle']);
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'customer_routes', 'toll_vehicle_json')) {
                $vehicleColumns = ',toll_vehicle_json';
                $vehicleValue = ',:toll_vehicle_json';
                $vehicleUpdate = 'toll_vehicle_json=:toll_vehicle_json,';
                $vehicleParams[':toll_vehicle_json'] = $vehicle ? json_encode($vehicle, JSON_THROW_ON_ERROR) : null;
            } elseif ($vehicle) {
                throw new RuntimeException('Die Fahrzeugangaben können noch nicht gespeichert werden. Bitte die Datenbankaktualisierung 474 durchführen.');
            }
        }

        $sender = is_array($calculation['sender'] ?? null) ? $calculation['sender'] : [];
        $recipient = is_array($calculation['recipient'] ?? null) ? $calculation['recipient'] : [];
        $routeName = self::clean($routeName);
        if ($routeName === '') {
            $routeName = trim((string)($sender['city'] ?? '')).' → '.trim((string)($recipient['city'] ?? ''));
        }
        if ($routeName === '→' || trim(str_replace('→', '', $routeName)) === '') {
            $routeName = 'Gespeicherte Route';
        }

        $duplicate = $pdo->prepare("SELECT id FROM customer_routes
            WHERE customer_id=:customer_id
              AND LOWER(TRIM(sender_street))=LOWER(TRIM(:sender_street))
              AND LOWER(TRIM(sender_zip))=LOWER(TRIM(:sender_zip))
              AND LOWER(TRIM(sender_city))=LOWER(TRIM(:sender_city))
              AND sender_country_code=:sender_country
              AND LOWER(TRIM(recipient_street))=LOWER(TRIM(:recipient_street))
              AND LOWER(TRIM(recipient_zip))=LOWER(TRIM(:recipient_zip))
              AND LOWER(TRIM(recipient_city))=LOWER(TRIM(:recipient_city))
              AND recipient_country_code=:recipient_country
            ORDER BY id DESC LIMIT 1");
        $duplicate->execute([
            ':customer_id' => $customerId,
            ':sender_street' => (string)($sender['street'] ?? ''),
            ':sender_zip' => (string)($sender['zip'] ?? ''),
            ':sender_city' => (string)($sender['city'] ?? ''),
            ':sender_country' => (string)($sender['country_code'] ?? ''),
            ':recipient_street' => (string)($recipient['street'] ?? ''),
            ':recipient_zip' => (string)($recipient['zip'] ?? ''),
            ':recipient_city' => (string)($recipient['city'] ?? ''),
            ':recipient_country' => (string)($recipient['country_code'] ?? ''),
        ]);
        $existingId = (int)($duplicate->fetchColumn() ?: 0);

        $params = $vehicleParams + [
            ':customer_id' => $customerId,
            ':route_name' => mb_substr($routeName, 0, 255, 'UTF-8'),
            ':sender_customer_address_id' => ((int)($sender['customer_address_id'] ?? 0)) > 0 ? (int)$sender['customer_address_id'] : null,
            ':recipient_customer_id' => ((int)($recipient['customer_id'] ?? 0)) > 0 ? (int)$recipient['customer_id'] : null,
            ':recipient_customer_address_id' => ((int)($recipient['customer_address_id'] ?? 0)) > 0 ? (int)$recipient['customer_address_id'] : null,
            ':sender_company' => self::nullable((string)($sender['company'] ?? $customer['name'] ?? '')),
            ':sender_address_label' => self::nullable((string)($sender['address_label'] ?? '')),
            ':sender_street' => (string)($sender['street'] ?? ''),
            ':sender_zip' => (string)($sender['zip'] ?? ''),
            ':sender_city' => (string)($sender['city'] ?? ''),
            ':sender_country_code' => (string)($sender['country_code'] ?? ''),
            ':sender_latitude' => (float)($sender['lat'] ?? 0),
            ':sender_longitude' => (float)($sender['lng'] ?? 0),
            ':recipient_company' => self::nullable((string)($recipient['company'] ?? '')),
            ':recipient_address_label' => self::nullable((string)($recipient['address_label'] ?? '')),
            ':recipient_street' => (string)($recipient['street'] ?? ''),
            ':recipient_zip' => (string)($recipient['zip'] ?? ''),
            ':recipient_city' => (string)($recipient['city'] ?? ''),
            ':recipient_country_code' => (string)($recipient['country_code'] ?? ''),
            ':recipient_latitude' => (float)($recipient['lat'] ?? 0),
            ':recipient_longitude' => (float)($recipient['lng'] ?? 0),
            ':distance_m' => max(0, (int)($calculation['distance_m'] ?? 0)),
            ':duration_s' => max(0, (int)($calculation['duration_s'] ?? 0)),
            ':route_provider' => (string)($calculation['provider'] ?? self::PROVIDER),
            ':route_cache_key' => (string)($calculation['route_cache_key'] ?? ''),
            ':sender_precision_code' => (string)($sender['precision_code'] ?? 'address'),
            ':recipient_precision_code' => (string)($recipient['precision_code'] ?? 'address'),
            ':calculated_at' => (string)($calculation['calculated_at'] ?? date('Y-m-d H:i:s')),
        ];

        if ($existingId > 0) {
            $updateParams = $params;
            $updateParams[':uid'] = $userId > 0 ? $userId : null;
            $updateParams[':id'] = $existingId;
            $pdo->prepare("UPDATE customer_routes SET
                {$vehicleUpdate}
                route_name=:route_name,
                sender_customer_address_id=:sender_customer_address_id,
                recipient_customer_id=:recipient_customer_id,
                recipient_customer_address_id=:recipient_customer_address_id,
                sender_company=:sender_company,
                sender_address_label=:sender_address_label,
                sender_street=:sender_street,
                sender_zip=:sender_zip,
                sender_city=:sender_city,
                sender_country_code=:sender_country_code,
                sender_latitude=:sender_latitude,
                sender_longitude=:sender_longitude,
                recipient_company=:recipient_company,
                recipient_address_label=:recipient_address_label,
                recipient_street=:recipient_street,
                recipient_zip=:recipient_zip,
                recipient_city=:recipient_city,
                recipient_country_code=:recipient_country_code,
                recipient_latitude=:recipient_latitude,
                recipient_longitude=:recipient_longitude,
                distance_m=:distance_m,
                duration_s=:duration_s,
                route_provider=:route_provider,
                route_cache_key=:route_cache_key,
                sender_precision_code=:sender_precision_code,
                recipient_precision_code=:recipient_precision_code,
                calculated_at=:calculated_at,
                updated_by=:uid,
                updated_at=NOW()
                WHERE id=:id AND customer_id=:customer_id")->execute($updateParams);
            return ['id' => $existingId, 'updated' => true, 'route_name' => $routeName];
        }

        $insertParams = $params;
        $insertParams[':created_by'] = $userId > 0 ? $userId : null;
        $insertParams[':updated_by'] = $userId > 0 ? $userId : null;
        $pdo->prepare("INSERT INTO customer_routes (
            customer_id,route_name,sender_customer_address_id,recipient_customer_id,recipient_customer_address_id,
            sender_company,sender_address_label,sender_street,sender_zip,sender_city,sender_country_code,sender_latitude,sender_longitude,
            recipient_company,recipient_address_label,recipient_street,recipient_zip,recipient_city,recipient_country_code,recipient_latitude,recipient_longitude,
            distance_m,duration_s,route_provider,route_cache_key,sender_precision_code,recipient_precision_code,calculated_at,created_by,updated_by,created_at,updated_at{$vehicleColumns}
        ) VALUES (
            :customer_id,:route_name,:sender_customer_address_id,:recipient_customer_id,:recipient_customer_address_id,
            :sender_company,:sender_address_label,:sender_street,:sender_zip,:sender_city,:sender_country_code,:sender_latitude,:sender_longitude,
            :recipient_company,:recipient_address_label,:recipient_street,:recipient_zip,:recipient_city,:recipient_country_code,:recipient_latitude,:recipient_longitude,
            :distance_m,:duration_s,:route_provider,:route_cache_key,:sender_precision_code,:recipient_precision_code,:calculated_at,:created_by,:updated_by,NOW(),NOW(){$vehicleValue}
        )")->execute($insertParams);

        $candidateId = (int)$pdo->lastInsertId();
        $id = 0;
        if ($candidateId > 0) {
            $verify = $pdo->prepare('SELECT id FROM customer_routes WHERE id=:id AND customer_id=:customer_id AND route_cache_key=:route_cache_key LIMIT 1');
            $verify->execute([':id' => $candidateId, ':customer_id' => $customerId, ':route_cache_key' => (string)$params[':route_cache_key']]);
            $id = (int)($verify->fetchColumn() ?: 0);
        }
        if ($id <= 0) {
            $st = $pdo->prepare('SELECT id FROM customer_routes WHERE customer_id=:customer_id AND route_cache_key=:route_cache_key AND created_at >= (NOW() - INTERVAL 2 MINUTE) ORDER BY id DESC LIMIT 1');
            $st->execute([':customer_id' => $customerId, ':route_cache_key' => (string)$params[':route_cache_key']]);
            $id = (int)($st->fetchColumn() ?: 0);
        }
        if ($id <= 0) {
            throw new RuntimeException('Die Route wurde gespeichert, die Datensatz-ID konnte jedoch nicht verifiziert werden.');
        }
        return ['id' => $id, 'updated' => false, 'route_name' => $routeName];
    }

    /** @return array<string,mixed>|null */
    public static function deleteForCustomer(PDO $pdo, int $routeId, int $customerId): void
    {
        if ($routeId <= 0 || $customerId <= 0) { return; }
        $stmt = $pdo->prepare('DELETE FROM customer_routes WHERE id=:id AND customer_id=:customer_id');
        $stmt->execute([':id' => $routeId, ':customer_id' => $customerId]);
    }

    public static function findSavedRoute(PDO $pdo, int $routeId): ?array
    {
        self::ensureSchema($pdo);
        if ($routeId <= 0) {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM customer_routes WHERE id=:id LIMIT 1');
        $st->execute([':id' => $routeId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function routesForCustomer(PDO $pdo, int $customerId, int $limit = 100): array
    {
        self::ensureSchema($pdo);
        $limit = max(1, min(500, $limit));
        $st = $pdo->prepare('SELECT * FROM customer_routes WHERE customer_id=:customer_id ORDER BY updated_at DESC, id DESC LIMIT '.$limit);
        $st->execute([':customer_id' => $customerId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private static function validateAddress(array $address, string $label): void
    {
        foreach (['street' => 'Straße', 'zip' => 'PLZ', 'city' => 'Ort', 'country_code' => 'Land'] as $field => $fieldLabel) {
            if (trim((string)($address[$field] ?? '')) === '') {
                throw new RuntimeException($label.': '.$fieldLabel.' fehlt.');
            }
        }
        if (!preg_match('/^[A-Z]{2}$/', (string)$address['country_code'])) {
            throw new RuntimeException($label.': Ungültiger Ländercode.');
        }
    }

    /** @return array<string,mixed> */
    private static function geocode(PDO $pdo, array $address): array
    {
        $countryCode = strtolower((string)$address['country_code']);
        $full = self::addressQuery($address, true);
        $place = self::addressQuery($address, false);
        $cacheKey = hash('sha256', mb_strtolower($full.'|'.$countryCode, 'UTF-8'));

        $cached = $pdo->prepare('SELECT latitude,longitude,display_name,precision_code FROM route_distance_geocode_cache WHERE cache_key=:cache_key LIMIT 1');
        $cached->execute([':cache_key' => $cacheKey]);
        $row = $cached->fetch(PDO::FETCH_ASSOC);
        if ($row && $row['latitude'] !== null && $row['longitude'] !== null) {
            return [
                'lat' => (string)$row['latitude'],
                'lng' => (string)$row['longitude'],
                'display_name' => (string)($row['display_name'] ?? ''),
                'precision_code' => (string)($row['precision_code'] ?? 'address'),
                'cached' => true,
            ];
        }

        $attempts = [
            ['query' => $full, 'precision' => 'address'],
        ];
        if ($place !== $full) {
            $attempts[] = ['query' => $place, 'precision' => 'place'];
        }

        $lastMessage = 'Keine Koordinaten gefunden.';
        foreach ($attempts as $attempt) {
            $response = self::nominatimSearch((string)$attempt['query'], $countryCode);
            if (empty($response['ok'])) {
                $lastMessage = (string)($response['message'] ?? $lastMessage);
                continue;
            }
            $result = $response['result'];
            $lat = (string)$result['lat'];
            $lng = (string)$result['lon'];
            $display = (string)($result['display_name'] ?? '');
            $precision = self::geocodePrecision($result, (string)$attempt['precision']);
            $pdo->prepare('REPLACE INTO route_distance_geocode_cache (cache_key,query_text,country_code,latitude,longitude,display_name,precision_code,raw_json,created_at,updated_at) VALUES (:cache_key,:query_text,:country_code,:latitude,:longitude,:display_name,:precision_code,:raw_json,NOW(),NOW())')->execute([
                ':cache_key' => $cacheKey,
                ':query_text' => $full,
                ':country_code' => strtoupper($countryCode),
                ':latitude' => $lat,
                ':longitude' => $lng,
                ':display_name' => $display,
                ':precision_code' => $precision,
                ':raw_json' => json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            return [
                'lat' => $lat,
                'lng' => $lng,
                'display_name' => $display,
                'precision_code' => $precision,
                'cached' => false,
            ];
        }

        throw new RuntimeException('Adresse konnte nicht eindeutig gefunden werden: '.$full.'. '.$lastMessage);
    }

    /** @return array<string,mixed> */
    private static function roadRoute(PDO $pdo, float $senderLat, float $senderLng, float $recipientLat, float $recipientLng, ?string $osrmBaseUrl, ?string $travelDate = null): array
    {
        foreach ([$senderLat, $recipientLat] as $lat) {
            if ($lat < -90 || $lat > 90) {
                throw new RuntimeException('Ungültige geografische Breite.');
            }
        }
        foreach ([$senderLng, $recipientLng] as $lng) {
            if ($lng < -180 || $lng > 180) {
                throw new RuntimeException('Ungültige geografische Länge.');
            }
        }

        $baseUrl = trim((string)$osrmBaseUrl);
        if ($baseUrl === '') {
            $baseUrl = trim((string)(getenv('ROUTE_OSRM_BASE_URL') ?: getenv('OSRM_BASE_URL') ?: 'https://router.project-osrm.org'));
        }
        $baseUrl = rtrim($baseUrl, '/');
        $cacheKey = hash('sha256', implode('|', [
            number_format($senderLat, 6, '.', ''),
            number_format($senderLng, 6, '.', ''),
            number_format($recipientLat, 6, '.', ''),
            number_format($recipientLng, 6, '.', ''),
            $baseUrl,
            'driving-v2-full-geometry',
        ]));

        $cached = $pdo->prepare('SELECT distance_m,duration_s,provider,raw_json FROM route_distance_cache WHERE cache_key=:cache_key LIMIT 1');
        $cached->execute([':cache_key' => $cacheKey]);
        $row = $cached->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $raw = json_decode((string)($row['raw_json'] ?? ''), true);
            $raw = is_array($raw) ? $raw : [];
            $breakdown = \App\Services\RouteAreas\OsrmRouteBreakdown::safe($raw);
            if (($breakdown['status'] ?? '') !== 'unavailable' && ($raw['_weconnect_areas'] ?? null) !== $breakdown) {
                $raw['_weconnect_areas'] = $breakdown;
                $pdo->prepare('UPDATE route_distance_cache SET raw_json=:raw_json WHERE cache_key=:cache_key')->execute([
                    ':raw_json'=>json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ':cache_key'=>$cacheKey,
                ]);
            }
            return [
                'distance_m' => (int)$row['distance_m'],
                'duration_s' => (int)$row['duration_s'],
                'provider' => (string)$row['provider'],
                'cache_key' => $cacheKey,
                'cached' => true,
                'breakdown' => $breakdown,
                'toll_network' => \App\Services\TollNetwork\RouteAnalysis::safe($raw, $travelDate),
            ];
        }

        $coords = $senderLng.','.$senderLat.';'.$recipientLng.','.$recipientLat;
        $url = $baseUrl.'/route/v1/driving/'.$coords.'?'.http_build_query([
            'overview' => 'full',
            'geometries' => 'geojson',
            'annotations' => 'distance',
            'steps' => 'false',
            'alternatives' => 'false',
        ]);
        $response = self::httpGetJson($url, 18, [], 16777216);
        if (empty($response['ok'])) {
            throw new RuntimeException((string)($response['message'] ?? 'Routendienst konnte nicht erreicht werden.'));
        }
        $route = $response['json']['routes'][0] ?? null;
        if (!is_array($route) || !isset($route['distance'])) {
            $code = (string)($response['json']['code'] ?? 'NoRoute');
            throw new RuntimeException('Für diese Adressen wurde keine befahrbare Straßenroute gefunden ('.$code.').');
        }
        $distance = max(0, (int)round((float)$route['distance']));
        $duration = max(0, (int)round((float)($route['duration'] ?? 0)));
        if ($distance <= 0) {
            throw new RuntimeException('Der Routendienst lieferte keine verwertbare Straßenentfernung.');
        }

        $breakdown = \App\Services\RouteAreas\OsrmRouteBreakdown::safe($route);
        $route['_weconnect_areas'] = $breakdown;

        $pdo->prepare('REPLACE INTO route_distance_cache (cache_key,sender_latitude,sender_longitude,recipient_latitude,recipient_longitude,distance_m,duration_s,provider,raw_json,created_at,updated_at) VALUES (:cache_key,:sender_latitude,:sender_longitude,:recipient_latitude,:recipient_longitude,:distance_m,:duration_s,:provider,:raw_json,NOW(),NOW())')->execute([
            ':cache_key' => $cacheKey,
            ':sender_latitude' => $senderLat,
            ':sender_longitude' => $senderLng,
            ':recipient_latitude' => $recipientLat,
            ':recipient_longitude' => $recipientLng,
            ':distance_m' => $distance,
            ':duration_s' => $duration,
            ':provider' => self::PROVIDER,
            ':raw_json' => json_encode($route, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);

        return [
            'distance_m' => $distance,
            'duration_s' => $duration,
            'provider' => self::PROVIDER,
            'cache_key' => $cacheKey,
            'cached' => false,
            'breakdown' => $breakdown,
            'toll_network' => \App\Services\TollNetwork\RouteAnalysis::safe($route, $travelDate),
        ];
    }

    /** @return array<string,mixed> */
    private static function nominatimSearch(string $query, string $countryCode): array
    {
        $params = [
            'format' => 'jsonv2',
            'limit' => 1,
            'addressdetails' => 1,
            'q' => $query,
        ];
        if (preg_match('/^[a-z]{2}$/', $countryCode)) {
            $params['countrycodes'] = $countryCode;
        }
        $email = trim((string)(getenv('ROUTE_NOMINATIM_EMAIL') ?: ''));
        if ($email !== '') {
            $params['email'] = $email;
        }
        $response = self::httpGetJson('https://nominatim.openstreetmap.org/search?'.http_build_query($params), 15, [
            'User-Agent: Wenzel-WeConnect-RouteTool/1.0',
        ]);
        if (empty($response['ok'])) {
            return $response;
        }
        $row = $response['json'][0] ?? null;
        if (!is_array($row) || !isset($row['lat'], $row['lon'])) {
            return ['ok' => false, 'message' => 'Keine passenden Koordinaten gefunden.'];
        }
        return ['ok' => true, 'result' => $row];
    }

    /** @return array<string,mixed> */
    private static function httpGetJson(string $url, int $timeout, array $extraHeaders = [], ?int $maxBytes = null): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'message' => 'Die PHP-cURL-Erweiterung ist nicht verfügbar.'];
        }
        $headers = array_merge(['Accept: application/json'], $extraHeaders);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'Wenzel-WeConnect-RouteTool/1.0',
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $limitedBody = ''; $tooLarge = false;
        if ($maxBytes !== null) {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, static function($handle, string $chunk) use (&$limitedBody, &$tooLarge, $maxBytes): int {
                if (strlen($limitedBody) + strlen($chunk) > $maxBytes) { $tooLarge = true; return 0; }
                $limitedBody .= $chunk; return strlen($chunk);
            });
        }
        $body = curl_exec($ch);
        if ($tooLarge) return ['ok'=>false, 'message'=>'Die Routenantwort überschreitet die unterstützte Größe.'];
        if ($maxBytes !== null && $body !== false) $body = $limitedBody;
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        if ($body === false || $status < 200 || $status >= 300) {
            return ['ok' => false, 'message' => 'Externer Routendienst konnte nicht erreicht werden'.($status > 0 ? ' (HTTP '.$status.')' : '.').($error !== '' ? ' '.$error : '')];
        }
        $json = json_decode((string)$body, true);
        if (!is_array($json)) {
            return ['ok' => false, 'message' => 'Der Routendienst lieferte keine gültige JSON-Antwort.'];
        }
        return ['ok' => true, 'json' => $json];
    }

    private static function addressQuery(array $address, bool $includeStreet): string
    {
        $parts = [];
        if ($includeStreet && trim((string)($address['street'] ?? '')) !== '') {
            $parts[] = trim((string)$address['street']);
        }
        $place = trim(trim((string)($address['zip'] ?? '')).' '.trim((string)($address['city'] ?? '')));
        if ($place !== '') {
            $parts[] = $place;
        }
        $country = trim((string)($address['country_code'] ?? ''));
        if ($country !== '') {
            $parts[] = $country;
        }
        return implode(', ', $parts);
    }

    private static function geocodePrecision(array $result, string $fallback): string
    {
        $address = is_array($result['address'] ?? null) ? $result['address'] : [];
        if (trim((string)($address['house_number'] ?? '')) !== '') {
            return 'address';
        }
        if (trim((string)($address['road'] ?? $address['pedestrian'] ?? $address['footway'] ?? '')) !== '') {
            return 'street';
        }
        return $fallback === 'address' ? 'place' : $fallback;
    }

    /** @return array<int,string> */
    private static function precisionWarnings(array $senderGeo, array $recipientGeo): array
    {
        $warnings = [];
        foreach ([['name'=>'Absenderadresse','geo'=>$senderGeo], ['name'=>'Empfängeradresse','geo'=>$recipientGeo]] as $entry) {
            $precision = (string)($entry['geo']['precision_code'] ?? 'address');
            if ($precision === 'street') {
                $warnings[] = 'Die '.$entry['name'].' wurde auf Straßenebene gefunden; die Hausnummer konnte nicht eindeutig bestätigt werden.';
            } elseif ($precision !== 'address') {
                $warnings[] = 'Die '.$entry['name'].' wurde nur auf Orts-/PLZ-Ebene gefunden. Entfernung bitte prüfen.';
            }
        }
        return $warnings;
    }

    private static function clean(string $value): string
    {
        return trim((string)(preg_replace('/\s+/u', ' ', $value) ?? $value));
    }

    private static function nullable(string $value): ?string
    {
        $value = self::clean($value);
        return $value !== '' ? $value : null;
    }
}
