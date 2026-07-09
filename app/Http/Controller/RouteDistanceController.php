<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\RouteDistanceService;
use PDO;
use Throwable;

final class RouteDistanceController extends AbstractController
{
    public function show(): string
    {
        \require_admin();
        Auth::requirePermission('customers.view');

        $pdo = Database::pdo();
        RouteDistanceService::ensureSchema($pdo);

        return $this->render('tools/route-distance', [
            'initialRelations' => $this->initialRelations($pdo),
            'countryOptions' => $this->countryOptions(),
            'canSaveRoutes' => Auth::can('customers.edit'),
        ]);
    }

    public function addressSearch(): string
    {
        \require_admin();
        Auth::requirePermission('customers.view');

        try {
            return $this->json([
                'ok' => true,
                'items' => $this->addressSearchItems(
                    Database::pdo(),
                    (string)($_GET['q'] ?? ''),
                    (int)($_GET['customer_id'] ?? 0),
                    40
                ),
            ]);
        } catch (Throwable $e) {
            error_log('Route address search endpoint failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'items' => [], 'message' => 'Adresssuche konnte nicht geladen werden.'], 500);
        }
    }

    public function calculate(): string
    {
        \require_admin();
        Auth::requirePermission('customers.view');

        try {
            $result = RouteDistanceService::calculate(
                Database::pdo(),
                $this->postAddress('sender'),
                $this->postAddress('recipient'),
                $this->osrmBaseUrl()
            );
            return $this->json($result);
        } catch (Throwable $e) {
            error_log('Route calculation failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function save(): string
    {
        \require_admin();
        Auth::requirePermission('customers.edit');

        try {
            $pdo = Database::pdo();
            $sender = $this->postAddress('sender');
            $recipient = $this->postAddress('recipient');
            $customerId = (int)($sender['customer_id'] ?? 0);
            $calculation = RouteDistanceService::calculate($pdo, $sender, $recipient, $this->osrmBaseUrl());
            $saved = RouteDistanceService::saveForCustomer($pdo, $customerId, (string)($_POST['route_name'] ?? ''), $calculation, \current_user_id());

            try {
                Audit::log('customer.route.saved', \current_user_id(), 'customer_route', (string)($saved['id'] ?? 0), [
                    'customer_id' => $customerId,
                    'updated' => (bool)($saved['updated'] ?? false),
                    'distance_m' => (int)($calculation['distance_m'] ?? 0),
                ]);
            } catch (Throwable) {
            }

            return $this->json([
                'ok' => true,
                'message' => !empty($saved['updated']) ? 'Bestehende Route wurde aktualisiert.' : 'Route wurde beim Kunden gespeichert.',
                'saved' => $saved,
                'customer_id' => $customerId,
            ]);
        } catch (Throwable $e) {
            error_log('Customer route save failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function delete(): never
    {
        \require_admin();
        Auth::requirePermission('customers.edit');

        $pdo = Database::pdo();
        RouteDistanceService::ensureSchema($pdo);
        $id = max(0, (int)($_POST['id'] ?? 0));
        $customerId = max(0, (int)($_POST['customer_id'] ?? 0));
        if ($id > 0 && $customerId > 0) {
            $stmt = $pdo->prepare('DELETE FROM customer_routes WHERE id=:id AND customer_id=:customer_id');
            $stmt->execute([':id' => $id, ':customer_id' => $customerId]);
            try {
                Audit::log('customer.route.deleted', \current_user_id(), 'customer_route', (string)$id, ['customer_id' => $customerId]);
            } catch (Throwable) {
            }
        }

        $this->redirect('/admin/customers/show?id='.$customerId.'&saved=1#customer-routes');
    }

    private function json(array $payload, int $status = 200): string
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<int,array<string,mixed>> */
    private function initialRelations(PDO $pdo): array
    {
        $routeId = max(0, (int)($_GET['route_id'] ?? 0));
        $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
        $initialRelations = [];

        if ($routeId > 0) {
            $savedRoute = RouteDistanceService::findSavedRoute($pdo, $routeId);
            if ($savedRoute) {
                $customerId = (int)($savedRoute['customer_id'] ?? 0);
                $initialRelations[] = [
                    'route_name' => (string)($savedRoute['route_name'] ?? ''),
                    'sender' => $this->savedRouteAddress($savedRoute, 'sender'),
                    'recipient' => $this->savedRouteAddress($savedRoute, 'recipient'),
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
            $customerAddresses = $this->addressSearchItems($pdo, '', $customerId, 30);
            $first = $customerAddresses[0] ?? null;
            if ($first) {
                $initialRelations[] = [
                    'route_name' => '',
                    'sender' => $this->searchItemAddress($first),
                    'recipient' => $this->emptyAddress(),
                ];
            }
        }

        return $initialRelations ?: [[
            'route_name' => '',
            'sender' => $this->emptyAddress(),
            'recipient' => $this->emptyAddress(),
        ]];
    }

    /** @return array<string,mixed> */
    private function savedRouteAddress(array $savedRoute, string $prefix): array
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

    /** @return array<string,mixed> */
    private function searchItemAddress(array $item): array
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

    /** @return array<string,mixed> */
    private function emptyAddress(): array
    {
        return ['customer_id' => 0, 'customer_address_id' => 0, 'company' => '', 'address_label' => '', 'street' => '', 'zip' => '', 'city' => '', 'country_code' => 'AT'];
    }

    /** @return array<string,string> */
    private function countryOptions(): array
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
            foreach (\country_options(false) as $code => $label) {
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

    /** @return array<string,string> */
    private function typeLabels(): array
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

    /** @return array<int,array<string,mixed>> */
    private function addressSearchItems(PDO $pdo, string $query = '', int $customerId = 0, int $limit = 30): array
    {
        $query = trim($query);
        $customerId = max(0, $customerId);
        $limit = max(1, min(60, $limit));
        if ($customerId <= 0 && mb_strlen($query, 'UTF-8') < 2) {
            return [];
        }
        if (!\db_table_exists($pdo, 'customers')) {
            return [];
        }

        $items = [];
        $typeLabels = $this->typeLabels();
        $hasSystemNumbers = \db_table_exists($pdo, 'customer_system_numbers');
        $hasShippingnetNumbers = \db_table_exists($pdo, 'customer_external_ids');
        $mainQualitySelect = \db_column_exists('customers', 'address_quality_status')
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
                $addressLine = trim((string)($row['street'] ?? '')).', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')).' · '.strtoupper((string)($row['country_code'] ?? ''));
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

        if (count($items) < $limit && \db_table_exists($pdo, 'customer_addresses')) {
            $items = array_merge($items, $this->subAddressItems($pdo, $query, $customerId, $limit - count($items), $typeLabels, $hasSystemNumbers, $hasShippingnetNumbers));
        }

        return array_slice($items, 0, $limit);
    }

    /** @return array<int,array<string,mixed>> */
    private function subAddressItems(PDO $pdo, string $query, int $customerId, int $limit, array $typeLabels, bool $hasSystemNumbers, bool $hasShippingnetNumbers): array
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
            $qualitySelect = \db_column_exists('customer_addresses', 'address_quality_status')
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
                $addressLine = trim((string)($row['street'] ?? '')).', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')).' · '.strtoupper((string)($row['country_code'] ?? ''));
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

    /** @return array<string,mixed> */
    private function postAddress(string $prefix): array
    {
        return [
            'customer_id' => (int)($_POST[$prefix.'_customer_id'] ?? 0),
            'customer_address_id' => (int)($_POST[$prefix.'_customer_address_id'] ?? 0),
            'company' => trim((string)($_POST[$prefix.'_company'] ?? '')),
            'address_label' => trim((string)($_POST[$prefix.'_address_label'] ?? '')),
            'street' => trim((string)($_POST[$prefix.'_street'] ?? '')),
            'zip' => trim((string)($_POST[$prefix.'_zip'] ?? '')),
            'city' => trim((string)($_POST[$prefix.'_city'] ?? '')),
            'country_code' => strtoupper(substr(trim((string)($_POST[$prefix.'_country_code'] ?? '')), 0, 2)),
        ];
    }

    private function osrmBaseUrl(): string
    {
        $base = '';
        try {
            if (function_exists('offer_setting_value')) {
                $base = trim((string)\offer_setting_value('route_osrm_base_url', ''));
                if ($base === '') {
                    $base = trim((string)\offer_setting_value('intermodal_osrm_base_url', ''));
                }
            }
        } catch (Throwable) {
        }
        if ($base === '') {
            $base = trim((string)(getenv('ROUTE_OSRM_BASE_URL') ?: getenv('OSRM_BASE_URL') ?: 'https://router.project-osrm.org'));
        }
        return rtrim($base, '/');
    }
}
