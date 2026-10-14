<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static bool $allow=true; public static int $calls=0; public static bool $revoke=false; public static function requirePermission(string $permission): void { if ((self::$revoke && ++self::$calls > 1) || !self::$allow || $permission !== 'offers.services') throw new \DomainException('permission'); } } }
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
$assert = static function(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$save = static function(array $post, string $expected='saved=1') use ($service): void {
    $_POST=$post;
    try { $service->handle('/system/settings/services'); throw new RuntimeException('Expected redirect'); }
    catch (LogicException $e) { if ($e->getMessage() !== '/system/settings/services?'.$expected) throw $e; }
};
$post=['_csrf'=>'synthetic','id'=>3,'title'=>'Synthetischer Paketzuschlag','service_type'=>'additional_service','price_mode'=>'absolute','price_value'=>'8,5','category_codes'=>['piece_goods'],'countries'=>['AT'],'is_active'=>'1'];
foreach (['parcel','both','standard'] as $scope) {
    $save($post+['piece_goods_scope'=>$scope]);
    $row=$serviceOptionsPdo->query('SELECT * FROM offer_service_options WHERE id=3')->fetch();
    $assert($row['piece_goods_scope']===$scope && (float)$row['price_value']===8.5, 'Scope save/reload failed');
}
$save($post+['piece_goods_scope'=>'parcel']);
$save($post); // A form opened before deployment has no new field.
$assert($serviceOptionsPdo->query('SELECT piece_goods_scope FROM offer_service_options WHERE id=3')->fetchColumn()==='parcel', 'Old open form reset scope');
foreach (['arbitrary', ['parcel']] as $invalid) $save($post+['piece_goods_scope'=>$invalid], 'error=piece_goods_scope');
$save(array_replace($post,['category_codes'=>['ltl'],'piece_goods_scope'=>'parcel']), 'error=piece_goods_scope');
$save(array_replace($post,['service_type'=>'transit_time','piece_goods_scope'=>'parcel']), 'error=piece_goods_scope');
$assert($serviceOptionsPdo->query('SELECT piece_goods_scope FROM offer_service_options WHERE id=3')->fetchColumn()==='parcel', 'Invalid request changed scope');
$new=array_replace($post,['id'=>0,'piece_goods_scope'=>'both']);$save($new);
$assert($serviceOptionsPdo->query('SELECT piece_goods_scope FROM offer_service_options ORDER BY id DESC LIMIT 1')->fetchColumn()==='both','New service lost scope');
foreach (['permission','csrf','revoked'] as $failure) {
    App\Auth\Auth::$allow=$failure !== 'permission';
    App\Auth\Auth::$calls=0; App\Auth\Auth::$revoke=$failure === 'revoked';
    $_POST=$post+['piece_goods_scope'=>'standard'];$_POST['_csrf']=$failure === 'csrf' ? '' : 'synthetic';
    try { $service->handle('/system/settings/services'); throw new RuntimeException('Guard ignored'); }
    catch (DomainException $e) { $assert($e->getMessage()===($failure==='csrf' ? 'csrf' : 'permission'),'Wrong rejection'); }
    $assert(!$serviceOptionsPdo->inTransaction(),'Transaction leaked');
    $assert($serviceOptionsPdo->query('SELECT piece_goods_scope FROM offer_service_options WHERE id=3')->fetchColumn()==='parcel','Denied request wrote scope');
}
echo "Piece-goods settings: create/update/reload, legacy open form, invalid scope/type/category, permission/CSRF/revocation rollback passed (auth boundaries stubbed).\n";
}
