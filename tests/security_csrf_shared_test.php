<?php
require __DIR__.'/../app/bootstrap.php';
use App\Security\Csrf;
$assert=static function(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);};
$session=[];$token=Csrf::token($session);$assert(strlen($token)===64 && Csrf::token($session)===$token,'Stable session token');
$server=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/system/login/'];
foreach(['/system/login/','/system/login/password/','/system/2fa/','/system/device-verify/','/system/device-register/','/anfrage','/system/%6cogin/','/system/LOGIN/','/system//login/','/system/offers/../login/','/system/%2elogin/../login/'] as $path){
 $s=$server;$s['REQUEST_URI']=$path;
 $assert(!Csrf::valid([],[],$s),'Empty tokens rejected on '.$path);
 $assert(Csrf::valid($session,['_csrf'=>$token],$s),'Form token accepted on '.$path);
 $assert(!Csrf::valid($session,['_csrf'=>[]],$s),'Array token rejected');
 $assert(!Csrf::valid($session,['_csrf'=>'bad'],$s),'Mismatch rejected');
}
$assert(Csrf::valid($session,[],$server+['HTTP_X_CSRF_TOKEN'=>$token]),'Header fallback');
$assert(Csrf::valid($session,[],$server+['CONTENT_TYPE'=>'application/json; charset=utf-8'],json_encode(['csrf'=>$token])),'WebAuthn JSON fallback');
$assert(!Csrf::valid($session,[],$server+['CONTENT_TYPE'=>'application/json'],'{"csrf":[]}'),'Invalid JSON token');
$expired=['REQUEST_METHOD'=>'POST','REQUEST_URI'=>'/system/offers/edit'];
$assert(Csrf::valid([],['_csrf'=>'old'],$expired),'Expired protected admin request reaches login guard');
$assert(!Csrf::valid(['user_id'=>7],[],$expired),'Logged-in empty token is rejected');
$assert(!Csrf::valid(['pre_2fa_user_id'=>7],[],$expired),'Partial authentication cannot bypass token check');
$assert(!Csrf::valid(['pre_device_user_id'=>7],[],$expired),'Device challenge cannot bypass token check');
$assert(!Csrf::valid([],[],$expired+['SCRIPT_NAME'=>'/system/login/index.php']),'Physical login script cannot use expired-session exception through a rewritten URI');
$direct=file_get_contents(__DIR__.'/../public/admin/_direct_bootstrap.php');
$assert(str_contains($direct,'function direct_verify_csrf(): void { verify_csrf(); }') && !str_contains($direct,'hash_equals'),'Direct endpoint uses shared verifier');
echo "shared CSRF tests passed\n";
