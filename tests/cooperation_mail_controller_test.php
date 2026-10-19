<?php
declare(strict_types=1);
namespace App\Auth {final class Auth {public static function requireLogin():void{} public static function requirePermission(string $p):void{if($p!=='offers.mail')throw new \RuntimeException('Wrong permission');}public static function user():array{return ['id'=>7];}}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void{}}}
namespace App\Core {final class Database {public static function pdo():\PDO{return new \PDO('sqlite::memory:');}}}
namespace App\Services {
 final class CooperationMailAccess {public function __construct(\PDO $p){}public function load(int $actor,int $offer,int $agreement):array{if($offer!==12||$agreement!==4)throw new \DomainException('Not available');return ['tenant'=>11,'workspace'=>'legacy','fingerprint'=>'hash','offer'=>['customer_email'=>'recipient@example.invalid'],'user'=>['id'=>7]];}}
 final class CooperationMailService {public static int $sends=0;public static string $failure='';public function __construct(\PDO $p){}public function ready():bool{return true;}public function history(array $d):array{return [];}public function send(int $actor,int $offer,int $agreement,array $binding,array $input):string{if(self::$failure==='input')throw new \InvalidArgumentException('Invalid input');self::$sends++;return 'sent';}}
 final class CooperationMailSender {public static bool $fail=false;public function __construct(\PDO $p){}public function options(array $d):array{if(self::$fail)throw new \RuntimeException('Synthetic preparation failure');return [];}public function selection(array $d,array $o):?array{return null;}}
 final class CooperationMailTemplateService {public static function defaults(\PDO $p,array $d):array{return ['subject'=>'Default','body'=>'Default body'];}}
 final class TenantMailTemplateStore {public static function within(\PDO $p,int $t,callable $f):mixed{return $f();}}
 final class MailSenderService {public static function replyTo(array $u):string{return 'reply@example.invalid';}}
}
namespace App\Views {final class ViewRenderer {public function render(string $view,array $data):string{return json_encode($data,JSON_THROW_ON_ERROR);}}}
namespace {
 require dirname(__DIR__).'/app/bootstrap.php';
 function csrf_check():void{if(($_POST['_csrf']??'')!=='synthetic-csrf')throw new RuntimeException('CSRF');}
 function assertCoop(bool $ok,string $what):void{if(!$ok)throw new RuntimeException($what);}
 $_SESSION=[];$_GET=['offer_id'=>'12','agreement_id'=>'4'];$_SERVER['REQUEST_METHOD']='GET';
 $controller=new App\Http\Controller\CooperationMailController();
 $get=json_decode($controller->send(),true);$fields=$get['fields'];assertCoop($get['values']['body']==='Default body','Saved proposal');
 $_SERVER['REQUEST_METHOD']='POST';$_POST=$fields+['offer_id'=>'12','agreement_id'=>'4','_csrf'=>'synthetic-csrf','subject'=>'Typed subject','body'=>'Typed body','to_email'=>'recipient@example.invalid'];
 $sent=json_decode($controller->send(),true);assertCoop($sent['result']==='sent'&&$sent['blocked']&&App\Services\CooperationMailService::$sends===1,'Explicit send');
 $_POST['signature']='tampered';$bad=json_decode($controller->send(),true);assertCoop(http_response_code()===409&&$bad['blocked']&&$bad['values']['body']==='Typed body'&&App\Services\CooperationMailService::$sends===1,'Tamper fails without losing input');
 $_POST['signature']=$fields['signature'];App\Services\CooperationMailService::$failure='input';$invalid=json_decode($controller->send(),true);assertCoop(http_response_code()===422&&!$invalid['blocked']&&$invalid['fields']===$fields&&$invalid['values']['body']==='Typed body','Correctable validation retains signed context and body');
 App\Services\CooperationMailSender::$fail=true;$failed=json_decode($controller->send(),true);assertCoop(http_response_code()===503&&$failed['blocked']&&$failed['fields']===$fields&&$failed['values']['subject']==='Typed subject'&&$failed['values']['body']==='Typed body','Early setup failure retains input');
 $_POST['_csrf']='wrong';try{$controller->send();throw new LogicException('CSRF not checked');}catch(RuntimeException $e){assertCoop($e->getMessage()==='CSRF','CSRF failure');}
 assertCoop(App\Services\CooperationMailService::$sends===1,'No extra side effects');
 $router=require dirname(__DIR__).'/app/Http/routes.php';
 $routes=(new ReflectionProperty($router,'routes'))->getValue($router);
 foreach(['GET','POST'] as $method){$route=$routes[$method]['/system/offers/cooperation-mail'];assertCoop($route['handler']===[App\Http\Controller\CooperationMailController::class,'send']&&$route['access']==='offers.mail','Declarative controller and permission');}
 echo "Cooperation controller: GET, explicit POST, permission, CSRF, signed context, tampering, validation and setup-error input preservation passed.\n";
}
