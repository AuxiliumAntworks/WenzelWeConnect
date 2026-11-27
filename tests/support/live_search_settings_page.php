<?php
declare(strict_types=1);
// Testseite „Livesuche“ (Nutzerauftrag 26.11.2026) ohne Datenbank: echte View mit gemeinsamem Seitenkopf.
// Aufruf: php live_search_settings_page.php [default|saved|error]
require __DIR__.'/../../app/bootstrap.php';
$_SERVER['REQUEST_URI'] = '/system/settings/live-search';
$mode = $argv[1] ?? 'default';
if ($mode === 'saved') $_GET['saved'] = '1';
function page_start(string $title, string $subtitle = '', bool $compact = false): void {
    echo '<!doctype html><html lang="de" data-live-search-delay="300"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach (['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header'.($compact ? ' wc-page-header--compact' : '').'"><div class="wc-page-header__content"><span class="wc-page-header__kicker">Einstellungen</span><h1>'.e($title).'</h1><p class="wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__actions">'.\App\Admin\SettingsNavigation::backButton($_SERVER['REQUEST_URI']).'</div></header>';
}
function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }
if (!function_exists('alert_saved')) { function alert_saved(): void { echo \App\Admin\Ui::alert('Gespeichert.', 'success'); } }
if (!function_exists('csrf_field')) { function csrf_field(): string { return '<input type="hidden" name="_csrf" value="test">'; } }
$value = $mode === 'error' ? '50' : '300';
$error = $mode === 'error' ? 'Bitte eine ganze Zahl von 100 bis 1000 Millisekunden eingeben.' : '';
$min = 100; $max = 1000; $default = 300;
require __DIR__.'/../../app/Views/settings/live-search.php';
