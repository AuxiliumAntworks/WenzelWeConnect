<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static bool $allowed=true;public static function requirePermission(string $permission):void{if(!self::$allowed||$permission!=='offers.edit')throw new \DomainException('permission');} } }
namespace App\Core { final class Database {public static function pdo():\PDO {return new \PDO('sqlite::memory:');}} }
namespace App\Services {
 final class OfferAddressAiContext {public static int $checks=0; public static int $denyAt=0;public function requireEditable(\PDO $pdo,int $offer,int $block):void{self::$checks++;if(self::$checks===self::$denyAt)throw new \RuntimeException('locked',409);}}
 final class OfferAddressAiService {public const MAX_TEXT_LENGTH=12000;public static int $calls=0;public function extract(string $text):array{self::$calls++;return ['name'=>'Synthetic'];}}
}
namespace {
 require __DIR__.'/../app/Http/Controller/AbstractController.php';require __DIR__.'/../app/Http/Controller/OfferAddressAiController.php';
 function require_login():void{if(empty($GLOBALS['loggedIn']))throw new DomainException('login');}
 function csrf_check():void{if(($_POST['_csrf']??'')!=='fixture')throw new DomainException('csrf');}
 function check(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
 $controller=new \App\Http\Controller\OfferAddressAiController();$_SESSION=[];
 $_POST=['offer_id'=>'10','block_id'=>'20','text'=>'Synthetic','_csrf'=>'fixture'];
 foreach(['login','permission','csrf'] as $guard){$GLOBALS['loggedIn']=$guard!=='login';\App\Auth\Auth::$allowed=$guard!=='permission';$_POST['_csrf']=$guard==='csrf'?'bad':'fixture';try{$controller->extract();throw new Exception('Guard missing');}catch(DomainException $e){check($e->getMessage()===$guard,'Wrong guard');}}
 $_POST['_csrf']='fixture';\App\Auth\Auth::$allowed=true;
 check(json_decode($controller->extract(),true)['ok']===true,'Successful extraction');check(\App\Services\OfferAddressAiContext::$checks===2,'Pre/post authorization');
 $_SESSION['offer_address_ai_attempts']=array_fill(0,5,time());$calls=\App\Services\OfferAddressAiService::$calls;
 check(!json_decode($controller->extract(),true)['ok']&&http_response_code()===429,'Rate limit');check($calls===\App\Services\OfferAddressAiService::$calls,'Rate limit contacted provider');
 $_SESSION=[];\App\Services\OfferAddressAiContext::$denyAt=\App\Services\OfferAddressAiContext::$checks+2;
 check(!json_decode($controller->extract(),true)['ok']&&http_response_code()===409,'Changed access still returned result');
 $_POST['text']=[];check(!json_decode($controller->extract(),true)['ok']&&http_response_code()===422,'Array text accepted');
 echo "Address AI controller: login, permission, CSRF, request shape, rate limit and post-provider recheck passed.\n";
}
