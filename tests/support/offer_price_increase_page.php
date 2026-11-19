<?php
declare(strict_types=1);
// Testseite (nur lokal, synthetische Daten): Seite „Preise erhöhen“ mit Vorschau und Verlauf.
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && is_file($root.'/public'.$path)) { return false; }
require_once $root.'/app/bootstrap.php';
function page_back_action(string $url, string $label, array $attributes = []): void { $GLOBALS['back'] = '<a class="uk-button uk-button-default" href="'.e($url).'" data-back>'.e($label).'</a>'; }
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
    echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>'.($GLOBALS['back'] ?? '');
}
function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }
if (!function_exists('csrf_field')) { function csrf_field(): string { return '<input type="hidden" name="_csrf" value="x">'; } }
use App\Services\OfferPriceIncreasePlan as Plan;
$swapContent = App\Services\OfferSwapFeeService::compose([['loading_unit' => 'Europalette', 'price' => '2.06', 'note' => ''], ['loading_unit' => 'Aufsatzrahmen mit sehr langer Bezeichnung zur Umbruchprüfung', 'price' => '4.12', 'note' => 'nur Stückgut Österreich']], '');
$swapData = ['swap_fees' => ['rows' => [['loading_unit_code' => '', 'loading_unit' => 'Europalette', 'price' => '2.06', 'note' => ''], ['loading_unit_code' => '', 'loading_unit' => 'Aufsatzrahmen mit sehr langer Bezeichnung zur Umbruchprüfung', 'price' => '4.12', 'note' => 'nur Stückgut Österreich']], 'text' => '', 'content_sha256' => hash('sha256', $swapContent)]];
$services = ['service_options_source' => 'offer_snapshot', 'service_options' => [['title' => 'Telefonisches Aviso', 'price_mode' => 'per_aviso', 'price_value' => '9.88'], ['title' => 'Nachnahme', 'price_mode' => 'percent_collection', 'price_value' => '3.00', 'minimum_value' => '15.00'], ['title' => 'Zustellung mit Hebebühne', 'price_mode' => 'absolute', 'price_value' => '35.00']]];
$freight = [];
foreach (['bis 34 EUP' => 1, 'bis 20 EUP' => 2] as $rowLabel => $rowId) foreach (['Wien', 'Niederösterreich', 'Tirol', 'Vorarlberg'] as $i => $zone) $freight[] = ['id' => 100 + $rowId * 10 + $i, 'block_instance_id' => 7, 'tariff_set_id' => 9, 'zone_id' => 50 + $i, 'price_row_id' => $rowId, 'quantity' => '1.000', 'net_price' => (string)(($rowId === 1 ? 700 : 480) + $i * 111.37), 'net_total' => '0', 'from_text' => $rowLabel, 'to_text' => $zone];
$state = ['offer_id' => 864, 'titles' => [5 => '4.6 Tauschgebühren', 6 => '4.5 Zusatzleistungen', 7 => '2.1 Frachtkosten Österreich'], 'freight' => $freight, 'blocks' => [
    5 => ['id' => 5, 'offer_id' => 864, 'block_code' => 'surcharge.swap_fees', 'content' => $swapContent, 'data_json' => json_encode($swapData)],
    6 => ['id' => 6, 'offer_id' => 864, 'block_code' => 'surcharge.catalog', 'content' => '', 'data_json' => json_encode($services)],
    8 => ['id' => 8, 'offer_id' => 864, 'block_code' => 'surcharge.svs', 'content' => '', 'config_json' => '{"editor":"scale"}', 'data_json' => json_encode(['scale_headers' => ['Warenwert', 'Tarif'], 'scale_rows' => [['€ 0,-- bis € 2.500,--', '€ 2,30 pro Sendung'], ['Bei einen Warenwert bis € 1.000,-- pro Sendung € 4,16', '']], 'scale_rows_touched' => true], JSON_UNESCAPED_UNICODE)],
    9 => ['id' => 9, 'offer_id' => 864, 'block_code' => 'surcharge.additional_costs', 'content' => '', 'config_json' => '{"editor":"scale"}', 'data_json' => json_encode(['scale_headers' => ['Art', 'Ladezeit', 'Tarif'], 'scale_rows' => [['Teilladungen', '1 Stunde frei', 'jede weitere Stunde € 65,-']], 'scale_rows_touched' => true], JSON_UNESCAPED_UNICODE)]]];
$state['titles'] += [8 => '4.9 SVS-Versicherung', 9 => '4.3 Mehrkosten', 10 => '3.1 Frachtkosten Tagespreis'];
$state['blocks'][10] = ['id' => 10, 'offer_id' => 864, 'block_code' => 'freight.spot', 'content' => '', 'data_json' => json_encode(['spot_rows' => [
    ['spot_type' => 'ftl', 'relation_uid' => 'ftl-0', 'sender_country' => 'AT', 'sender_zip' => '4020', 'recipient_country' => 'IT', 'recipient_zip' => '20121', 'quantity' => '1', 'loading_unit_label' => 'Komplettladung', 'price' => '1450', 'relation_price_mode' => 'positions', 'relation_toll' => '86.40']]])];
$state['offer'] = ['valid_from' => '2026-01-01', 'valid_until' => '2026-12-31'];
// Nutzerauftrag 18.11.2026: Lagerlogistik
$whModules = [['type' => 'storage', 'title' => 'Lagerkosten', 'unit' => 'per_month_per_sqm', 'price_value' => '1,75', 'storage_type' => 'Freigelände', 'is_active' => true], ['type' => 'inbound', 'title' => 'Einlagern', 'unit' => 'per_ton', 'price_value' => '2,947', 'storage_type' => 'Blocklager', 'is_active' => true]];
$state['titles'][11] = '5.1 Lagerlogistik';
$state['blocks'][11] = ['id' => 11, 'offer_id' => 864, 'block_code' => 'warehouse.logistics', 'content' => '', 'data_json' => json_encode(['warehouse_modules' => $whModules], JSON_UNESCAPED_UNICODE)];
$extendValidity = ($_GET['mode'] ?? 'preview') !== 'novalidity';
$mode = $_GET['mode'] ?? 'preview';
$percentInput = in_array($mode, ['preview', 'novalidity', 'locked'], true) ? ['freight' => '3', 'swap_fees' => '2,5', 'additional_services' => '3', 'svs' => '3', 'additional_costs' => '3', 'spot' => '3', 'spot_toll' => '5', 'warehouse' => '3'] : [];
$percents = Plan::percentsFromInput($percentInput);
$preview = $percents ? Plan::build($state, $percents, $extendValidity) + ['token' => str_repeat('a', 64)] : null;
$history = [
    ['id' => 2, 'percents_json' => '{"freight":300,"swap_fees":250}', 'summary_json' => '{"validity":true}', 'status' => 'applied', 'created_at' => '2026-11-11 15:10:00', 'created_by_name' => 'Werner Moritz', 'undone_at' => null, 'undoable' => $mode !== 'blocked', 'undo_blocked' => $mode === 'blocked' ? 'Danach bearbeitet: 2.1 Frachtkosten Österreich' : null],
    ['id' => 1, 'percents_json' => '{"additional_services":200}', 'status' => 'undone', 'created_at' => '2026-11-10 09:00:00', 'created_by_name' => 'Werner Moritz', 'undone_at' => '2026-11-10 09:05:00', 'undone_by_name' => 'Werner Moritz'],
];
$offer = ['offer_number' => 'WEL26-00839']; $locked = $mode === 'locked'; $arts = ['freight', 'swap_fees', 'additional_services', 'svs', 'additional_costs', 'spot', 'spot_toll', 'warehouse']; $offerId = 864;
$error = null; $applied = in_array($mode, ['applied', 'applied-direct'], true); $appliedCopy = $mode === 'applied'; $undone = false;
// Nutzerauftrag 18.11.2026: Häkchen „Kopie“ standardmäßig aus, gesperrt immer an.
$copy = $locked || ($_GET['copy'] ?? '') === '1';
require $root.'/app/Views/offers/price-increase.php';
