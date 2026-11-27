<?php
declare(strict_types=1);
/*
 * Isolierte Testseite „Frachttabelle erzeugen“ (Nutzerauftrag 25.11.2026) für
 * tests/freight_table_generator_browser_test.cjs: echte View, gemeinsamer Seitenkopf aus Layout.php,
 * synthetische Lademittel und Vorlagen, keine Datenbank. ?state=default|error|template|readonly
 */
use App\Services\FreightTableGeneratorService as Generator;

function page_back_action(string $href, string $label = 'Zurück', array $attributes = []): void {}
function page_start(string $title, string $subtitle = ''): void
{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Frachttabelle – isolierte Prüfung</title>';
    foreach (['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css', 'assets/admin/editor-variables.css'] as $a) { echo '<link rel="stylesheet" href="/'.$a.'">'; }
    echo '<script src="/assets/admin/editor-variables.js"></script></head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
    $compact = false; $hasHeaderLogo = false; $kicker = 'Preisanfragen'; $subtitleBadge = null; $subtitleAsBadge = false; $subtitleStatus = 'neutral'; $headerAsideHtml = '';
    $layout = file_get_contents(dirname(__DIR__, 2).'/app/Admin/Layout.php');
    $start = strpos($layout, "echo '<header class=\"w-page-hero");
    $end = strpos($layout, "echo '</header>';", $start) + strlen("echo '</header>';");
    eval(substr($layout, $start, $end - $start));
}
function page_end(): void
{
    echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script><script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editorjs-init.js"></script></body></html>';
}
require dirname(__DIR__, 2).'/app/bootstrap.php';
require_once dirname(__DIR__, 2).'/app/Helpers/helpers.php';
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

$state = (string)($_GET['state'] ?? 'default');
$loadUnits = [
    ['code' => 'C40', 'name' => "Container 40' HC mit sehr langer Bezeichnung für die Darstellung", 'short_label' => "40' HC"],
    ['code' => 'EUR', 'name' => 'Europalette', 'short_label' => 'EUP'],
    ['code' => 'IBC', 'name' => 'IBC Container', 'short_label' => 'IBC'],
];
foreach ($loadUnits as &$unit) { $unit['label'] = App\Services\FreightMatrixCatalogService::palletTypeSelectLabel($unit); }
unset($unit);
$settings = Generator::defaults();
$note = '';
$templateName = '';
$templateId = 0;
$errors = [];
$templates = [['id' => 4, 'name' => 'AT Gewicht 8 Zonen'], ['id' => 9, 'name' => 'DE Paletten – Teil- und Komplettladung mit langem Vorlagennamen']];
if ($state === 'template') {
    $settings = ['price_basis' => 'FP', 'load_unit_code' => 'EUR', 'zones' => 12, 'zone_kind' => 'text', 'zone_rows' => 3, 'hint_column' => true,
        'quantity_rows' => [['form' => 'exact', 'quantity' => 1], ['form' => 'from', 'quantity' => 2, 'per_unit' => true], ['form' => 'upto', 'quantity' => 10], ['form' => 'from', 'quantity' => 11], ['form' => 'exact', 'quantity' => 15], ['form' => 'from', 'quantity' => 20, 'per_unit' => true]]] + $settings;
    $note = '{"time":1,"blocks":[{"id":"a","type":"paragraph","data":{"text":"Bitte Preise netto angeben. Rückfragen an {user.name}."}}],"version":"2.31.6"}';
    $templateName = 'DE Paletten – Teil- und Komplettladung mit langem Vorlagennamen';
    $templateId = 9;
}
if ($state === 'error') {
    $settings = ['price_basis' => 'GW', 'load_unit_code' => '', 'zones' => '31', 'weight_step' => '0'] + $settings;
    $errors = ['load_unit_code' => 'Bitte ein Lademittel wählen.', 'zones' => 'Anzahl Zonen muss zwischen 1 und 30 liegen.', 'weight_step' => 'Schrittweite muss eine Zahl größer 0 sein.'];
}
$templatesReady = true;
$canEditTemplates = $state !== 'readonly';
$noteVariables = App\Http\Controller\FreightTableGeneratorController::NOTE_VARIABLES;
require dirname(__DIR__, 2).'/app/Views/offers/freight-table-generator.php';
