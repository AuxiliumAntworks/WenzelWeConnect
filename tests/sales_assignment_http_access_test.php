<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $loggedIn=true;
        public static bool $allowed=false;
        public static bool $superadmin=false;
        public static bool $sysadmin=false;
        public static array $permissions=[];
        public static array $grants=[];
        public static function requireLogin(): void {if(!self::$loggedIn)throw new \RuntimeException('login-required');}
        public static function requirePermission(string $permission): void {self::$permissions[]=$permission;if(!self::$allowed)throw new \RuntimeException('permission-required');}
        public static function isSuperadmin(): bool {return self::$superadmin;}
        public static function isSysadmin(?int $userId=null): bool {return self::$sysadmin;}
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
function current_user_id(): int {return (int)($_SESSION['user_id']??0);}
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
mailSame('Zugriff verweigert.',$controller->userSettings(),'Ordinary user manager cannot forge per-user configuration.');
mailSame(null,$database->getValue(),'Denied settings must not connect to database.');
$_GET=['entity_type'=>'users'];mailSame('Ungültiger Bezug.',$controller->request(),'Unknown target rejected before SQL');
Auth::$loggedIn=false;
foreach(['request','settings','review','userSettings'] as $method)mailThrows(fn()=>$controller->$method(),'login-required');
Auth::$loggedIn=true;Auth::$allowed=true;Auth::$superadmin=true;
$pdo=mailFixture();
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY,name TEXT,email TEXT,status TEXT)');
require __DIR__.'/support/tenant_administration_global_roles.php';
$pdo->exec("INSERT INTO users VALUES (7,'Superadmin','super@example.test','active'),(8,'Definierter Benutzer','user@example.test','active')");
App\Services\SalesAssignmentSettingsService::save($pdo,[8],8,7,true);
$_SESSION=['user_id'=>7];Auth::$grants=['sales.assignments.edit'];
mailSame(false,Policy::canManage(),'Neither Superadmin nor the old role permission grants assignment rights.');
mailSame('Zugriff verweigert.',$controller->review(),'Superadmin without explicit selection cannot review.');
Auth::$sysadmin=true;
mailSame(true,Policy::canManage(),'Sysadmin must not require explicit selection.');
$_SESSION=[];
mailSame(false,Policy::canManage(),'Missing session must not grant assignment rights.');
Auth::$sysadmin=false;
$_SESSION['user_id']=8;Auth::$superadmin=false;
mailSame(true,Policy::canManage(),'Defined ordinary user has assignment rights.');
mailSame('Zugriff verweigert.',$controller->settings(),'Defined user cannot configure.');
Auth::$superadmin=true;$pdo->queries=[];
$_SERVER['REQUEST_METHOD']='POST';$_GET=[];
foreach(['customer','offer'] as $type){
    $_POST=['entity_type'=>$type,'entity_id'=>1,'contact_id'=>12,'reason'=>'Manipuliert'];
    mailThrows(fn()=>$controller->request(),'csrf-required');
    mailSame([],$pdo->queries,'CSRF rejection must precede request writes and notifications.');
}
mailThrows(fn()=>$controller->userSettings(),'csrf-required');
mailSame([],$pdo->queries,'User settings CSRF rejection precedes any SQL.');
foreach(['settings','approve','reject'] as $action){
    $_POST=['action'=>$action,'request_id'=>1,'recipient_id'=>8];
    mailThrows(fn()=>$controller->settings(),'csrf-required');
    mailSame([],$pdo->queries,'CSRF rejection must precede settings and decisions.');
}
Auth::$superadmin=false;
$_POST=['action'=>'approve','request_id'=>1];$pdo->queries=[];
mailThrows(fn()=>$controller->review(),'csrf-required');
foreach($pdo->queries as $query)mailCheck(!preg_match('/^(INSERT|UPDATE|DELETE|CREATE)/i',$query),'Review CSRF must precede all writes.');
$pdo->exec("UPDATE users SET status='inactive' WHERE id=8");
mailSame(false,Policy::canManage(),'Inactive selected user must lose access immediately.');
mailSame('Zugriff verweigert.',$controller->review(),'Inactive selected user cannot decide.');
echo "sales assignment HTTP access test passed\n";
}
