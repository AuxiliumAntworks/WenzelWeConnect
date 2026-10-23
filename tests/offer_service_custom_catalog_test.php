<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function requirePermission(string $permission): void {} public static function viewAsRoleId(): ?int {return null;} } }
namespace App\Http { final class OfferModuleAccess { public static function requireReady(): void {} } }
namespace App\Services {
    function require_login(): void {}
    function csrf_check(): void {if (($_POST['_csrf']??'')!=='synthetic')throw new \DomainException('csrf');}
    function redirect(string $url): never {throw new \LogicException($url);}
    // Real permission/role/activity/locking behavior is covered by the companion MariaDB test.
    final class OfferServiceParameterSettings {public function __construct(\PDO $pdo){} public function authorize(int $actor,?int $role,bool $lock):void{}}
}
namespace {
function current_user_id():int{return 1;}
require __DIR__.'/support/offer_service_options_fixture.php';
use App\Services\OfferServiceParameterTexts as Texts;
use App\Services\OfferServiceCustomParameter as Custom;
$pdo=$serviceOptionsPdo;
foreach (['created_at TEXT','updated_at TEXT','custom_price_mode TEXT'] as $column)$pdo->query('ALTER TABLE offer_service_options ADD COLUMN '.$column);
$pdo->exec('CREATE TABLE offer_block_sectors (code TEXT PRIMARY KEY,name TEXT,description TEXT,sort_order INTEGER,is_active INTEGER,created_at TEXT,updated_at TEXT)');
$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INT)');
$eur='custom_eur_'.str_repeat('a',24);$percent='custom_percent_'.str_repeat('b',24);
$values=Texts::defaults()+[$eur=>Custom::definition($eur,['label'=>'Palette','unit'=>'je Palette']),$percent=>Custom::definition($percent,['label'=>'Prüfprozent','unit'=>'vom Prüfwert'])];
$pdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)')->execute([Texts::KEY,json_encode($values)]);
$_SERVER['REQUEST_METHOD']='POST';$_GET=[];
$service=new App\Services\OfferServicesSettingsService();
foreach ([$eur,$percent,'absolute'] as $mode) {
 $_POST=['_csrf'=>'synthetic','custom_parameters_present'=>'1','id'=>3,'title'=>'Prüfleistung','service_type'=>'additional_service','price_mode'=>$mode,'price_value'=>'8,5','minimum_value'=>'25','is_active'=>'1','category_codes'=>['ltl']];
 try{$service->handle('/system/settings/services');throw new RuntimeException('Missing redirect');}catch(LogicException $e){if($e->getMessage()!=='/system/settings/services?saved=1')throw $e;}
 $row=$pdo->query('SELECT * FROM offer_service_options WHERE id=3')->fetch();
 if ($row['price_mode']!==($mode===$percent?'percent_freight':'absolute') || $row['custom_price_mode']!==($mode==='absolute'?null:$mode) || (float)$row['price_value']!==8.5 || ($mode===$percent?(float)$row['minimum_value']!==25.0:$row['minimum_value']!==null))throw new RuntimeException('Actual catalog storage mismatch: '.json_encode([$mode,$row['price_mode'],$row['custom_price_mode'],$row['price_value'],$row['minimum_value']]));
 $loaded=App\Services\OfferServiceCatalogService::byId(3);
 if($loaded['price_mode']!==$mode)throw new RuntimeException('Catalog reload mismatch');
}
$_POST['price_mode']='custom_eur_'.str_repeat('c',24);
try{$service->handle('/system/settings/services');throw new RuntimeException('Unknown parameter stored');}catch(DomainException){}
echo "custom catalog: actual SQLite save/reload for EUR, percent/minimum, switch to standard and unknown-key rejection passed (auth boundary stubbed)\n";
}
