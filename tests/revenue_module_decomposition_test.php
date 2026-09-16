<?php
declare(strict_types=1);
namespace App\Services {
    final class RevenueReportingService {
        public static array $calls=[];
        public static function periodRange(...$args):array{return ['from'=>'2026-01-01','to'=>'2026-12-31','preset'=>'year','year'=>2026];}
        public static function normalizeSource(string $value):string{return in_array($value,['shippingnet','translogica'],true)?$value:'';}
        public static function customerGroupIds(\PDO $pdo,int $id):array{return [$id,43];}
        public static function totals(\PDO $pdo,array $filters):array{self::$calls[]=$filters;return ['booking_count'=>61,'revenue'=>100,'costs'=>30,'contribution_margin'=>70,'contribution_margin_percent'=>70];}
        public static function aggregate(\PDO $pdo,array $filters,string $group):array{return [];}
        public static function availableYears(\PDO $pdo,array $filters):array{return [2026];}
        public static function bookingCount(\PDO $pdo,array $filters):int{return 61;}
        public static function bookings(\PDO $pdo,array $filters,int $limit,int $offset):array{self::$calls[]=compact('filters','limit','offset');return [];}
    }
}
namespace {
require dirname(__DIR__).'/app/bootstrap.php';
use App\Services\RevenuePageService as Pages;
use App\Services\RevenueReportingService as Reports;
function revenueAssert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new Pdo\Sqlite('sqlite::memory:');$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
$pdo->createFunction('CONCAT',static fn(...$values)=>implode('',$values));
$pdo->exec('CREATE TABLE customers(id INTEGER PRIMARY KEY,name TEXT,legal_name TEXT,main_customer_number TEXT,uid_number TEXT,zip TEXT,city TEXT,street TEXT,status TEXT)');
$pdo->exec("INSERT INTO customers VALUES(42,'Müller & Söhne','','K42','ATU42','8010','Graz','Straße 1','active'),(43,'Archiv Müller','','K43','','8010','Graz','','archived')");
$pdo->exec('CREATE TABLE customer_addresses(id INTEGER PRIMARY KEY,customer_id INTEGER,label TEXT,name TEXT,street TEXT,zip TEXT,city TEXT,is_default INTEGER)');
$pdo->exec("INSERT INTO customer_addresses VALUES(7,42,'Lager Süd','','Straße 2','8020','Graz',1),(8,43,'Fremd','','','1010','Wien',1)");
revenueAssert(Pages::customerSearch($pdo,['q'=>'M'])===[],'Short searches must remain empty');
$matches=Pages::customerSearch($pdo,['q'=>'Müller']);
revenueAssert(count($matches)===1 && (int)$matches[0]['id']===42,'Search must preserve Unicode and exclude archived customers');
$addresses=Pages::customerAddresses($pdo,['customer_id'=>42]);
revenueAssert(count($addresses)===2 && (int)$addresses[1]['id']===7,'Address list must be isolated to the selected customer');
revenueAssert(Pages::customerAddresses($pdo,['customer_id'=>999])===[],'Unknown customers must produce no addresses');
$overview=Pages::overview($pdo,['group_customer_id'=>42,'customer_id'=>99,'year'=>2026]);
revenueAssert($overview['filters']['customer_ids']===[42,43] && !isset($overview['filters']['customer_id']),'Group scope must take precedence over a single customer');
revenueAssert($overview['scopeTitle']==='Konzern: Müller & Söhne' && count($overview['sourceComparison'])===1,'Overview must retain customer and total row');
$page=Pages::bookings($pdo,['page'=>999,'per_page'=>25,'q'=>'Süd']);
revenueAssert($page['page']===3 && Reports::$calls[count(Reports::$calls)-2]['offset']===50,'Pagination must clamp before the database read');
$page=Pages::bookings($pdo,['page'=>-3,'per_page'=>7]);
revenueAssert($page['page']===1 && $page['perPage']===50,'Invalid pagination must retain previous defaults');
$routes=file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
revenueAssert(!str_contains($routes,"[RevenueController::class, 'handle']"),'Revenue routes must point to named actions');
echo "revenue module decomposition tests passed\n";
}
