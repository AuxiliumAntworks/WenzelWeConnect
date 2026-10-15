<?php
declare(strict_types=1);

namespace App\Services;

final class OfferWarehouseService
{
    public static function cleanDecimal(string $value): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        $value = str_replace(["\xc2\xa0", ' '], '', $value);
        return $value;
    }

    public static function emptyModule(string $type = 'storage'): array {
        return [
            'type' => $type,
            'title' => '',
            'description' => '',
            'unit' => '',
            'price_value' => '',
            'quantity' => '',
            'storage_type' => '',
            'loading_unit' => '',
            'storage_location' => '',
            'sort_order' => 100,
            'is_active' => true,
        ];
    }

    public static function normalizeModule(array $row, int $index = 0, ?array $catalog = null): array {
        $defs = $catalog['definitions'] ?? \App\Services\OfferWarehouseCatalogService::moduleDefinitions();
        $fallbackType = (string)(array_key_first($defs) ?: 'storage');
        $type = trim((string)($row['type'] ?? $row['module_type'] ?? ''));
        if ($type === '' || !isset($defs[$type])) { $type = $fallbackType; }
        $units = (array)($defs[$type]['units'] ?? []);
        $unit = \App\Services\OfferWarehouseCatalogService::normalizeModuleUnit($type, (string)($row['unit'] ?? $row['price_unit'] ?? ''));
        if ($unit === '' || !isset($units[$unit])) { $unit = (string)array_key_first($units); }
        $title = trim((string)($row['title'] ?? ''));
        if ($title === '' || \App\Services\OfferWarehouseCatalogService::moduleTitleIsDefaultForOtherType($title, $type, $defs)) { $title = \App\Services\OfferWarehouseCatalogService::moduleTypeLabel($type, $defs); }
        $activeRaw = $row['is_active'] ?? $row['active'] ?? true;
        $isActive = !($activeRaw === false || $activeRaw === 0 || $activeRaw === '0');
        return [
            'type' => $type,
            'title' => $title,
            'description' => trim((string)($row['description'] ?? $row['notes'] ?? $row['details'] ?? '')),
            'unit' => $unit,
            'price_value' => self::cleanDecimal((string)($row['price_value'] ?? $row['price'] ?? $row['cost_value'] ?? '')),
            'quantity' => trim((string)($row['quantity'] ?? $row['amount'] ?? '')),
            'storage_type' => \App\Services\OfferWarehouseCatalogService::normalizeStorageType((string)($row['storage_type'] ?? ''), $catalog['storage_types'] ?? null),
            'loading_unit' => trim((string)($row['loading_unit'] ?? '')),
            'storage_location' => trim((string)($row['storage_location'] ?? $row['location'] ?? '')),
            'sort_order' => (int)($row['sort_order'] ?? (($index + 1) * 10)),
            'is_active' => $isActive,
        ];
    }

    public static function modulesFromLegacy(array $data, ?array $catalog = null): array {
        $modules = [];
        $addLegacy = static function(string $type, string $description, string $price, string $unit, array $extra = []) use (&$modules, $catalog): void {
            $description = trim($description);
            $price = trim($price);
            $hasExtra = false;
            foreach ($extra as $v) { if (trim((string)$v) !== '') { $hasExtra = true; break; } }
            if ($description === '' && $price === '' && !$hasExtra) { return; }
            $modules[] = self::normalizeModule(array_merge([
                'type' => $type,
                'description' => $description,
                'price_value' => $price,
                'unit' => $unit,
            ], $extra), count($modules), $catalog);
        };

        $addLegacy('storage', '', (string)($data['warehouse_cost_value'] ?? ''), 'per_month', [
            'storage_type' => (string)($data['warehouse_area_type'] ?? ''),
            'loading_unit' => (string)($data['warehouse_area_unit'] ?? ''),
            'storage_location' => (string)($data['warehouse_location'] ?? ''),
            'quantity' => (string)($data['warehouse_area_value'] ?? ''),
        ]);
        $addLegacy('inbound', (string)($data['warehouse_inbound_details'] ?? ''), (string)($data['warehouse_inbound_cost_value'] ?? ''), ((string)($data['warehouse_inbound_cost_mode'] ?? '') === 'operation' ? 'per_operation' : 'per_loading_unit'));
        $addLegacy('outbound', trim((string)($data['warehouse_outbound_by'] ?? '').(((string)($data['warehouse_outbound_details'] ?? '') !== '') ? ' – '.(string)$data['warehouse_outbound_details'] : '')), (string)($data['warehouse_outbound_cost_value'] ?? ''), ((string)($data['warehouse_outbound_cost_mode'] ?? '') === 'operation' ? 'per_operation' : 'per_loading_unit'));

        $services = array_values(array_filter(array_map('trim', (array)($data['warehouse_services'] ?? []))));
        foreach ($services as $service) {
            $modules[] = self::normalizeModule([
                'type' => 'special_services',
                'title' => $service,
                'description' => '',
                'unit' => 'per_30min_started',
            ], count($modules), $catalog);
        }
        return $modules;
    }

    public static function dataFromPost(array $post, array $existing = []): array {
        $selection = OfferWarehouseLocations::fromPost($post, $existing);
        $warehouseLocation = trim((string)($post['warehouse_location'] ?? ($existing['warehouse_location'] ?? '')));
        $warehouseLocationMeta = \App\Services\OfferWarehouseCatalogService::locationByName($warehouseLocation);
        $warehouseOrderEmail = trim((string)($warehouseLocationMeta['order_email'] ?? ($existing['warehouse_order_email'] ?? '')));
        $warehouseOrderEmailName = trim((string)($warehouseLocationMeta['order_email_name'] ?? ($existing['warehouse_order_email_name'] ?? '')));
        if ($warehouseOrderEmailName === '' && $warehouseLocation !== '' && $warehouseOrderEmail !== '') {
            $warehouseOrderEmailName = 'Auftragsbuchung '.$warehouseLocation;
        }
        $modules = [];
        if (isset($post['warehouse_module_type']) && is_array($post['warehouse_module_type'])) {
            $types = (array)($post['warehouse_module_type'] ?? []);
            $titles = (array)($post['warehouse_module_title'] ?? []);
            $descriptions = (array)($post['warehouse_module_description'] ?? []);
            $units = (array)($post['warehouse_module_unit'] ?? []);
            $prices = (array)($post['warehouse_module_price_value'] ?? []);
            $quantities = (array)($post['warehouse_module_quantity'] ?? []);
            $storageTypes = (array)($post['warehouse_module_storage_type'] ?? []);
            $loadingUnits = (array)($post['warehouse_module_loading_unit'] ?? []);
            $storageLocations = (array)($post['warehouse_module_storage_location'] ?? []);
            $activeFlags = (array)($post['warehouse_module_active'] ?? []);
            foreach ($types as $i => $type) {
                $row = [
                    'type' => $type,
                    'title' => $titles[$i] ?? '',
                    'description' => $descriptions[$i] ?? '',
                    'unit' => $units[$i] ?? '',
                    'price_value' => $prices[$i] ?? '',
                    'quantity' => $quantities[$i] ?? '',
                    'storage_type' => $storageTypes[$i] ?? '',
                    'loading_unit' => $loadingUnits[$i] ?? '',
                    'storage_location' => $storageLocations[$i] ?? '',
                    'sort_order' => ($i + 1) * 10,
                    'is_active' => isset($activeFlags[$i]) ? true : true,
                ];
                $module = self::normalizeModule($row, (int)$i);
                $hasContent = trim((string)$module['title']) !== '' || trim((string)$module['description']) !== '' || trim((string)$module['price_value']) !== '' || trim((string)$module['quantity']) !== '' || trim((string)$module['storage_type']) !== '' || trim((string)$module['loading_unit']) !== '' || trim((string)$module['storage_location']) !== '';
                if ($hasContent) { $modules[] = $module; }
            }
        } else {
            $existingEffective = self::effectiveData($existing);
            $modules = (array)($existingEffective['warehouse_modules'] ?? []);
        }

        if (!$modules) { $modules = [self::emptyModule((string)(array_key_first(\App\Services\OfferWarehouseCatalogService::moduleDefinitions()) ?: 'storage'))]; }

        if(array_key_exists('warehouse_locations',$selection)){
            $first=$selection['warehouse_locations'][0]??[];
            $warehouseLocation=(string)($first['name']??'');
            $warehouseOrderEmail=(string)($first['order_email']??'');
            $warehouseOrderEmailName=(string)($first['order_email_name']??'');
        }
        return $selection + [
            'warehouse_location' => $warehouseLocation,
            'warehouse_order_email' => $warehouseOrderEmail,
            'warehouse_order_email_name' => $warehouseOrderEmailName,
            'warehouse_available_from' => trim((string)($post['warehouse_available_from'] ?? ($existing['warehouse_available_from'] ?? ''))),
            'warehouse_notes' => trim((string)($post['warehouse_notes'] ?? ($existing['warehouse_notes'] ?? ''))),
            'warehouse_modules' => array_values(array_map(static fn($m, $i) => self::normalizeModule((array)$m, (int)$i), $modules, array_keys($modules))),
        ];
    }

    public static function effectiveData(array $data, ?array $catalog = null): array {
        $sources = [$data];
        foreach (['warehouse', 'warehouse_data', 'lagerlogistik'] as $containerKey) {
            if (isset($data[$containerKey]) && is_array($data[$containerKey])) {
                $sources[] = $data[$containerKey];
                foreach (['warehouse', 'warehouse_data'] as $nestedKey) {
                    if (isset($data[$containerKey][$nestedKey]) && is_array($data[$containerKey][$nestedKey])) { $sources[] = $data[$containerKey][$nestedKey]; }
                }
            }
        }

        $out = [];
        foreach($sources as $source)foreach(['warehouse_locations'=>'internal','warehouse_external_locations'=>'external'] as $key=>$group){
            if(!array_key_exists($key,$out)&&array_key_exists($key,$source))$out[$key]=OfferWarehouseLocations::normalize($source[$key],$group);
        }
        foreach ($sources as $source) {
            if (isset($source['warehouse_location']) && trim((string)$source['warehouse_location']) !== '' && !isset($out['warehouse_location'])) { $out['warehouse_location'] = trim((string)$source['warehouse_location']); }
            if (isset($source['warehouse_order_email']) && trim((string)$source['warehouse_order_email']) !== '' && !isset($out['warehouse_order_email'])) { $out['warehouse_order_email'] = trim((string)$source['warehouse_order_email']); }
            if (isset($source['warehouse_order_email_name']) && trim((string)$source['warehouse_order_email_name']) !== '' && !isset($out['warehouse_order_email_name'])) { $out['warehouse_order_email_name'] = trim((string)$source['warehouse_order_email_name']); }
            if (isset($source['warehouse_available_from']) && trim((string)$source['warehouse_available_from']) !== '' && !isset($out['warehouse_available_from'])) { $out['warehouse_available_from'] = trim((string)$source['warehouse_available_from']); }
            if (isset($source['warehouse_notes']) && trim((string)$source['warehouse_notes']) !== '' && !isset($out['warehouse_notes'])) { $out['warehouse_notes'] = trim((string)$source['warehouse_notes']); }
            if (isset($source['warehouse_modules']) && is_array($source['warehouse_modules']) && $source['warehouse_modules']) {
                $out['warehouse_modules'] = array_values(array_map(static fn($m, $i) => self::normalizeModule((array)$m, (int)$i, $catalog), $source['warehouse_modules'], array_keys($source['warehouse_modules'])));
                break;
            }
        }

        if (!isset($out['warehouse_modules'])) {
            $legacy = [];
            $aliases = [
                'warehouse_location' => ['warehouse_location','location','warehouse_site','site'],
                'warehouse_area_type' => ['warehouse_area_type','area_type','storage_type'],
                'warehouse_area_value' => ['warehouse_area_value','area_value','quantity','storage_quantity'],
                'warehouse_area_unit' => ['warehouse_area_unit','area_unit','unit','storage_unit'],
                'warehouse_services' => ['warehouse_services','services','included_services'],
                'warehouse_inbound_details' => ['warehouse_inbound_details','inbound_details','inbound','storage_in_details'],
                'warehouse_outbound_by' => ['warehouse_outbound_by','outbound_by','retrieval_by'],
                'warehouse_outbound_details' => ['warehouse_outbound_details','outbound_details','outbound','retrieval_details'],
                'warehouse_cost_value' => ['warehouse_cost_value','cost_value','price','price_value'],
                'warehouse_cost_unit' => ['warehouse_cost_unit','cost_unit','price_unit'],
                'warehouse_inbound_cost_mode' => ['warehouse_inbound_cost_mode','inbound_cost_mode'],
                'warehouse_inbound_cost_value' => ['warehouse_inbound_cost_value','inbound_cost_value'],
                'warehouse_outbound_cost_mode' => ['warehouse_outbound_cost_mode','outbound_cost_mode'],
                'warehouse_outbound_cost_value' => ['warehouse_outbound_cost_value','outbound_cost_value'],
                'warehouse_available_from' => ['warehouse_available_from','available_from','availability_date'],
            ];
            foreach ($aliases as $target => $candidateKeys) {
                foreach ($sources as $source) {
                    foreach ($candidateKeys as $candidateKey) {
                        if (!array_key_exists($candidateKey, $source)) { continue; }
                        $value = $source[$candidateKey];
                        $isEmpty = $value === null || $value === '' || (is_array($value) && $value === []);
                        if (!$isEmpty) { $legacy[$target] = $value; break 2; }
                    }
                }
            }
            if (isset($legacy['warehouse_services']) && is_string($legacy['warehouse_services'])) {
                $legacy['warehouse_services'] = array_values(array_filter(array_map('trim', preg_split('/[\r\n;,]+/', $legacy['warehouse_services']) ?: [])));
            }
            $out['warehouse_modules'] = self::modulesFromLegacy($legacy, $catalog);
            if (!isset($out['warehouse_location']) && isset($legacy['warehouse_location'])) { $out['warehouse_location'] = (string)$legacy['warehouse_location']; }
            if (!isset($out['warehouse_available_from']) && isset($legacy['warehouse_available_from'])) { $out['warehouse_available_from'] = $legacy['warehouse_available_from']; }
        }
        if (!isset($out['warehouse_location'])) { $out['warehouse_location'] = ''; }
        if (!isset($out['warehouse_order_email'])) {
            $locationMeta = \App\Services\OfferWarehouseCatalogService::locationByName((string)$out['warehouse_location'], $catalog['locations'] ?? null);
            $out['warehouse_order_email'] = trim((string)($locationMeta['order_email'] ?? ''));
        }
        if (!isset($out['warehouse_order_email_name'])) {
            $locationMeta = \App\Services\OfferWarehouseCatalogService::locationByName((string)$out['warehouse_location'], $catalog['locations'] ?? null);
            $out['warehouse_order_email_name'] = trim((string)($locationMeta['order_email_name'] ?? ''));
            if ($out['warehouse_order_email_name'] === '' && $out['warehouse_location'] !== '' && $out['warehouse_order_email'] !== '') {
                $out['warehouse_order_email_name'] = 'Auftragsbuchung '.$out['warehouse_location'];
            }
        }
        if (!$out['warehouse_modules']) {
            $defs = $catalog['definitions'] ?? \App\Services\OfferWarehouseCatalogService::moduleDefinitions();
            $out['warehouse_modules'] = [self::emptyModule((string)(array_key_first($defs) ?: 'storage'))];
        }
        $out['warehouse_available_from'] = (string)($out['warehouse_available_from'] ?? '');
        $out['warehouse_notes'] = (string)($out['warehouse_notes'] ?? '');
        return $out;
    }
}
