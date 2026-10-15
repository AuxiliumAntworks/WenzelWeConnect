<?php
declare(strict_types=1);

namespace App\Views;

final class OfferWarehouseRenderer
{
    public static function moduleFormCard(array $module, int $index): string {
        $defs = \App\Services\OfferWarehouseCatalogService::moduleDefinitions();
        $module = \App\Services\OfferWarehouseService::normalizeModule($module, $index);
        $moduleTitle = (string)$module['title'];
        $moduleDefaultTitle = \App\Services\OfferWarehouseCatalogService::moduleTypeLabel((string)$module['type']);
        $moduleTitleAuto = (\App\Services\OfferWarehouseCatalogService::moduleTitleMatchesDefault($moduleTitle, (string)$module['type']) || \App\Services\OfferWarehouseCatalogService::moduleTitleIsDefaultForOtherType($moduleTitle, (string)$module['type'])) ? '1' : '0';
        return (new ViewRenderer())->render('offers/warehouse/module-card', compact('defs', 'module', 'index', 'moduleTitle', 'moduleDefaultTitle', 'moduleTitleAuto'));
    }

    public static function formHtml(array $data): string {
        $data = \App\Services\OfferWarehouseService::effectiveData($data);
        $modules = (array)($data['warehouse_modules'] ?? []);
        $defs = \App\Services\OfferWarehouseCatalogService::moduleDefinitions();
        $fallbackType = (string)(array_key_first($defs) ?: 'storage');
        if (!$modules) { $modules = [\App\Services\OfferWarehouseService::emptyModule($fallbackType)]; }
        $locationGroups = \App\Services\OfferWarehouseLocations::catalog();
        $selectedGroups = ['internal'=>\App\Services\OfferWarehouseLocations::selected($data), 'external'=>\App\Services\OfferWarehouseLocations::selected($data,'external')];
        // Keep the old view contract until the matching view has been uploaded.
        $locationRows=$locationGroups['internal'];
        $selectedLocation=trim((string)($data['warehouse_location']??''));
        $selectedLocationMeta=\App\Services\OfferWarehouseCatalogService::locationByName($selectedLocation,$locationRows);
        $selectedOrderEmail=trim((string)($selectedLocationMeta['order_email']??($data['warehouse_order_email']??'')));
        $selectedOrderName=trim((string)($selectedLocationMeta['order_email_name']??($data['warehouse_order_email_name']??'')));
        $storageOptions = \App\Services\OfferWarehouseCatalogService::storageTypeOptions();
        return (new ViewRenderer())->render('offers/warehouse/form', compact('data', 'modules', 'defs', 'locationGroups', 'selectedGroups', 'storageOptions', 'locationRows', 'selectedLocation', 'selectedOrderEmail', 'selectedOrderName'));
    }

    public static function priceHtml(array $module, ?array $catalog = null): string {
        $price = trim((string)($module['price_value'] ?? ''));
        $unit = trim((string)($module['unit'] ?? ''));
        $type = trim((string)($module['type'] ?? ''));
        if ($price === '') { return ''; }
        return 'EUR '.e($price).' <span style="color:#667085;">'.e(\App\Services\OfferWarehouseCatalogService::moduleUnitLabel($type, $unit, $catalog['definitions'] ?? null)).'</span>';
    }

    public static function pdfHtml(array $data, ?array $catalog = null): string {
        $data = \App\Services\OfferWarehouseService::effectiveData($data, $catalog);
        $modules = array_values(array_filter(array_map(static fn($m, $i) => \App\Services\OfferWarehouseService::normalizeModule((array)$m, (int)$i, $catalog), (array)($data['warehouse_modules'] ?? []), array_keys((array)($data['warehouse_modules'] ?? []))), static fn($m) => (bool)($m['is_active'] ?? true)));
        $definitions = $catalog['definitions'] ?? \App\Services\OfferWarehouseCatalogService::moduleDefinitions();
        $storageTypes = $catalog['storage_types'] ?? \App\Services\OfferWarehouseCatalogService::storageTypeOptions();
        $location = trim((string)($data['warehouse_location'] ?? ''));
        $locationMetadata = [];
        $locationGroups = \App\Services\OfferWarehouseLocations::catalog($catalog);
        $legacyLocation=\App\Services\OfferWarehouseCatalogService::locationByName($location,$locationGroups['internal']);
        $deliveryHours=\App\Services\OfferWarehouseDeliveryHours::format($legacyLocation['delivery_hours']??null);
        foreach(['internal','external'] as $group){
            foreach(\App\Services\OfferWarehouseLocations::selected($data,$group) as $selected){
                $meta=\App\Services\OfferWarehouseCatalogService::locationByName($selected['name'],$locationGroups[$group]);
                $locationMetadata[]=[$group==='external'?'Externer Lagerort:':'Lagerstandort:',$selected['name']];
                if($group==='external')$locationMetadata[]=['Adresse:',(string)($selected['address']??'')];
                else {
                    $locationMetadata[]=['Adresse:',\App\Services\OfferWarehouseAddress::format($meta ?? [])];
                    if($selected['show_order_email'])$locationMetadata[]=['Auftragsmail:',(string)($selected['order_email']??'')];
                }
                $locationMetadata[]=['Anlieferzeiten:',\App\Services\OfferWarehouseDeliveryHours::format($meta['delivery_hours']??null)];
            }
        }
        // Preserve a legacy saved address even if its old location name is missing.
        if(!$locationMetadata && !array_key_exists('warehouse_locations',$data) && trim((string)($data['warehouse_order_email']??''))!=='')$locationMetadata[]=['Auftragsmail:',trim((string)$data['warehouse_order_email'])];
        $orderEmail = trim((string)($data['warehouse_order_email'] ?? ''));
        $date = trim((string)($data['warehouse_available_from'] ?? ''));
        if ($date !== '' && strtotime($date)) { $date = date('d.m.Y', strtotime($date)); }
        $notes = trim((string)($data['warehouse_notes'] ?? ''));
        $hasContent = $locationMetadata !== [] || $location !== '' || $orderEmail !== '' || $date !== '' || $notes !== '' || !empty($modules);
        if (!$hasContent) { return ''; }

        return (new ViewRenderer())->render('offers/warehouse/pdf', compact('modules', 'location', 'orderEmail', 'locationMetadata', 'deliveryHours', 'date', 'notes', 'definitions', 'storageTypes'));
    }
}
