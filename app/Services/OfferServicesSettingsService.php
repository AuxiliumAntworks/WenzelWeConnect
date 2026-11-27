<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;

final class OfferServicesSettingsService
{
    public function handle(string $path): void
    {
    require_login(); Auth::requirePermission('offers.services'); \App\Http\OfferModuleAccess::requireReady(); $pdo=Database::pdo();
    \App\Services\OfferBlockSectorSchemaService::ensure($pdo);
    \App\Services\OfferServiceCatalogService::categoriesSchemaEnsure();
    \App\Services\OfferServiceCatalogService::schemaEnsure();
    $pieceGoodsScopeReady = OfferServicePieceGoodsScope::ready($pdo);
    $servicesReturnPath = ($path === '/system/settings/services') ? '/system/settings/services' : '/system/offers/services';
    $filterFreightType = trim((string)($_GET['freight_type'] ?? ''));
    $filterServiceType = trim((string)($_GET['type_category'] ?? ''));
    $filterSector = trim((string)($_GET['sector'] ?? ''));
    $serviceSearch = new OfferServiceSearch($_GET['q'] ?? '');
    $filterSearch = $serviceSearch->query;
    $filterParams = array_filter([
        'freight_type' => $filterFreightType,
        'type_category' => $filterServiceType,
        'sector' => $filterSector,
        'q' => $filterSearch,
    ], static fn(string $value): bool => $value !== '');
    $filteredRedirect = static function(array $extra = []) use ($servicesReturnPath, $filterParams): string {
        $query = http_build_query(array_merge($filterParams, $extra));
        return $servicesReturnPath.($query !== '' ? '?'.$query : '');
    };
    if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_service_options')) {
        page_start('Leistungen', 'Gemeinsame Datenbasis für Laufzeiten und Zusatzleistungen.');
        echo '<div class="uk-alert-warning" uk-alert>Die Migration <code>041_central_service_options.sql</code> wurde noch nicht ausgeführt.</div>';
        page_end(); return;
    }

    $parameterTexts = OfferServiceParameterTexts::current($pdo);
    $customParametersReady = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_service_options', 'custom_price_mode');
    $relationCalculationReady = \App\Core\DatabaseSchema::hasColumn($pdo, 'offer_service_options', IntermodalServiceSurcharge::KEY);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = (string)($_POST['action'] ?? 'save');
        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE offer_service_options SET is_active=0, updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
            }
            redirect($filteredRedirect(['saved'=>1]));
        }
        $id = (int)($_POST['id'] ?? 0);
        $countries = $_POST['countries'] ?? [];
        if (!is_array($countries)) { $countries = [$countries]; }
        $cleanCountries = [];
        foreach ($countries as $code) {
            $code = strtoupper(substr(trim((string)$code), 0, 2));
            if ($code !== '') { $cleanCountries[$code] = $code; }
        }
        $sectorsPosted = $_POST['sector_codes'] ?? [];
        if (!is_array($sectorsPosted)) { $sectorsPosted = [$sectorsPosted]; }
        $validServiceSectors = [];
        foreach (\App\Services\OfferBlockSectorService::options($pdo) as $sector) { $validServiceSectors[(string)$sector['code']] = true; }
        $cleanSectors = [];
        foreach ($sectorsPosted as $code) {
            $code = trim((string)$code);
            if ($code !== '' && isset($validServiceSectors[$code])) { $cleanSectors[$code] = $code; }
        }
        $priceRaw = trim((string)($_POST['price_value'] ?? ''));
        $price = \App\Services\PriceAdjustmentService::parse($priceRaw);
        $minimumRaw = trim((string)($_POST['minimum_value'] ?? ''));
        $minimum = \App\Services\PriceAdjustmentService::parse($minimumRaw);
        $categoriesPosted = $_POST['category_codes'] ?? ($_POST['category_code'] ?? []);
        if (!is_array($categoriesPosted)) { $categoriesPosted = [$categoriesPosted]; }
        $cleanCategories = [];
        foreach ($categoriesPosted as $code) {
            $code = trim((string)$code);
            if ($code !== '' && \App\Services\OfferServiceCatalogService::categoryAllowed($code)) { $cleanCategories[$code] = $code; }
        }
        $cleanCategories = array_values($cleanCategories);
        $serviceType = \App\Services\OfferServiceCatalogService::typeNormalize($_POST['service_type'] ?? '');
        if (!array_key_exists($serviceType, \App\Services\OfferServiceCatalogService::typeOptions())) {
            redirect($filteredRedirect(['error'=>'service_type']));
        }
        $requestedMode = (string)($_POST['price_mode'] ?? 'absolute');
        $customKind = OfferServiceCustomParameter::kind($requestedMode);
        if (str_starts_with($requestedMode, 'custom_') && $customKind === null) throw new \DomainException('Ungültiger eigener Leistungsparameter.');
        if ($customKind !== null && (!$customParametersReady || !isset($parameterTexts[$requestedMode]))) {
            throw new \DomainException('Der eigene Leistungsparameter ist nicht verfügbar. Bitte neu laden.');
        }
        $params = [
            ':title'=>trim((string)($_POST['title'] ?? '')),
            ':description'=>\App\Services\OfferServiceOptionsService::descriptionNormalize($_POST['description'] ?? ''),
            ':transit_time'=>trim((string)($_POST['transit_time'] ?? '')),
            ':service_type'=>$serviceType,
            ':category_code'=>($cleanCategories[0] ?? '') !== '' ? $cleanCategories[0] : null,
            ':category_codes_json'=>json_encode($cleanCategories, JSON_UNESCAPED_UNICODE),
            ':price_mode'=>\App\Services\OfferServiceOptionsService::priceModeAllowed((string)($_POST['price_mode'] ?? 'absolute'), $parameterTexts) ? (string)$_POST['price_mode'] : 'absolute',
            ':price_value'=>((string)($_POST['price_mode'] ?? 'absolute') === 'on_request') ? null : $price,
            ':minimum_value'=>in_array((string)($_POST['price_mode'] ?? 'absolute'), ['percent_freight', 'percent_freight_surcharge', 'percent_collection', 'percent_goods_value'], true) || $customKind === 'percent' ? $minimum : null,
            ':linked_service_option_id'=>max(0, (int)($_POST['linked_service_option_id'] ?? 0)) ?: null,
            ':price_note'=>trim((string)($_POST['price_note'] ?? '')),
            ':scale_json'=>json_encode(\App\Services\OfferServiceOptionsService::scaleRowsFromText((string)($_POST['scale_rows_text'] ?? '')), JSON_UNESCAPED_UNICODE),
            ':countries_json'=>json_encode(array_values($cleanCountries), JSON_UNESCAPED_UNICODE),
            ':sector_codes_json'=>json_encode(array_values($cleanSectors), JSON_UNESCAPED_UNICODE),
            ':is_active'=>isset($_POST['is_active']) ? 1 : 0,
            ':sort_order'=>(int)($_POST['sort_order'] ?? 100),
        ];
        if ($params[':title'] === '') { redirect($filteredRedirect(['error'=>'title'])); }
        $scopePosted = array_key_exists('piece_goods_scope', $_POST);
        if ($scopePosted && (!$pieceGoodsScopeReady || !is_string($_POST['piece_goods_scope']) || !isset(OfferServicePieceGoodsScope::options()[$_POST['piece_goods_scope']]))) {
            redirect($filteredRedirect(['error'=>'piece_goods_scope']));
        }
        if ($scopePosted && $_POST['piece_goods_scope'] !== 'standard' && (!OfferServiceOptionsService::isAdditionalType(['service_type'=>$serviceType]) || !in_array('piece_goods', $cleanCategories, true))) {
            redirect($filteredRedirect(['error'=>'piece_goods_scope']));
        }
        // Old open forms omit the field and must never reset an existing assignment.
        $scopeUpdate = $scopeColumns = $scopeValues = '';
        if ($pieceGoodsScopeReady && ($scopePosted || $id <= 0)) {
            $params[':piece_goods_scope'] = $scopePosted ? $_POST['piece_goods_scope'] : 'standard';
            $scopeUpdate = ', piece_goods_scope=:piece_goods_scope';
            $scopeColumns = ',piece_goods_scope';
            $scopeValues = ',:piece_goods_scope';
        }
        // Vorgabe „Berechnung“ für Intermodal-Zuschläge; alte offene Formulare ohne Feld setzen nichts zurück.
        $relationCalculationPosted = array_key_exists(IntermodalServiceSurcharge::KEY, $_POST);
        if ($relationCalculationReady && ($relationCalculationPosted || $id <= 0)) {
            $params[':relation_calculation'] = IntermodalServiceSurcharge::normalize($_POST[IntermodalServiceSurcharge::KEY] ?? '') ?: null;
            $scopeUpdate .= ',relation_calculation=:relation_calculation';
            $scopeColumns .= ',relation_calculation';
            $scopeValues .= ',:relation_calculation';
        }
        if ($customParametersReady) {
            $params[':custom_price_mode'] = $customKind !== null ? $requestedMode : null;
            if ($customKind !== null) $params[':price_mode'] = $customKind === 'eur' ? 'absolute' : 'percent_freight';
            $scopeUpdate .= ',custom_price_mode=:custom_price_mode';
            $scopeColumns .= ',custom_price_mode';
            $scopeValues .= ',:custom_price_mode';
        }
        $pdo->beginTransaction();
        try {
        Auth::requirePermission('offers.services');
        if ($customKind !== null) {
            (new OfferServiceParameterSettings($pdo))->authorize((int)\current_user_id(), Auth::viewAsRoleId(), true);
        }
        if ($customParametersReady) OfferServiceCustomParameter::assertCurrentForm($pdo, $id, isset($_POST['custom_parameters_present']));

        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE offer_service_options SET title=:title, description=:description, transit_time=:transit_time, service_type=:service_type, category_code=:category_code, category_codes_json=:category_codes_json, price_mode=:price_mode, price_value=:price_value, minimum_value=:minimum_value, linked_service_option_id=:linked_service_option_id, price_note=:price_note, scale_json=:scale_json, countries_json=:countries_json, sector_codes_json=:sector_codes_json, is_active=:is_active, sort_order=:sort_order, updated_at=NOW()'.$scopeUpdate.' WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO offer_service_options (title, description, transit_time, service_type, category_code, category_codes_json, price_mode, price_value, minimum_value, linked_service_option_id, price_note, scale_json, countries_json, sector_codes_json, is_active, sort_order, created_at, updated_at'.$scopeColumns.') VALUES (:title,:description,:transit_time,:service_type,:category_code,:category_codes_json,:price_mode,:price_value,:minimum_value,:linked_service_option_id,:price_note,:scale_json,:countries_json,:sector_codes_json,:is_active,:sort_order,NOW(),NOW()'.$scopeValues.')')->execute($params);
        }
        $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        redirect($filteredRedirect(['saved'=>1]));
    }

    $editId = (int)($_GET['edit'] ?? 0);
    $edit = ['id'=>0,'title'=>'','description'=>'','transit_time'=>'','service_type'=>'additional_service','category_code'=>'','category_codes_json'=>'[]','price_mode'=>'absolute','price_value'=>'','minimum_value'=>'','linked_service_option_id'=>0,'price_note'=>'','scale_json'=>'[]','countries_json'=>'[]','sector_codes_json'=>'[]','is_active'=>1,'sort_order'=>100];
    if ($editId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM offer_service_options WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$editId]);
        $row = $stmt->fetch();
        if ($row) { $edit = OfferServiceCustomParameter::catalogRow($row, $parameterTexts); }
    }
    $allRows = $pdo->query('SELECT * FROM offer_service_options ORDER BY is_active DESC, sort_order, title, id')->fetchAll();
    $allRows = array_map(static fn(array $row): array => OfferServiceCustomParameter::catalogRow($row, $parameterTexts), $allRows);
    $countries = \App\Services\OfferCountryChoiceService::options(\App\Core\Database::pdo());
    $selectedCountries = array_flip(\App\Services\OfferServiceCatalogService::countriesFromDb($edit['countries_json'] ?? ''));
    $serviceSectors = \App\Services\OfferBlockSectorService::options($pdo);
    $selectedServiceSectors = array_flip(\App\Services\OfferServiceCatalogService::sectorCodesFromDb($pdo, $edit['sector_codes_json'] ?? ''));
    $serviceCategories = \App\Services\OfferServiceCatalogService::categoryOptions(false);
    $validFreightFilters = [];
    foreach ($serviceCategories as $category) {
        $code = trim((string)($category['code'] ?? ''));
        if ($code !== '') { $validFreightFilters[$code] = true; }
    }
    if ($filterFreightType !== '' && $filterFreightType !== '__none' && $filterFreightType !== '__parcel' && !isset($validFreightFilters[$filterFreightType])) {
        $filterFreightType = '';
    }
    if ($filterServiceType !== '' && !array_key_exists($filterServiceType, \App\Services\OfferServiceCatalogService::typeOptions())) {
        $filterServiceType = '';
    }
    $validSectorFilters = [];
    foreach ($serviceSectors as $sector) {
        $code = trim((string)($sector['code'] ?? ''));
        if ($code !== '') { $validSectorFilters[$code] = true; }
    }
    if ($filterSector !== '' && $filterSector !== '__all' && !isset($validSectorFilters[$filterSector])) {
        $filterSector = '';
    }
    $rows = array_values(array_filter($allRows, static function(array $row) use ($pdo, $filterFreightType, $filterServiceType, $filterSector, $serviceSearch): bool {
        if ($filterServiceType !== '' && \App\Services\OfferServiceCatalogService::typeFromRow($row) !== $filterServiceType) { return false; }
        $categoryCodes = \App\Services\OfferServiceCatalogService::categoryCodesFromDb($row['category_codes_json'] ?? '', $row['category_code'] ?? null);
        if ($filterFreightType === '__none' && $categoryCodes) { return false; }
        if ($filterFreightType === '__parcel') {
            // Exact catalog assignment: shared piece-goods/parcel services are excluded.
            if (!in_array('piece_goods', $categoryCodes, true)
                || !OfferServiceOptionsService::isAdditionalType($row)
                || ($row['piece_goods_scope'] ?? '') !== 'parcel') { return false; }
        } elseif ($filterFreightType !== '' && $filterFreightType !== '__none' && !in_array($filterFreightType, $categoryCodes, true)) { return false; }
        $sectorCodes = \App\Services\OfferServiceCatalogService::sectorCodesFromDb($pdo, $row['sector_codes_json'] ?? '');
        if ($filterSector === '__all' && $sectorCodes) { return false; }
        if ($filterSector !== '' && $filterSector !== '__all' && $sectorCodes && !in_array($filterSector, $sectorCodes, true)) { return false; }
        return $serviceSearch->matches($row);
    }));
    $selectedServiceCategories = array_flip(\App\Services\OfferServiceCatalogService::categoryCodesFromDb($edit['category_codes_json'] ?? '', $edit['category_code'] ?? null));
    $categoryCheckboxes = '';
    foreach ($serviceCategories as $category) {
        $code = (string)($category['code'] ?? '');
        if ($code === '') { continue; }
        $categoryCheckboxes .= '<label><input class="uk-checkbox" type="checkbox" name="category_codes[]" value="'.e($code).'"'.(isset($selectedServiceCategories[$code]) ? ' checked' : '').'> '.e((string)($category['name'] ?? $code)).'</label>';
    }
    $serviceStats = ['total'=>count($rows), 'active'=>0, 'transit_time'=>0, 'additional_service'=>0, 'surcharge'=>0, 'piece_goods'=>0, 'ltl'=>0, 'ftl'=>0, 'uncategorized'=>0];
    foreach ($rows as $statRow) {
        if ((int)($statRow['is_active'] ?? 0)) { $serviceStats['active']++; }
        $serviceStats[\App\Services\OfferServiceCatalogService::typeFromRow($statRow)]++;
        $statCategories = \App\Services\OfferServiceCatalogService::categoryCodesFromDb($statRow['category_codes_json'] ?? '', $statRow['category_code'] ?? null);
        if (!$statCategories) { $serviceStats['uncategorized']++; }
        foreach ($statCategories as $statCategory) {
            if (isset($serviceStats[$statCategory])) { $serviceStats[$statCategory]++; }
        }
    }

        $serviceSectorNames = [];
        foreach ($rows as $sectorRow) {
            $codes = OfferServiceCatalogService::sectorCodesFromDb($pdo, $sectorRow['sector_codes_json'] ?? '');
            $serviceSectorNames[(int)$sectorRow['id']] = array_map(static fn(string $code): string => OfferBlockSectorService::name($pdo, $code), $codes);
        }

        echo (new \App\Views\ViewRenderer())->render('settings/services', get_defined_vars());
        return;
    }
}
