<?php
declare(strict_types=1);
require __DIR__.'/../../app/bootstrap.php';
$_SERVER['REQUEST_URI'] = $argv[1] ?? '/system/settings/offers';
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    foreach (['vendor/uikit/uikit.min.css', 'assets/admin/admin-pro.css', 'assets/admin/offer-pane.css', 'assets/design-system/wc-design-system.css'] as $asset) echo '<link rel="stylesheet" href="/'.$asset.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="wc-page-header"><div class="wc-page-header__content"><h1>'.e($title).'</h1></div><div class="wc-page-header__actions">'.\App\Admin\SettingsNavigation::backButton($_SERVER['REQUEST_URI']).'</div></header>';
}
function page_end(): void { echo '</main><script src="/assets/admin/offer-pane.js"></script><script src="/vendor/uikit/uikit.min.js"></script></body></html>'; }
function alert_saved(): void {}
if ($_SERVER['REQUEST_URI'] === '/system/settings/offers') {
    $settingsGroups = ['Design'=>[
        ['/system/settings/design-patterns', 'Design-Musterseite', 'Musterkomponenten und SOLL-Referenz für neue Oberflächen.', 'thumbnails'],
        ['/system/settings/design', 'Design & PDF', 'Gestaltung und PDF-Ausgabe.', 'paint-bucket'],
        ['/system/logout', 'Logout', 'Sitzung beenden.', 'sign-out'],
    ]];
    require __DIR__.'/../../app/Views/settings/offers.php';
} elseif ($_SERVER['REQUEST_URI'] === '/system/settings/design-patterns') {
    $settings = []; $tokens = []; $actionColors = ['positive'=>'#82BC21','review'=>'#fbba02','negative'=>'#d93025']; $tabDesign = ['style'=>'underline','alignment'=>'left','size'=>'standard'];
    require __DIR__.'/../../app/Views/settings/design-patterns.php';
} else {
    page_start('Design & PDF');
    echo '<form><input name="name" value="Bestand"><button>Speichern</button></form>';
    page_end();
}
