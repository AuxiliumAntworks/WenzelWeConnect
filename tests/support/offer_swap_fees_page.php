<?php
declare(strict_types=1);
// Testseite (nur lokal, synthetische Daten): Baustein „Tauschgebühren“ in der echten Bausteinbearbeitung.
// Router für php -S: statische Dateien aus public/, POST zeigt das Speicherergebnis als JSON.
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && $path !== '/system/offers/block-edit/' && is_file($root.'/public'.$path)) { return false; }
spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) { return; }
    $file = $root.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
    if (is_file($file)) { require $file; }
});
require_once $root.'/app/Helpers/helpers.php';
if (!function_exists('selected')) { function selected(mixed $actual, mixed $expected): string { return (string)$actual === (string)$expected ? ' selected' : ''; } }
if (!function_exists('checked')) { function checked(bool $value): string { return $value ? ' checked' : ''; } }

function alert_saved(): void {}
function page_back_action(string $url, string $label, array $attributes = []): void {}
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
    echo '<link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/editor-variables.css"><script src="/assets/admin/editor-variables.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
}
function page_end(): void {
    echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script>';
    echo '<script src="/vendor/editorjs/editorjs.umd.js"></script><script src="/vendor/editorjs/header.umd.js"></script><script src="/vendor/editorjs/list.umd.js"></script><script src="/assets/admin/editorjs-init.js"></script></body></html>';
}
$catalog = [['code' => 'EUR_120X80', 'name' => 'Europalette'], ['code' => 'GB', 'name' => 'Gitterbox'], ['code' => 'HP_80X60', 'name' => 'Halbpalette']];
$block = ['block_code' => 'surcharge.swap_fees'];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json');
    try {
        [$content, $data] = App\Services\OfferSwapFeeService::forSave($block, trim((string)($_POST['content'] ?? '')), [], $_POST, $catalog);
        echo json_encode(['content' => $content, 'data' => $data, 'html' => editorjs_html($content), 'save_action' => $_POST['save_action'] ?? ''], JSON_UNESCAPED_UNICODE);
    } catch (App\Services\OfferSwapFeeValidationException $e) {
        http_response_code(422); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}
$doc = static fn(string ...$t): string => json_encode(['blocks' => array_map(static fn($x) => ['type' => 'paragraph', 'data' => ['text' => $x]], $t)], JSON_UNESCAPED_UNICODE);
$content = match ($_GET['state'] ?? 'legacy') {
    'legacy' => $doc('€ 3,15 pro Europalette&nbsp;( Qualitat B – normale Tauschpalette)', '€ 7,88 pro H1 Palette mit einer sehr langen Lademittelbezeichnung für die Umbruchprüfung ( nur in Österreich bei Stückgut möglich ) ', 'Tausch nur gegen Lademittelschein.'),
    'text' => $doc('kein Palettentausch'),
    default => '',
};
$block += ['id' => 12010, 'offer_id' => 864, 'block_id' => 11, 'library_name' => 'Tauschgebühren', 'library_code' => 'surcharge.swap_fees', 'title' => '', 'group_name' => 'Zuschläge',
    'group_code' => 'surcharges', 'content' => $content, 'data_json' => '{}', 'edit_status' => 'open', 'page_hint' => '', 'required_hint' => ''];
$blockData = App\Services\OfferBlockDataService::instanceData($block);
$swapFeeState = App\Services\OfferSwapFeeService::editorStateForBlock($block);
$block['content'] = $swapFeeState['text'];
$swapFeeCatalog = $catalog;
$offerId = 864; $blockInstanceId = 12010; $editorKind = 'free_text'; $isFreightBlock = false;
$offerCustomerIdForBlock = 1; $sentEditOverride = false; $prevId = 0; $nextId = 0; $positionParts = ['Stückgut', 'Zuschläge'];
$svsReady = false; $svsRows = []; $automaticIntroTemplateApplied = 0; $isCoverCustomerBlock = false; $offerNumberForBlock = 'WEL26-00839';
require $root.'/app/Views/offers/block-edit.php';
