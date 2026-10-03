<?php
declare(strict_types=1);

// Request dispatch regression; database authorization is exercised separately with real MariaDB.
namespace App\Auth {
    final class Auth {
        public static function requireLogin():void {if(!empty($GLOBALS['anonymous']))throw new \DomainException('Login required');}
        public static function requirePermission(string $permission):void { $GLOBALS['required'][]=$permission; }
        public static function isViewAsActive():bool {return false;}
        public static function isImpersonating():bool {return false;}
    }
}
namespace App\Http {
    final class TenantOfferRouteBoundary {public static function enforce(...$args):bool {return true;}}
    final class TenantTenderRouteBoundary {public static function enforce(...$args):bool {return true;}}
}
namespace App\Core {
    final class PageRuntime {public static function markNewStructure():void {}}
    final class Database {public static function pdo():\PDO {return new \PDO('sqlite::memory:');}}
}
namespace App\Tenancy {
    final class OfferReadMode {public static bool $enabled=true; public static function enabled():bool {return self::$enabled;}}
    final class TenantCustomerRelation {public static function context(\PDO $pdo):array {return ['actor'=>11,'tenant'=>7,'workspace'=>'unchanged'];}}
    final class TenantOfferAccess {
        public function __construct(\PDO $pdo){}
        public function offer(...$args):array {throw new \LogicException('Approval bypassed dedicated read service');}
    }
    final class TenantOfferApprovalPageData {
        public function __construct(\PDO $pdo){}
        public function data(int $actor,int $tenant,int $id,string $workspace,string $secret):array {if(!empty($GLOBALS['allow_page']))return ['fixture'=>'full-page'];return (new TenantOfferApprovalReadService(new \PDO('sqlite::memory:')))->data($actor,$tenant,$id);}
    }
    final class TenantOfferApprovalReadService {
        public function __construct(\PDO $pdo){}
        public function data(int $actor,int $tenant,int $id):array {
            $GLOBALS['read_args']=[$actor,$tenant,$id];
            throw new \DomainException('Keine Freigabeleseberechtigung.');
        }
    }
}
namespace App\Http\Controller {
    abstract class AbstractController {protected function render(string $view,array $data):string {$GLOBALS['rendered']=[$view,$data];return 'full-page-render';}}
    final class OfferController {public function approval():void {$GLOBALS['legacy_called']=true;}}
}
namespace {
    function e(string $value):string {return htmlspecialchars($value,ENT_QUOTES,'UTF-8');}
    require __DIR__.'/../app/Http/Controller/TenantOfferOperationController.php';
    $_GET=['id'=>'42']; $_SERVER['REQUEST_METHOD']='GET'; $_SESSION=[];
    $result=(new App\Http\Controller\TenantOfferOperationController())->approval();
    if(http_response_code()!==403 || $result!=='Keine Freigabeleseberechtigung.' || $GLOBALS['read_args']!==[11,7,42] || $_SESSION!==[])throw new RuntimeException('Read denial did not stop before forms or side effects');
    if(!empty($GLOBALS['required']))throw new RuntimeException('Tenant approval read requires legacy edit permission');
    require __DIR__.'/../app/Http/Router.php';
    $router=require __DIR__.'/../app/Http/routes.php';
    $GLOBALS['required']=[];
    ob_start();$handled=$router->dispatch('GET','/system/offers/approval');$body=ob_get_clean();
    if(!$handled || $body!=='Keine Freigabeleseberechtigung.' || $GLOBALS['required']!==[])throw new RuntimeException('GET route still requires edit or bypasses read guard');
    $GLOBALS['anonymous']=true;
    try{$router->dispatch('GET','/system/offers/approval');throw new RuntimeException('Anonymous route allowed');}catch(\DomainException $error){if($error->getMessage()!=='Login required')throw $error;}
    $GLOBALS['anonymous']=false;
    $GLOBALS['allow_page']=true;
    $renderedPage=(new App\Http\Controller\TenantOfferOperationController())->approval();
    if($renderedPage!=='full-page-render' || $GLOBALS['rendered']!==['offers/approval',['fixture'=>'full-page']] || strlen($_SESSION['tenant_permission_form_key']??'')!==64)throw new RuntimeException('Full page not wired or session key missing');
    unset($GLOBALS['allow_page']);
    App\Tenancy\OfferReadMode::$enabled=false;
    unset($GLOBALS['read_args']);
    (new App\Http\Controller\TenantOfferOperationController())->approval();
    if(empty($GLOBALS['legacy_called']) || isset($GLOBALS['read_args']))throw new RuntimeException('Disabled pilot changed legacy dispatch');
    echo "PASS: direct tenant approval read delegates explicit actor/tenant/id, 403 before forms; inactive pilot retains legacy dispatch.\n";
}
