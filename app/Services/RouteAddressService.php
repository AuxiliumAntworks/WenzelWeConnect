<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
final class RouteAddressService
{
    public static function initialRelations(PDO $pdo, array $query): array
    {
        $routeId = max(0, (int)($query['route_id'] ?? 0));
        $customerId = max(0, (int)($query['customer_id'] ?? 0));
        $initialRelations = [];

        if ($routeId > 0) {
            $savedRoute = RouteDistanceService::findSavedRoute($pdo, $routeId);
            if ($savedRoute) {
                $customerId = (int)($savedRoute['customer_id'] ?? 0);
                $initialRelations[] = [
                    'route_name' => (string)($savedRoute['route_name'] ?? ''),
                    'toll_vehicle' => \App\Services\Toll\VehicleProfile::fromStored($savedRoute['toll_vehicle_json'] ?? null),
                    'sender' => self::savedRouteAddress($savedRoute, 'sender'),
                    'recipient' => self::savedRouteAddress($savedRoute, 'recipient'),
                    'calculation' => [
                        'ok' => true,
                        'distance_m' => (int)($savedRoute['distance_m'] ?? 0),
                        'distance_km' => round(((int)($savedRoute['distance_m'] ?? 0)) / 1000, 1),
                        'duration_s' => (int)($savedRoute['duration_s'] ?? 0),
                        'provider' => (string)($savedRoute['route_provider'] ?? RouteDistanceService::PROVIDER),
                        'route_cache_key' => (string)($savedRoute['route_cache_key'] ?? ''),
                        'calculated_at' => (string)($savedRoute['calculated_at'] ?? ''),
                        'warnings' => [],
                    ],
                ];
            }
        }

        if (!$initialRelations && $customerId > 0) {
            $customerAddresses = self::addressSearchItems($pdo, '', $customerId, 30);
            $first = $customerAddresses[0] ?? null;
            if ($first) {
                $initialRelations[] = [
                    'route_name' => '',
                    'sender' => self::searchItemAddress($first),
                    'recipient' => self::emptyAddress(),
                ];
            }
        }

        return $initialRelations ?: [[
            'route_name' => '',
            'sender' => self::emptyAddress(),
            'recipient' => self::emptyAddress(),
        ]];
    }

    public static function savedRouteAddress(array $savedRoute, string $prefix): array
    {
        return [
            'customer_id' => (int)($savedRoute[$prefix === 'sender' ? 'customer_id' : 'recipient_customer_id'] ?? 0),
            'customer_address_id' => (int)($savedRoute[$prefix.'_customer_address_id'] ?? 0),
            'company' => (string)($savedRoute[$prefix.'_company'] ?? ''),
            'address_label' => (string)($savedRoute[$prefix.'_address_label'] ?? ''),
            'street' => (string)($savedRoute[$prefix.'_street'] ?? ''),
            'zip' => (string)($savedRoute[$prefix.'_zip'] ?? ''),
            'city' => (string)($savedRoute[$prefix.'_city'] ?? ''),
            'country_code' => (string)($savedRoute[$prefix.'_country_code'] ?? 'AT'),
        ];
    }

    public static function searchItemAddress(array $item): array
    {
        return [
            'customer_id' => (int)($item['customer_id'] ?? 0),
            'customer_address_id' => (int)($item['customer_address_id'] ?? 0),
            'company' => (string)($item['company'] ?? ''),
            'address_label' => (string)($item['address_label'] ?? ''),
            'street' => (string)($item['street'] ?? ''),
            'zip' => (string)($item['zip'] ?? ''),
            'city' => (string)($item['city'] ?? ''),
            'country_code' => (string)($item['country_code'] ?? 'AT'),
        ];
    }

    public static function emptyAddress(): array
    {
        return ['customer_id' => 0, 'customer_address_id' => 0, 'company' => '', 'address_label' => '', 'street' => '', 'zip' => '', 'city' => '', 'country_code' => 'AT'];
    }

    public static function countryOptions(PDO $pdo): array
    {
        $defaults = [
            'AL' => 'Albanien', 'AD' => 'Andorra', 'AT' => 'Österreich', 'BE' => 'Belgien', 'BY' => 'Belarus', 'BA' => 'Bosnien und Herzegowina',
            'BG' => 'Bulgarien', 'CY' => 'Zypern', 'CZ' => 'Tschechien', 'DE' => 'Deutschland', 'DK' => 'Dänemark', 'EE' => 'Estland', 'ES' => 'Spanien',
            'FI' => 'Finnland', 'FR' => 'Frankreich', 'GB' => 'Vereinigtes Königreich', 'GR' => 'Griechenland', 'HR' => 'Kroatien', 'HU' => 'Ungarn',
            'IE' => 'Irland', 'IS' => 'Island', 'IT' => 'Italien', 'LI' => 'Liechtenstein', 'LT' => 'Litauen', 'LU' => 'Luxemburg', 'LV' => 'Lettland',
            'MC' => 'Monaco', 'MD' => 'Moldau', 'ME' => 'Montenegro', 'MK' => 'Nordmazedonien', 'MT' => 'Malta', 'NL' => 'Niederlande',
            'NO' => 'Norwegen', 'PL' => 'Polen', 'PT' => 'Portugal', 'RO' => 'Rumänien', 'RS' => 'Serbien', 'RU' => 'Russland', 'SE' => 'Schweden',
            'CH' => 'Schweiz', 'SI' => 'Slowenien', 'SK' => 'Slowakei', 'SM' => 'San Marino', 'TR' => 'Türkei', 'UA' => 'Ukraine', 'VA' => 'Vatikanstadt',
            'XK' => 'Kosovo',
        ];
        try {
            foreach (\App\Services\CountryCatalogService::options($pdo, false) as $code => $label) {
                $code = strtoupper(trim((string)$code));
                if ($code !== '') {
                    $defaults[$code] = (string)$label;
                }
            }
        } catch (Throwable) {
        }
        asort($defaults, SORT_NATURAL | SORT_FLAG_CASE);
        return $defaults;
    }

    public static function typeLabels(): array
    {
        return [
            'main' => 'Hauptadresse',
            'project' => 'Projektadresse',
            'billing' => 'Rechnungsadresse',
            'shipping' => 'Versandadresse',
            'loading' => 'Abhol-/Ladestelle',
            'delivery' => 'Lieferadresse',
            'warehouse' => 'Lager',
            'branch' => 'Niederlassung',
            'other' => 'Sonstige Adresse',
        ];
    }

    public static function addressSearchItems(PDO $pdo, string $query = '', int $customerId = 0, int $limit = 30): array
    {
        $query = trim($query);
        $customerId = max(0, $customerId);
        $limit = max(1, min(60, $limit));
        if ($customerId <= 0 && mb_strlen($query, 'UTF-8') < 2) {
            return [];
        }
        if (!\App\Core\DatabaseSchema::tableExists($pdo, 'customers')) {
            return [];
        }

        $items = [];
        $typeLabels = self::typeLabels();
        $hasSystemNumbers = \App\Core\DatabaseSchema::tableExists($pdo, 'customer_system_numbers');
        $hasShippingnetNumbers = \App\Core\DatabaseSchema::tableExists($pdo, 'customer_external_ids');
        $mainQualitySelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'customers', 'address_quality_status')
            ? ',c.address_quality_status,c.address_quality_reason,c.address_quality_source'
            : ',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';
        $mainWhere = ['c.status <> "archived"'];
        $mainParams = [];
        if ($customerId > 0) {
            $mainWhere[] = 'c.id=:customer_id';
            $mainParams[':customer_id'] = $customerId;
        }
        if ($query !== '') {
            $searchParts = [];
            foreach (['c.name', 'c.legal_name', 'c.main_customer_number', 'c.street', 'c.zip', 'c.city', 'c.country_code'] as $index => $column) {
                $placeholder = ':route_main_q'.$index;
                $searchParts[] = $column.' LIKE '.$placeholder;
                $mainParams[$placeholder] = '%'.$query.'%';
            }
            if ($hasSystemNumbers) {
                $searchParts[] = 'EXISTS (SELECT 1 FROM customer_system_numbers csn WHERE csn.customer_id=c.id AND csn.customer_number LIKE :route_main_system_q)';
                $mainParams[':route_main_system_q'] = '%'.$query.'%';
            }
            if ($hasShippingnetNumbers) {
                $searchParts[] = 'EXISTS (SELECT 1 FROM customer_external_ids cei WHERE cei.customer_id=c.id AND cei.source="shippingnet" AND cei.is_active=1 AND (cei.source_customer_number LIKE :route_main_sn_q OR cei.external_address_id LIKE :route_main_sn_addr_q))';
                $mainParams[':route_main_sn_q'] = '%'.$query.'%';
                $mainParams[':route_main_sn_addr_q'] = '%'.$query.'%';
            }
            $mainWhere[] = '('.implode(' OR ', $searchParts).')';
        }

        try {
            $stmt = $pdo->prepare('SELECT c.id AS customer_id,c.name AS customer_name,c.main_customer_number,c.street,c.zip,c.city,c.country_code'.$mainQualitySelect.'
                    FROM customers c WHERE '.implode(' AND ', $mainWhere).' ORDER BY c.name,c.id LIMIT '.$limit);
            $stmt->execute($mainParams);
            foreach ($stmt->fetchAll() ?: [] as $row) {
                if (trim((string)($row['street'] ?? '')).trim((string)($row['zip'] ?? '')).trim((string)($row['city'] ?? '')) === '') {
                    continue;
                }
                $addressLine = trim((string)($row['street'] ?? '')).', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')).' · '.CountryDisplayService::name((string)($row['country_code'] ?? ''));
                $qualityStatus = (string)($row['address_quality_status'] ?? '');
                $qualityReason = trim((string)($row['address_quality_reason'] ?? ''));
                $qualityWarning = $qualityStatus !== '' ? 'ACHTUNG Adresse pruefen'.($qualityReason !== '' ? ': '.$qualityReason : '') : '';
                $items[] = [
                    'key' => 'customer:'.(int)$row['customer_id'].':main',
                    'source' => 'customer_main',
                    'customer_id' => (int)$row['customer_id'],
                    'customer_address_id' => 0,
                    'customer_name' => (string)($row['customer_name'] ?? ''),
                    'customer_number' => (string)($row['main_customer_number'] ?? ''),
                    'type' => 'main',
                    'type_label' => 'Hauptadresse',
                    'address_label' => 'Hauptadresse',
                    'company' => (string)($row['customer_name'] ?? ''),
                    'street' => (string)($row['street'] ?? ''),
                    'zip' => (string)($row['zip'] ?? ''),
                    'city' => (string)($row['city'] ?? ''),
                    'country_code' => strtoupper((string)($row['country_code'] ?? 'AT')),
                    'display' => (string)($row['customer_name'] ?? '').' · Hauptadresse',
                    'subline' => ($qualityWarning !== '' ? $qualityWarning.' · ' : '').$addressLine.((string)($row['main_customer_number'] ?? '') !== '' ? ' · '.(string)$row['main_customer_number'] : ''),
                    'address_quality_status' => $qualityStatus,
                    'address_quality_reason' => $qualityReason,
                    'address_quality_source' => (string)($row['address_quality_source'] ?? ''),
                    'address_quality_warning' => $qualityWarning,
                ];
            }
        } catch (Throwable $e) {
            error_log('Route address main search failed: '.$e->getMessage());
        }

        if (count($items) < $limit && \App\Core\DatabaseSchema::tableExists($pdo, 'customer_addresses')) {
            $items = array_merge($items, self::subAddressItems($pdo, $query, $customerId, $limit - count($items), $typeLabels, $hasSystemNumbers, $hasShippingnetNumbers));
        }

        return array_slice($items, 0, $limit);
    }

    public static function subAddressItems(PDO $pdo, string $query, int $customerId, int $limit, array $typeLabels, bool $hasSystemNumbers, bool $hasShippingnetNumbers): array
    {
        $subWhere = ['c.status <> "archived"'];
        $subParams = [];
        if ($customerId > 0) {
            $subWhere[] = 'ca.customer_id=:customer_id';
            $subParams[':customer_id'] = $customerId;
        }
        if ($query !== '') {
            $searchParts = [];
            foreach (['c.name', 'c.main_customer_number', 'ca.label', 'ca.name', 'ca.street', 'ca.zip', 'ca.city', 'ca.country_code'] as $index => $column) {
                $placeholder = ':route_sub_q'.$index;
                $searchParts[] = $column.' LIKE '.$placeholder;
                $subParams[$placeholder] = '%'.$query.'%';
            }
            if ($hasSystemNumbers) {
                $searchParts[] = 'EXISTS (SELECT 1 FROM customer_system_numbers csn WHERE csn.customer_id=c.id AND csn.customer_number LIKE :route_sub_system_q)';
                $subParams[':route_sub_system_q'] = '%'.$query.'%';
            }
            if ($hasShippingnetNumbers) {
                $searchParts[] = 'EXISTS (SELECT 1 FROM customer_external_ids cei WHERE cei.customer_id=c.id AND cei.source="shippingnet" AND cei.is_active=1 AND (cei.source_customer_number LIKE :route_sub_sn_q OR cei.external_address_id LIKE :route_sub_sn_addr_q))';
                $subParams[':route_sub_sn_q'] = '%'.$query.'%';
                $subParams[':route_sub_sn_addr_q'] = '%'.$query.'%';
            }
            $subWhere[] = '('.implode(' OR ', $searchParts).')';
        }

        try {
            $qualitySelect = \App\Core\DatabaseSchema::hasColumn($pdo, 'customer_addresses', 'address_quality_status')
                ? ',ca.address_quality_status,ca.address_quality_reason,ca.address_quality_source'
                : ',NULL AS address_quality_status,NULL AS address_quality_reason,NULL AS address_quality_source';
            $stmt = $pdo->prepare('SELECT ca.id,ca.customer_id,ca.address_type,ca.label,ca.name,ca.street,ca.zip,ca.city,ca.country_code,ca.is_default,c.name AS customer_name,c.main_customer_number'.$qualitySelect.'
                    FROM customer_addresses ca JOIN customers c ON c.id=ca.customer_id
                    WHERE '.implode(' AND ', $subWhere).'
                    ORDER BY c.name,ca.is_default DESC,ca.address_type,ca.label,ca.city,ca.id LIMIT '.$limit);
            $stmt->execute($subParams);
            $items = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                if (trim((string)($row['street'] ?? '')).trim((string)($row['zip'] ?? '')).trim((string)($row['city'] ?? '')) === '') {
                    continue;
                }
                $type = (string)($row['address_type'] ?? 'other');
                $typeLabel = $typeLabels[$type] ?? ucfirst($type);
                $label = trim((string)($row['label'] ?? '')) ?: $typeLabel;
                $company = trim((string)($row['name'] ?? '')) ?: (string)($row['customer_name'] ?? '');
                $addressLine = trim((string)($row['street'] ?? '')).', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')).' · '.CountryDisplayService::name((string)($row['country_code'] ?? ''));
                $qualityStatus = (string)($row['address_quality_status'] ?? '');
                $qualityReason = trim((string)($row['address_quality_reason'] ?? ''));
                $qualityWarning = $qualityStatus !== '' ? 'ACHTUNG Adresse pruefen'.($qualityReason !== '' ? ': '.$qualityReason : '') : '';
                $items[] = [
                    'key' => 'customer:'.(int)$row['customer_id'].':address:'.(int)$row['id'],
                    'source' => 'customer_address',
                    'customer_id' => (int)$row['customer_id'],
                    'customer_address_id' => (int)$row['id'],
                    'customer_name' => (string)($row['customer_name'] ?? ''),
                    'customer_number' => (string)($row['main_customer_number'] ?? ''),
                    'type' => $type,
                    'type_label' => $typeLabel,
                    'address_label' => $label,
                    'company' => $company,
                    'street' => (string)($row['street'] ?? ''),
                    'zip' => (string)($row['zip'] ?? ''),
                    'city' => (string)($row['city'] ?? ''),
                    'country_code' => strtoupper((string)($row['country_code'] ?? 'AT')),
                    'display' => (string)($row['customer_name'] ?? '').' · '.$label,
                    'subline' => ($qualityWarning !== '' ? $qualityWarning.' · ' : '').$addressLine.' · '.$typeLabel.((string)($row['main_customer_number'] ?? '') !== '' ? ' · '.(string)$row['main_customer_number'] : ''),
                    'address_quality_status' => $qualityStatus,
                    'address_quality_reason' => $qualityReason,
                    'address_quality_source' => (string)($row['address_quality_source'] ?? ''),
                    'address_quality_warning' => $qualityWarning,
                ];
            }
            return $items;
        } catch (Throwable $e) {
            error_log('Route address sub search failed: '.$e->getMessage());
            return [];
        }
    }

    public static function postAddress(array $input, string $prefix): array
    {
        return [
            'customer_id' => (int)($input[$prefix.'_customer_id'] ?? 0),
            'customer_address_id' => (int)($input[$prefix.'_customer_address_id'] ?? 0),
            'company' => trim((string)($input[$prefix.'_company'] ?? '')),
            'address_label' => trim((string)($input[$prefix.'_address_label'] ?? '')),
            'street' => trim((string)($input[$prefix.'_street'] ?? '')),
            'zip' => trim((string)($input[$prefix.'_zip'] ?? '')),
            'city' => trim((string)($input[$prefix.'_city'] ?? '')),
            'country_code' => strtoupper(substr(trim((string)($input[$prefix.'_country_code'] ?? '')), 0, 2)),
        ];
    }

    public static function osrmBaseUrl(PDO $pdo): string
    {
        $base = '';
        try {
            $base = trim((string)OfferSettingStore::get($pdo, 'route_osrm_base_url', ''));
            if ($base === '') {
                $base = trim((string)OfferSettingStore::get($pdo, 'intermodal_osrm_base_url', ''));
            }
        } catch (Throwable) {
        }
        if ($base === '') {
            $base = trim((string)(getenv('ROUTE_OSRM_BASE_URL') ?: getenv('OSRM_BASE_URL') ?: 'https://router.project-osrm.org'));
        }
        return rtrim($base, '/');
    }
}
