<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static bool $allow=true; public static function requirePermission(string $permission): void { if (!self::$allow || $permission !== 'offers.services') throw new \DomainException('permission'); } } }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Services {
    function require_login(): void {}
    function csrf_check(): void { if (($_POST['_csrf'] ?? '') !== 'synthetic') throw new \DomainException('csrf'); }
    function redirect(string $url): never { throw new \LogicException($url); }
}
namespace {
require __DIR__.'/support/offer_service_options_fixture.php';
$serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN created_at TEXT');
$serviceOptionsPdo->query('ALTER TABLE offer_service_options ADD COLUMN updated_at TEXT');
$serviceOptionsPdo->exec('CREATE TABLE offer_block_sectors (code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$service = new App\Services\OfferServicesSettingsService();
$_SERVER['REQUEST_METHOD']='POST'; $_GET=[];
foreach (['per_package','percent_goods_value','percent_collection','absolute_collection','percent_freight_surcharge','percent_freight','absolute'] as $mode) {
    $_POST=['_csrf'=>'synthetic','id'=>3,'title'=>'Synthetischer Zuschlag','service_type'=>'additional_service','price_mode'=>$mode,'price_value'=>'8,5','minimum_value'=>'25','category_codes'=>['ltl'],'countries'=>['AT'],'is_active'=>'1'];
    try { $service->handle('/system/settings/services'); throw new RuntimeException('Expected redirect'); } catch (LogicException $e) { if ($e->getMessage() !== '/system/settings/services?saved=1') throw $e; }
    $row=$serviceOptionsPdo->query('SELECT * FROM offer_service_options WHERE id=3')->fetch();
    if ($row['price_mode'] !== $mode || (float)$row['price_value'] !== 8.5 || (in_array($mode, ['absolute','absolute_collection','per_package'], true) ? $row['minimum_value'] !== null : (float)$row['minimum_value'] !== 25.0)) throw new RuntimeException('Settings save/reload loses mode/value/minimum.');
}
$_POST['price_mode']='percent_freight_surcharge';
foreach (['permission','csrf'] as $failure) {
    App\Auth\Auth::$allow=$failure !== 'permission'; $_POST['_csrf']=$failure === 'csrf' ? '' : 'synthetic'; $_POST['price_value']='999';
    try { $service->handle('/system/settings/services'); throw new RuntimeException('Guard ignored'); } catch (DomainException $e) { if ($e->getMessage() !== $failure) throw $e; }
    if ((float)$serviceOptionsPdo->query('SELECT price_value FROM offer_service_options WHERE id=3')->fetchColumn() !== 8.5) throw new RuntimeException('Denied request wrote data');
}
echo "offer service collection settings save/reload test passed (guard boundaries stubbed)\n";
}
