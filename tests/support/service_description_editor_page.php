<?php
declare(strict_types=1);
/*
 * Fixture für tests/service_description_editor_browser_test.js (Nutzerauftrag 25.11.2026):
 * echte Einstellungsseite „Leistungen“ (OfferServicesSettingsService::handle) und echtes Angebotsformular
 * der Zusatzleistungen in der echten Seitenhülle (Layout::htmlStart/htmlEnd). Rechteprüfung nachgebildet,
 * synthetische SQLite-Daten, keine Produktivverbindung.
 *   settings        GET edit=3; Beschreibung aus Umgebungsvariable DESC
 *   settings-save   POST (Formulardaten als JSON in POST_JSON) → gespeicherte Beschreibung als Ausgabe
 *   offer           Angebotsformular Zusatzleistungen
 */
namespace App\Auth { final class Auth {
    public static function requirePermission(string $permission): void { if ($permission !== 'offers.services') throw new \DomainException('permission'); }
    public static function user(): ?array { return null; }
    public static function __callStatic(string $name, array $arguments): mixed { return null; }
} }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Services {
    function require_login(): void {}
    function csrf_check(): void { if (trim((string)($_POST['_csrf'] ?? '')) === '') throw new \DomainException('csrf'); } // Formular enthält das Sitzungstoken aus csrf_field()
    function redirect(string $url): never { throw new \LogicException($url); }
}
namespace {
function page_start(string $title, string $subtitle = ''): void {
    App\Admin\Layout::htmlStart($title);
    echo '<main class="uk-container uk-container-expand w-container w-main"><h1 class="w-page-title">'.htmlspecialchars($title).'</h1>';
}
function page_end(): void { echo '</main>'; App\Admin\Layout::htmlEnd(); }
function alert_saved(): void {}
require __DIR__.'/offer_service_options_fixture.php';
require_once dirname(__DIR__, 2).'/app/Helpers/admin.php';
$serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN created_at TEXT');
$serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN updated_at TEXT');
$serviceOptionsPdo->exec('CREATE TABLE IF NOT EXISTS offer_block_sectors (code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$serviceOptionsPdo->exec("UPDATE offer_service_options SET title='Waren-Rücksendungen mit sehr langer Bezeichnung zur Umbruchprüfung' WHERE id=3");
$mode = $argv[1] ?? 'settings';
$service = new App\Services\OfferServicesSettingsService();
if ($mode === 'settings-save') {
    $_SERVER['REQUEST_METHOD'] = 'POST'; $_GET = [];
    $_POST = json_decode((string)getenv('POST_JSON'), true, 64, JSON_THROW_ON_ERROR);
    try { $service->handle('/system/settings/services'); throw new RuntimeException('Expected redirect'); }
    catch (LogicException $redirect) { if (!str_contains($redirect->getMessage(), 'saved=1')) throw $redirect; }
    echo $serviceOptionsPdo->query('SELECT description FROM offer_service_options WHERE id=3')->fetchColumn();
    exit;
}
if ($mode === 'settings') {
    $serviceOptionsPdo->prepare('UPDATE offer_service_options SET description=? WHERE id=3')->execute([(string)getenv('DESC')]);
    $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['REQUEST_URI'] = '/system/settings/services?edit=3'; $_GET = ['edit'=>'3'];
    $service->handle('/system/settings/services');
    exit;
}
// Angebotsformular Zusatzleistungen: Klartext-Bestand, Editor.js-Inhalt, Kataloginhalt mit Beschreibung.
$serviceOptionsPdo->exec("UPDATE offer_service_options SET description='Ab Werk Österreich bis frei Haus {pickup.zip} {pickup.city}, {pickup.country}' WHERE id=3");
$block = ['id'=>10, 'offer_id'=>1, 'block_code'=>'surcharge.additional_services'];
$items = [
    App\Services\OfferServiceOptionsService::normalizeItem(['title'=>'Avisierung','description'=>"Telefonische Avisierung.\nZweite Zeile",'price_mode'=>'absolute','price_value'=>'10','countries'=>['AT'],'category_codes'=>['ltl'],'service_type'=>'additional_service']),
    App\Services\OfferServiceOptionsService::normalizeItem(['title'=>'Formatiert','description'=>json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'Für <b>{customer.name}</b>']]],'version'=>'2.28.2']),'price_mode'=>'absolute','price_value'=>'5','countries'=>['AT'],'category_codes'=>['ltl'],'service_type'=>'additional_service']),
];
$data = ['service_options_source'=>'offer_snapshot', 'service_options'=>$items];
App\Admin\Layout::htmlStart('Zusatzleistungen');
echo '<main class="uk-container uk-container-expand w-container w-main"><form method="post" action="/system/offers/block-edit/" class="w-form-panel">'
    .'<input type="hidden" name="_csrf" value="fixture-csrf"><div class="uk-grid-small" uk-grid>'
    .App\Views\OfferServiceOptionsRenderer::optionsFormHtml(App\Services\OfferServiceOptionsService::formData($items, 'service', $block, $data))
    .'</div><button class="uk-button w-primary" type="submit" name="save_action" value="save">Baustein speichern</button></form></main>';
App\Admin\Layout::htmlEnd();
}
