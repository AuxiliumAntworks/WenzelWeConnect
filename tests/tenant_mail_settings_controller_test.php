<?php
declare(strict_types=1);
namespace App\Http { final class OfferModuleAccess {public static function requireReady():void{}} }
namespace App\Auth { final class Auth { public static bool $view=false; public static function requireLogin():void{} public static function requirePermission(string $p):void{} public static function user():array{return ['id'=>7,'email'=>'actor@example.test'];} public static function isViewAsActive():bool{return self::$view;} public static function isImpersonating():bool{return false;} } }
namespace App\Core { final class Database { public static function pdo():\PDO {return new class extends \PDO {public function __construct(){}};} } }
namespace App\Services {
 final class TenantMailHeaderLogoService {public function __construct(\PDO $pdo){} public function ready():bool{return true;} public function choices(int $actor,int $tenant):array{return [];} }
 final class TenantMailConfiguration { const DEFAULTS=['offer_mail_signature_text'=>'']; }
 final class TenantMailConfigurationAdministration {
  public static array $writes=[];public static bool $conflict=false;
  public function __construct(\PDO $pdo){} public function contexts(int $actor):array{return [['id'=>0,'name'=>'Grundwert'],['id'=>11,'name'=>'One'],['id'=>22,'name'=>'Two']];}
  public function load(int $actor,int $tenant):array{return ['revision'=>3,'base_revision'=>2,'profile_revision'=>'5','values'=>['offer_mail_signature_text'=>'stored','offer_mail_transport'=>'disabled','offer_mail_smtp_host'=>'','offer_mail_smtp_port'=>'587','offer_mail_smtp_encryption'=>'tls','offer_mail_reply_to_mode'=>'empty'],'own'=>[],'base'=>[],'credentials'=>true];}
  public function save(int $actor,int $tenant,int $expected,int $baseExpected,string $profileExpected,array $input):void{if(self::$conflict)throw new \App\Tenancy\PermissionConflict('Changed');self::$writes[]=func_get_args();}
 }
 final class TenantMailTemplateStore {public static function within(\PDO $p,int $t,callable $cb):mixed{return $cb();}}
 final class MailSignatureService {public static function html(...$args):string{return 'signature';}}
 final class SystemMailTemplateService {public static function html(...$args):string{return 'preview';}}
 final class OfferReminderDiagnosticService {public static function rows(...$args):array{return [];}}
 final class TenantMailSettingsActions {public function __construct(\PDO $p){}public function recent(...$args):array{return [];} }
}
namespace App\Tenancy { final class TenantM365Connection {public function __construct(\PDO $p){}public function redirectUri(int $t):string{return 'https://example.test/callback';}} }
namespace App\Http\Controller {
 class TestRedirect extends \RuntimeException {}
 class AbstractController {public static array $rendered=[];protected function redirect(string $url,int $status=302):never{throw new TestRedirect($url);}protected function render(string $view,array $vars=[]):string{self::$rendered=$vars;return 'rendered';}}
}
namespace {
spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
function e(mixed $s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function csrf_check():void{if(($_POST['_csrf']??'')!=='synthetic')throw new DomainException('CSRF');}
function check(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
$_SESSION=['tenant_permission_form_key'=>'synthetic-secret'];$_SERVER=['REQUEST_METHOD'=>'POST'];
$controller=new App\Http\Controller\TenantMailSettingsController();
$sign=static fn(int $tenant,array $extra=[])=>App\Tenancy\PermissionFormContext::sign(array_replace(['actor'=>7,'tenant'=>$tenant,'type'=>'mail_configuration','expected'=>3,'base_expected'=>2,'profile_expected'=>'5'],$extra),'synthetic-secret');
$input=['_csrf'=>'synthetic','offer_mail_signature_text'=>'Unsaved typed content','sources'=>['offer_mail_signature_text'=>'own']];
$_GET=['tenant'=>'22'];$_POST=$input+$sign(22);
try{$controller->index();throw new RuntimeException('Missing redirect');}catch(App\Http\Controller\TestRedirect $e){check(str_contains($e->getMessage(),'tenant=22'),'Redirect stays in target tenant');}
check(App\Services\TenantMailConfigurationAdministration::$writes[0][1]===22,'Write follows signed target');
App\Services\TenantMailConfigurationAdministration::$writes=[];
foreach(['wrong_tenant','tampered_signature','legacy_form','view_as','stale_version'] as $case){
 $_GET=['tenant'=>'22'];$_POST=$input+$sign(22);App\Auth\Auth::$view=false;App\Services\TenantMailConfigurationAdministration::$conflict=false;
 if($case==='wrong_tenant')$_POST=array_replace($_POST,$sign(11));
 if($case==='tampered_signature')$_POST['signature']='invalid';
 if($case==='legacy_form')unset($_POST['context'],$_POST['signature']);
 if($case==='view_as')App\Auth\Auth::$view=true;
 if($case==='stale_version')App\Services\TenantMailConfigurationAdministration::$conflict=true;
 check($controller->index()==='rendered','Rejected form remains rendered: '.$case);
 check(App\Http\Controller\AbstractController::$rendered['panel']['values']['offer_mail_signature_text']==='Unsaved typed content','Input kept: '.$case);
 check(!App\Services\TenantMailConfigurationAdministration::$writes,'Rejected form wrote nothing: '.$case);
}
App\Auth\Auth::$view=false;$_POST=$sign(22);try{$controller->index();throw new RuntimeException('CSRF accepted');}catch(DomainException $e){check($e->getMessage()==='CSRF','CSRF rejection');}
echo "Mail settings controller: signed target, CSRF, tampering, legacy forms, view-as, stale versions and retained input passed.\n";
}
