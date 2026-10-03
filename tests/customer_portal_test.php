<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\{CustomerPortalPresentationService as Portal,TenderPublicLinkSession as Grant};
function portalCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE app_tenants(code TEXT,name TEXT,entry_domain TEXT,access_enabled INT);
 INSERT INTO app_tenants VALUES('wenzel','Wenzel Logistics','wenzel.example.invalid',1),('other','Other company','other.example.invalid',1),('disabled','Disabled','off.example.invalid',0);
 CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INT);
 CREATE TABLE design_settings(setting_key TEXT,setting_value TEXT,is_active INT);
 INSERT INTO design_settings VALUES('color_primary','#123456',1),('color_text','</style><script>bad()</script>',1);
 INSERT INTO offer_settings VALUES('customer_portal_footer_website_url','javascript:bad()',1);");
$portal=Portal::forHost($pdo,'wenzel.example.invalid');
portalCheck($portal['logo']==='/asset/portal-logo'&&str_contains($portal['css'],'#123456'),'Central logo/colors missing');
portalCheck(!str_contains($portal['css'],'script')&&$portal['footer']['website_url']==='','Unsafe settings in public output');
foreach(['other.example.invalid','off.example.invalid','unknown.example.invalid','wenzel.example.invalid:1234'] as $host){$other=Portal::forHost($pdo,$host);portalCheck($other['logo']===''&&$other['footer']['website_url']==='','Wenzel branding leaked across host');}
$pdo->exec("INSERT INTO app_tenants VALUES('shared','Shared host','wenzel.example.invalid',1)");
portalCheck(Portal::forHost($pdo,'wenzel.example.invalid')['logo']==='','Ambiguous host selected tenant');
$hash=str_repeat('a',64);$session=['tenant_tender_public_grants'=>['7'=>['token_hash'=>$hash,'until'=>100]]];
portalCheck(Grant::hash($session,7,99)===$hash,'Valid session proof missing');
foreach([[$session,7,100],[$session,8,99],[[],7,99],[['tenant_tender_public_grants'=>['7'=>['token_hash'=>'bad','until'=>100]]],7,99]] as [$value,$link,$now]){
 try{Grant::hash($value,$link,$now);throw new RuntimeException('Invalid session accepted');}catch(DomainException){}
}
$view=new App\Views\ViewRenderer();$_SESSION=[];
foreach(['portal/home','tenancy/tender-public-package'] as $name){
 $html=$view->render($name,['portal'=>$portal,'linkId'=>null]);
 portalCheck(substr_count($html,'<h1')===1,'Heading hierarchy');
 portalCheck(str_contains($html,'/asset/portal-logo')&&str_contains($html,'<footer'),'Branded shell missing');
 portalCheck(!str_contains($html,'/system')&&!str_contains($html,'type="password"'),'Internal UI exposed');
 portalCheck((bool)preg_match('~wc-customer-portal.css\?v=[a-f0-9]{16}~',$html),'Asset version missing');
}
$router=new App\Http\Router();require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach(['GET'=>['/portal','/portal/tender','/portal/tender/download','/tender/package','/tender/package-download'],'POST'=>['/portal/tender/access','/tender/package-access']] as $verb=>$paths)foreach($paths as $path){
 portalCheck($routes[$verb][$path]['access']===App\Http\Router::PUBLIC&&$routes[$verb][$path]['tenantReady'],'Public route policy missing');
}
echo "Customer portal: domain branding, shared/error shell, settings escaping, asset versions, expiring session proof and route compatibility passed.\n";
