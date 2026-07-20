<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;

final class OfferServicesSettingsService
{
    public function handle(string $path): void
    {
    require_login(); Auth::requirePermission('offers.services'); require_offers_ready(); $pdo=Database::pdo();
    offer_block_sectors_schema_ensure();
    offer_service_categories_schema_ensure();
    offer_services_schema_ensure();
    $servicesReturnPath = ($path === '/admin/settings/services') ? '/admin/settings/services' : '/admin/offers/services';
    if (!db_table_exists($pdo, 'offer_service_options')) {
        page_start('Leistungen', 'Gemeinsame Datenbasis für Laufzeiten und Zusatzleistungen.');
        echo '<div class="uk-alert-warning" uk-alert>Die Migration <code>041_central_service_options.sql</code> wurde noch nicht ausgeführt.</div>';
        page_end(); return;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $action = (string)($_POST['action'] ?? 'save');
        if ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE offer_service_options SET is_active=0, updated_at=NOW() WHERE id=:id')->execute([':id'=>$id]);
            }
            redirect($servicesReturnPath.'?saved=1');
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
        foreach (offer_block_sector_options() as $sector) { $validServiceSectors[(string)$sector['code']] = true; }
        $cleanSectors = [];
        foreach ($sectorsPosted as $code) {
            $code = trim((string)$code);
            if ($code !== '' && isset($validServiceSectors[$code])) { $cleanSectors[$code] = $code; }
        }
        $priceRaw = trim((string)($_POST['price_value'] ?? ''));
        $price = wenzel_price_parse($priceRaw);
        $minimumRaw = trim((string)($_POST['minimum_value'] ?? ''));
        $minimum = wenzel_price_parse($minimumRaw);
        $categoriesPosted = $_POST['category_codes'] ?? ($_POST['category_code'] ?? []);
        if (!is_array($categoriesPosted)) { $categoriesPosted = [$categoriesPosted]; }
        $cleanCategories = [];
        foreach ($categoriesPosted as $code) {
            $code = trim((string)$code);
            if ($code !== '' && offer_service_category_allowed($code)) { $cleanCategories[$code] = $code; }
        }
        $cleanCategories = array_values($cleanCategories);
        $params = [
            ':title'=>trim((string)($_POST['title'] ?? '')),
            ':description'=>trim((string)($_POST['description'] ?? '')),
            ':transit_time'=>trim((string)($_POST['transit_time'] ?? '')),
            ':category_code'=>($cleanCategories[0] ?? '') !== '' ? $cleanCategories[0] : null,
            ':category_codes_json'=>json_encode($cleanCategories, JSON_UNESCAPED_UNICODE),
            ':price_mode'=>offer_service_price_mode_allowed((string)($_POST['price_mode'] ?? 'absolute')) ? (string)$_POST['price_mode'] : 'absolute',
            ':price_value'=>((string)($_POST['price_mode'] ?? 'absolute') === 'on_request') ? null : $price,
            ':minimum_value'=>((string)($_POST['price_mode'] ?? 'absolute') === 'percent_freight') ? $minimum : null,
            ':linked_service_option_id'=>max(0, (int)($_POST['linked_service_option_id'] ?? 0)) ?: null,
            ':price_note'=>trim((string)($_POST['price_note'] ?? '')),
            ':scale_json'=>json_encode(offer_service_scale_rows_from_text((string)($_POST['scale_rows_text'] ?? '')), JSON_UNESCAPED_UNICODE),
            ':countries_json'=>json_encode(array_values($cleanCountries), JSON_UNESCAPED_UNICODE),
            ':sector_codes_json'=>json_encode(array_values($cleanSectors), JSON_UNESCAPED_UNICODE),
            ':is_active'=>isset($_POST['is_active']) ? 1 : 0,
            ':sort_order'=>(int)($_POST['sort_order'] ?? 100),
        ];
        if ($params[':title'] === '') { redirect($servicesReturnPath.'?error=title'); }
        if ($id > 0) {
            $params[':id'] = $id;
            $pdo->prepare('UPDATE offer_service_options SET title=:title, description=:description, transit_time=:transit_time, category_code=:category_code, category_codes_json=:category_codes_json, price_mode=:price_mode, price_value=:price_value, minimum_value=:minimum_value, linked_service_option_id=:linked_service_option_id, price_note=:price_note, scale_json=:scale_json, countries_json=:countries_json, sector_codes_json=:sector_codes_json, is_active=:is_active, sort_order=:sort_order, updated_at=NOW() WHERE id=:id')->execute($params);
        } else {
            $pdo->prepare('INSERT INTO offer_service_options (title, description, transit_time, category_code, category_codes_json, price_mode, price_value, minimum_value, linked_service_option_id, price_note, scale_json, countries_json, sector_codes_json, is_active, sort_order, created_at, updated_at) VALUES (:title,:description,:transit_time,:category_code,:category_codes_json,:price_mode,:price_value,:minimum_value,:linked_service_option_id,:price_note,:scale_json,:countries_json,:sector_codes_json,:is_active,:sort_order,NOW(),NOW())')->execute($params);
        }
        redirect($servicesReturnPath.'?saved=1');
    }

    $editId = (int)($_GET['edit'] ?? 0);
    $edit = ['id'=>0,'title'=>'','description'=>'','transit_time'=>'','category_code'=>'','category_codes_json'=>'[]','price_mode'=>'absolute','price_value'=>'','minimum_value'=>'','linked_service_option_id'=>0,'price_note'=>'','scale_json'=>'[]','countries_json'=>'[]','sector_codes_json'=>'[]','is_active'=>1,'sort_order'=>100];
    if ($editId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM offer_service_options WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$editId]);
        $row = $stmt->fetch();
        if ($row) { $edit = $row; }
    }
    $rows = $pdo->query('SELECT * FROM offer_service_options ORDER BY is_active DESC, sort_order, title, id')->fetchAll();
    $countries = offer_country_options_for_checkboxes();
    $selectedCountries = array_flip(offer_service_countries_from_db($edit['countries_json'] ?? ''));
    $serviceSectors = offer_block_sector_options();
    $selectedServiceSectors = array_flip(offer_service_sector_codes_from_db($edit['sector_codes_json'] ?? ''));
    $serviceCategories = offer_service_category_options(false);
    $selectedServiceCategories = array_flip(offer_service_category_codes_from_db($edit['category_codes_json'] ?? '', $edit['category_code'] ?? null));
    $categoryCheckboxes = '';
    foreach ($serviceCategories as $category) {
        $code = (string)($category['code'] ?? '');
        if ($code === '') { continue; }
        $categoryCheckboxes .= '<label><input class="uk-checkbox" type="checkbox" name="category_codes[]" value="'.e($code).'"'.(isset($selectedServiceCategories[$code]) ? ' checked' : '').'> '.e((string)($category['name'] ?? $code)).'</label>';
    }
    $serviceStats = ['total'=>count($rows), 'active'=>0, 'piece_goods'=>0, 'ltl'=>0, 'ftl'=>0, 'uncategorized'=>0];
    foreach ($rows as $statRow) {
        if ((int)($statRow['is_active'] ?? 0)) { $serviceStats['active']++; }
        $statCategories = offer_service_category_codes_from_db($statRow['category_codes_json'] ?? '', $statRow['category_code'] ?? null);
        if (!$statCategories) { $serviceStats['uncategorized']++; }
        foreach ($statCategories as $statCategory) {
            if (isset($serviceStats[$statCategory])) { $serviceStats[$statCategory]++; }
        }
    }

        echo (new \App\Views\ViewRenderer())->render('settings/services', get_defined_vars());
        return;
    }
}
