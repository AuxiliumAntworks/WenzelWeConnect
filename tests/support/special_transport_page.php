<?php
declare(strict_types=1);
// Testseite „Projekt- u. Sondertransporte“: Angebotsmaske, Katalog (Einstellungsseite) und Speichern ohne Datenbank.
// Aufruf: php special_transport_page.php [offer|legacy|empty|error|item-error|catalog|save|catalog-save] (POST über STDIN).
require __DIR__.'/../../app/bootstrap.php';
require_once __DIR__.'/../../app/Helpers/admin.php'; // wie public/index.php (selected())

use App\Services\SpecialTransportOfferService as Service;
use App\Services\SpecialTransportValidationException;

$mode = $argv[1] ?? 'offer';
$doc = static fn(string $html): string => json_encode(['time' => 1, 'blocks' => [['type' => 'paragraph', 'data' => ['text' => $html]]]], JSON_UNESCAPED_UNICODE);
$stored = ['transports' => [[
    'loading_name' => 'Polizeisteg', 'loading_street' => 'An der unteren alten Donau 289', 'loading_zip' => '1220', 'loading_city' => 'Wien', 'loading_country' => 'AT',
    'unloading_name' => 'Kamerunkai', 'unloading_street' => 'Am Kamerunkai 5', 'unloading_zip' => '20457', 'unloading_city' => 'Hamburg', 'unloading_country' => 'DE',
    'loading_date' => 'KW 05 / KW 06 2027', 'permit_duration' => 'ca. 4–6 Wochen', 'quantity' => '4', 'goods' => $doc('Ponton + Zubehör'),
    'weight' => '17', 'length' => '20', 'width' => '3', 'height' => '1.6', 'price_label' => 'indication', 'price' => '5450',
    'price_note' => 'auf direkter Strecke je Transport', 'notes' => $doc('Die Standfläche muss frei zugänglich sein.'),
]]];
$countryOptions = ['AT' => 'Österreich', 'DE' => 'Deutschland', 'HU' => 'Ungarn'];
if ($mode === 'save' || $mode === 'catalog-save') {
    parse_str((string)stream_get_contents(STDIN), $post);
    try {
        if ($mode === 'catalog-save') { echo json_encode(Service::catalogFromPost($post), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE); exit; }
        $data = Service::dataFromPost($post, $stored, Service::defaultCatalog());
        echo json_encode(['data' => $data, 'pdf' => \App\Views\SpecialTransportPdfRenderer::html($data, null, 10.0)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    } catch (SpecialTransportValidationException $e) {
        echo json_encode(['error' => $e->getMessage(), 'field' => $e->field()], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
    exit;
}
$view = new \App\Views\ViewRenderer();
?><!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script>
<link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css">
<link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js"></script>
<link rel="stylesheet" href="/assets/admin/editor-variables.css"><script src="/assets/admin/editor-variables.js"></script>
<script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editorjs-init.js"></script>
<script src="/assets/admin/country-select.js"></script>
</head><body class="wc-design-system"><main class="uk-container w-container"><h1>Projekt- u. Sondertransporte</h1><form id="f" method="post" action="/save"><div class="uk-grid-small" uk-grid>
<?php
$specialTransportCustomerId = 77;
if ($mode === 'catalog') {
    echo '<div class="uk-width-1-1 wc-stack wc-stack--vertical" data-special-transport-form data-special-transport-catalog><input type="hidden" name="special_transport_catalog_present" value="1">';
    foreach (array_keys(Service::LISTS) as $list) {
        echo $view->render('offers/special-transport/items', ['list' => $list, 'items' => Service::defaultCatalog()[$list], 'name' => 'special_transport_catalog['.$list.']', 'catalog' => true, 'units' => Service::defaultUnits(), 'errorField' => '', 'error' => '']);
    }
    echo $view->render('offers/special-transport/units', ['units' => Service::defaultUnits(), 'errorField' => '', 'error' => '']);
    echo '<link rel="stylesheet" href="/assets/admin/special-transport.css"><script src="/assets/admin/special-transport.js"></script></div>';
} elseif ($mode === 'reload') {
    // Gespeichertes Angebot mit Angebotspreis und eigenem Punkt; Katalog inzwischen geändert.
    $library = Service::defaultCatalog();
    $library['included'][3]['title'] = 'Genehmigungen auf direkter Strecke';
    $library['included'][4]['enabled'] = false;
    $library['excluded'][3]['text'] = 'je LKW pro angefangene halbe Stunde';
    $offerItems = Service::defaultCatalog();
    $offerItems['excluded'][3]['surcharge'] = '115';
    $offerItems['excluded'][3]['surcharge_unit'] = 'per_hour_vehicle';
    $offerItems['excluded'][3]['title'] = 'Standgeld (alt)';
    $offerItems['included'][] = ['code' => 'own', 'title' => 'Eigener Punkt', 'text' => '', 'surcharge' => '', 'surcharge_unit' => 'eur', 'enabled' => true, 'custom' => true];
    $specialTransportData = Service::effectiveData($stored + ['lists_saved' => true, 'included' => array_map(static fn($i) => $i + ['custom' => false], $offerItems['included']), 'excluded' => array_map(static fn($i) => $i + ['custom' => false], $offerItems['excluded'])]);
    $specialTransportLibraryCatalog = $library;
    require __DIR__.'/../../app/Views/offers/special-transport/form.php';
} elseif ($mode === 'empty') {
    $specialTransportData = Service::effectiveData([]);
    require __DIR__.'/../../app/Views/offers/special-transport/form.php';
} elseif ($mode === 'legacy') {
    $specialTransportData = Service::effectiveData(['lists_saved' => true, 'transports' => [['loading_place' => 'A-1220 Wien, Donau 289', 'unloading_place' => 'Hamburg', 'goods' => 'Ponton', 'price' => '5450']],
        'included' => [['code' => 'permits', 'text' => 'Genehmigungen', 'has_value' => false, 'value' => '', 'enabled' => true]],
        'excluded' => [['code' => 'demurrage', 'text' => 'Standgeld', 'has_value' => true, 'value' => 'je LKW € 115,00', 'enabled' => true]]]);
    require __DIR__.'/../../app/Views/offers/special-transport/form.php';
} elseif ($mode === 'error' || $mode === 'item-error') {
    $post = ['special_transport_transports' => [$stored['transports'][0], ['loading_name' => 'Graz', 'price' => '12,3,4', 'price_label' => 'freight']],
        'special_transport_included' => Service::defaultCatalog()['included'], 'special_transport_excluded' => Service::defaultCatalog()['excluded']];
    if ($mode === 'error') {
        $specialTransportError = 'Transport 2: Bitte bei „Betrag“ eine gültige Zahl angeben.';
        $specialTransportErrorField = 'special_transport_transports[1][price]';
    } else {
        $post['special_transport_transports'][1]['price'] = '';
        $post['special_transport_excluded'][3]['surcharge'] = 'fünf';
        $specialTransportError = 'Punkt 4: Bitte beim Aufpreis eine gültige Zahl angeben.';
        $specialTransportErrorField = 'special_transport_excluded[3][surcharge]';
    }
    $specialTransportData = Service::formDataFromPost($post);
    require __DIR__.'/../../app/Views/offers/special-transport/form.php';
} else {
    $specialTransportData = Service::effectiveData($stored);
    require __DIR__.'/../../app/Views/offers/special-transport/form.php';
}
?>
</div><button class="uk-button uk-button-primary uk-margin-top" type="submit" id="save">Speichern</button></form></main></body></html>
