<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
require dirname(__DIR__).'/app/Helpers/helpers.php';
use App\Services\{CustomerPortalPresentationService as Portal,TenderPublicLinkSession as Grant};
function portalCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
// GM-5 (29.11.2026, Nutzerentscheidung): every tenant shows its tenant design by rule V5 (base + own values; logo and footer
// links only from own values), as on the public offer page. Unsafe values never reach the public output.
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"/>';$sha=hash('sha256',$svg);
$pdo->exec("CREATE TABLE app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INT);
 INSERT INTO app_tenants VALUES(1,'wenzel','Wenzel Logistics','wenzel.example.invalid',1),(2,'other','Other company','other.example.invalid',1),(3,'disabled','Disabled','off.example.invalid',0),(4,'plain','Plain GmbH','plain.example.invalid',1);
 CREATE TABLE offer_settings(setting_key TEXT,setting_value TEXT,is_active INT);
 CREATE TABLE design_settings(setting_key TEXT,setting_value TEXT,is_active INT);
 CREATE TABLE tenant_design_parameter_profiles(scope_id INTEGER PRIMARY KEY,values_json TEXT);
 CREATE TABLE tenant_design_parameter_assets(sha256 TEXT,mime_type TEXT,file_name TEXT,contents BLOB,created_at TEXT);");
$pdo->prepare('INSERT INTO tenant_design_parameter_assets VALUES(?,?,?,?,NULL)')->execute([$sha,'image/svg+xml','logo.svg',$svg]);
$profile=$pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?)');
$profile->execute([0,json_encode(['color_primary'=>'#82bc21','customer_portal_footer_text'=>'Basis','customer_portal_footer_website_url'=>'https://base.example.invalid','customer_portal_logo_height'=>'50','asset:main_logo'=>$sha])]);
$profile->execute([1,json_encode(['color_primary'=>'#123456','color_text'=>'</style><script>bad()</script>','customer_portal_footer_label'=>'Wenzel Logistics','customer_portal_footer_website_url'=>'javascript:bad()','customer_portal_footer_imprint_url'=>'https://wenzel.example.invalid/impressum','asset:main_logo_dark'=>$sha])]);
$profile->execute([2,json_encode(['color_primary'=>'#abcdef'])]);
$portal=Portal::forHost($pdo,'wenzel.example.invalid');
portalCheck(str_starts_with($portal['logo'],'data:image/svg+xml;base64,')&&str_contains($portal['css'],'#123456')&&str_contains($portal['css'],'--wc-portal-logo-height:50px'),'Tenant logo/colors missing: '.json_encode($portal));
portalCheck(!str_contains($portal['css'],'script')&&$portal['footer']['website_url']===''&&$portal['footer']['imprint_url']==='https://wenzel.example.invalid/impressum','Unsafe settings in public output');
$other=Portal::forHost($pdo,'other.example.invalid');
portalCheck($other['logo']===''&&str_contains($other['css'],'#abcdef')&&$other['footer']['label']==='Other company'&&$other['footer']['website_url']===''&&$other['footer']['text']==='','Further tenant: own colours, its name, no inherited logo/links/text (V5): '.json_encode($other));
foreach(['off.example.invalid','unknown.example.invalid','wenzel.example.invalid:1234'] as $host){$none=Portal::forHost($pdo,$host);portalCheck($none['logo']===''&&$none['css']===''&&$none['footer']['website_url']==='','Branding leaked across host '.$host);}
portalCheck(Portal::forHost($pdo,'plain.example.invalid')['logo']==='','Tenant without own logo shows none');
$pdo->exec("INSERT INTO app_tenants(id,code,name,entry_domain,access_enabled) VALUES(5,'shared','Shared host','wenzel.example.invalid',1)");
portalCheck(Portal::forHost($pdo,'wenzel.example.invalid')['logo']==='','Ambiguous host selected tenant');
$pdo->exec("DELETE FROM app_tenants WHERE id=5");
$hash=str_repeat('a',64);$session=['tenant_tender_public_grants'=>['7'=>['token_hash'=>$hash,'until'=>100]]];
portalCheck(Grant::hash($session,7,99)===$hash,'Valid session proof missing');
foreach([[$session,7,100],[$session,8,99],[[],7,99],[['tenant_tender_public_grants'=>['7'=>['token_hash'=>'bad','until'=>100]]],7,99]] as [$value,$link,$now]){
 try{Grant::hash($value,$link,$now);throw new RuntimeException('Invalid session accepted');}catch(DomainException){}
}
$view=new App\Views\ViewRenderer();$_SESSION=[];
foreach(['portal/home','tenancy/tender-public-package'] as $name){
 $html=$view->render($name,['portal'=>$portal,'linkId'=>null]);
 portalCheck(substr_count($html,'<h1')===1,'Heading hierarchy');
 portalCheck(str_contains($html,'src="data:image/svg+xml;base64,')&&str_contains($html,'<footer'),'Branded shell missing');
 portalCheck(!str_contains($html,'/system')&&!str_contains($html,'type="password"'),'Internal UI exposed');
 portalCheck((bool)preg_match('~wc-customer-portal.css\?v=[a-f0-9]{16}~',$html),'Asset version missing');
}
$router=new App\Http\Router();require dirname(__DIR__).'/app/Http/routes.php';
$routes=(new ReflectionProperty($router,'routes'))->getValue($router);
foreach(['GET'=>['/portal','/portal/tender','/portal/tender/download','/tender/package','/tender/package-download'],'POST'=>['/portal/tender/access','/tender/package-access']] as $verb=>$paths)foreach($paths as $path){
 portalCheck($routes[$verb][$path]['access']===App\Http\Router::PUBLIC&&$routes[$verb][$path]['tenantReady'],'Public route policy missing');
}
echo "Customer portal: domain branding, shared/error shell, settings escaping, asset versions, expiring session proof and route compatibility passed.\n";
