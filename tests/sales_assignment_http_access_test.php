<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $loggedIn=true;
        public static bool $allowed=false;
        public static bool $superadmin=false;
        public static array $permissions=[];
        public static array $grants=[];
        public static function requireLogin(): void {if(!self::$loggedIn)throw new \RuntimeException('login-required');}
        public static function requirePermission(string $permission): void {self::$permissions[]=$permission;if(!self::$allowed)throw new \RuntimeException('permission-required');}
        public static function isSuperadmin(): bool {return self::$superadmin;}
        public static function can(string $permission): bool {return in_array($permission,self::$grants,true);}
    }
}
namespace {
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Auth\Auth;
use App\Http\Controller\SalesAssignmentController;
use App\Services\SalesAssignmentPolicy as Policy;
function require_login(): void {Auth::requireLogin();}
function csrf_check(): void {throw new RuntimeException('csrf-required');}
function current_user_id(): int {return 7;}
foreach([[],['customers.edit','offers.edit'],['admin'],['sales_internal']] as $grants){
    Auth::$grants=$grants;mailSame(false,Policy::canManage(),'General edit/admin/Innendienst privileges must not grant sales changes.');
}
Auth::$grants=[Policy::PERMISSION];mailSame(true,Policy::canManage(),'Explicit sales permission grants changes.');
Auth::$grants=[];Auth::$superadmin=true;mailSame(true,Policy::canManage(),'Superadmin must retain assignment rights.');Auth::$superadmin=false;
$database=new ReflectionProperty(App\Core\Database::class,'pdo');$database->setValue(null,null);
$controller=new SalesAssignmentController();
$_POST=[];
foreach(['customer'=>'customers.edit','offer'=>'offers.edit'] as $type=>$permission){
    $_GET=['entity_type'=>$type,'entity_id'=>1];Auth::$permissions=[];
    mailThrows(fn()=>$controller->request(),'permission-required');
    mailSame([$permission],Auth::$permissions,'Request permission must match the target type.');
    mailSame(null,$database->getValue(),'Denied request must not connect to database.');
}
mailSame('Zugriff verweigert.',$controller->settings(),'Non-Superadmin must not manage recipient or approve.');
mailSame(403,http_response_code(),'Settings deny status');
mailSame(null,$database->getValue(),'Denied settings must not connect to database.');
$_GET=['entity_type'=>'users'];mailSame('Ungültiger Bezug.',$controller->request(),'Unknown target rejected before SQL');
Auth::$loggedIn=false;
foreach(['request','settings'] as $method)mailThrows(fn()=>$controller->$method(),'login-required');
Auth::$loggedIn=true;Auth::$allowed=true;Auth::$superadmin=true;
$pdo=mailFixture();$pdo->queries=[];
$_SERVER['REQUEST_METHOD']='POST';$_GET=[];
foreach(['customer','offer'] as $type){
    $_POST=['entity_type'=>$type,'entity_id'=>1,'contact_id'=>12,'reason'=>'Manipuliert'];
    mailThrows(fn()=>$controller->request(),'csrf-required');
    mailSame([],$pdo->queries,'CSRF rejection must precede request writes and notifications.');
}
foreach(['settings','approve','reject'] as $action){
    $_POST=['action'=>$action,'request_id'=>1,'superadmin_id'=>7];
    mailThrows(fn()=>$controller->settings(),'csrf-required');
    mailSame([],$pdo->queries,'CSRF rejection must precede settings and decisions.');
}
echo "sales assignment HTTP access test passed\n";
}
