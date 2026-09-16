<?php
declare(strict_types=1);
namespace App\Auth {
    final class Auth {
        public static bool $loggedIn=true;
        public static bool $allowed=false;
        public static array $permissions=[];
        public static function requireLogin(): void {if(!self::$loggedIn)throw new \RuntimeException('login-required');}
        public static function requirePermission(string $permission): void {self::$permissions[]=$permission;if(!self::$allowed)throw new \RuntimeException('permission-required');}
        public static function user(): array {return ['id'=>7];}
    }
}
namespace {
require __DIR__.'/support/mail_communication_bootstrap.php';
use App\Auth\Auth;
use App\Http\Controller\{OfferMailController,OfferController,SignatureSettingsController,UserSignatureController};
function require_login(): void {Auth::requireLogin();}
require_once __DIR__.'/support/offer_module_access_stub.php';
function require_offers_ready(): void {}
function csrf_check(): void {throw new RuntimeException('csrf-required');}
function current_user_id(): int {return 7;}
$database=new ReflectionProperty(App\Core\Database::class,'pdo');$database->setValue(null,null);
foreach(['pdf','link','internal'] as $mode){
    Auth::$permissions=[];
    mailThrows(fn()=>(new OfferMailController())->send($mode),'permission-required');
    mailSame(['offers.mail'],Auth::$permissions,'All mail modes check permission');
    mailSame(null,$database->getValue(),'Denied mail request does not connect to database');
}
foreach(['approval','statusUpdate','approvalRequest','approvalApprove','approvalReject'] as $method){
    Auth::$permissions=[];mailThrows(fn()=>(new OfferController())->$method(),'permission-required');
    mailSame(['offers.edit'],Auth::$permissions,'Approval/status action checks permission');
}
Auth::$permissions=[];mailThrows(fn()=>(new SignatureSettingsController())->index(),'permission-required');mailSame(['settings.signatures'],Auth::$permissions,'Signature settings permission');
Auth::$loggedIn=false;mailThrows(fn()=>(new UserSignatureController())->index(),'login-required');mailSame(null,$database->getValue(),'Anonymous signature request does not connect to database');
Auth::$loggedIn=true;Auth::$allowed=true;
$pdo=mailFixture();$pdo->queries=[];
$_SERVER['REQUEST_METHOD']='POST';$_POST=['offer_id'=>21];$_GET=[];
mailThrows(fn()=>(new OfferMailController())->send('pdf'),'csrf-required');mailSame([],$pdo->queries,'Mail CSRF rejection precedes page queries and sending');
mailThrows(fn()=>(new OfferController())->approvalRequest(),'csrf-required');mailSame([],$pdo->queries,'Approval CSRF rejection precedes mutations');
mailThrows(fn()=>(new OfferController())->statusUpdate(),'csrf-required');mailSame([],$pdo->queries,'Status CSRF rejection precedes mutations');
echo "offer communication HTTP access test passed\n";
}
