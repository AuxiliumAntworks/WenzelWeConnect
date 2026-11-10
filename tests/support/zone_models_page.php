<?php
declare(strict_types=1);
// Isolated rendering of /system/settings/zone-models?edit=23 with synthetic data (no production data, no writes outside SQLite memory).
spl_autoload_register(static function (string $class): void { if (str_starts_with($class, 'App\\')) { $f = __DIR__.'/../../app/'.str_replace('\\', '/', substr($class, 4)).'.php'; if (is_file($f)) require $f; } });
require __DIR__.'/../../app/Helpers/helpers.php';
require __DIR__.'/zone_model_fixture.php';
function checked(bool $s): string { return $s ? ' checked' : ''; }
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function alert_saved(): void { if (isset($_GET['saved'])) echo '<div class="uk-alert-success" role="status">Gespeichert.</div>'; }
function page_back_action(string $href, string $label = 'Zurück', array $attributes = []): void { $GLOBALS['fixture_back'] = [$href, $label]; }
function page_start(string $title, string $subtitle = ''): void {
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Zonenmodelle – isolierte Prüfung</title>';
    foreach (['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a) echo '<link rel="stylesheet" href="/'.$a.'">';
    echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
    $compact=false;$kicker='Einstellungen';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';$hasHeaderLogo=false;
    if (isset($GLOBALS['fixture_back'])) $headerAsideHtml = \App\Admin\Ui::button($GLOBALS['fixture_back'][1], $GLOBALS['fixture_back'][0], 'secondary', 'arrow-left', ['class'=>'wc-page-header__back']);
    $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");eval(substr($layout,$start,$end-$start));
}
function page_end(): void { echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>'; }
if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
$pdo = zone_model_fixture_pdo();
$state = (string)($_GET['state'] ?? 'view');
if ($state === 'long') $pdo->exec("UPDATE freight_zone_model_zones SET zone_name='Zone mit einem sehr langen synthetischen Namen für Umbruchprüfung Ost und Süd' WHERE id=120");
$zoneForm = null;
if ($state === 'error') {
    // Server-side rejection of an edit of zone 3: stored input is shown again with field errors.
    $zoneForm = \App\Services\ZoneModelZoneEditor::save($pdo, 23, ['zone_id'=>'119','revision'=>'x','zone_number'=>'3','zone_name'=>'','sort_order'=>'30','ranges'=>['n0'=>['plz_from'=>'23','plz_to'=>'']]]);
}
$countries = [['country_code'=>'AT','name'=>'Österreich'],['country_code'=>'DE','name'=>'Deutschland']];
$models = $pdo->query('SELECT zm.*,(SELECT COUNT(*) FROM freight_zone_model_zones z WHERE z.zone_model_id=zm.id) AS zone_count FROM freight_zone_models zm')->fetchAll();
$edit = $pdo->query('SELECT * FROM freight_zone_models WHERE id=23')->fetch();
$editId = 23; $country = ''; $search = ''; $tablesReady = true;
$zones = $pdo->query('SELECT * FROM freight_zone_model_zones WHERE zone_model_id=23 ORDER BY sort_order,zone_number')->fetchAll();
$ranges = $pdo->query('SELECT r.*,z.zone_number,z.zone_name FROM freight_zone_model_plz_ranges r JOIN freight_zone_model_zones z ON z.id=r.zone_id WHERE z.zone_model_id=23 ORDER BY z.sort_order,r.sort_order,r.plz_from')->fetchAll();
$zoneEdit = ['id'=>0,'zone_number'=>1,'zone_name'=>'','description'=>'','sort_order'=>100];
$rangeEdit = ['id'=>0,'zone_id'=>0,'plz_from'=>'','plz_to'=>'','label'=>'','sort_order'=>100];
require __DIR__.'/../../app/Views/settings/zone-models.php';
