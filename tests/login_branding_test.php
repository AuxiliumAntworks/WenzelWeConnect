<?php
declare(strict_types=1);
require __DIR__.'/support/login_branding_fixture.php';
use App\Services\LoginBranding;
$pdo=loginBrandingFixture();
function checkLogin(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$_SERVER=['HTTP_HOST'=>'wemail.global-mind.at','REQUEST_URI'=>'/system/login'];
$_GET=['tenant'=>'9','scope'=>'9'];$_SESSION=['tenant_workspace_id'=>9,'user_id'=>123];
$session=$_SESSION;
checkLogin(str_contains(LoginBranding::assetUrl('main_logo','/fallback'),'?v=login-'),'Versioned login logo');
checkLogin(LoginBranding::settings([])['admin_brand_title']==='Global Mind','Host selects saved branding');
checkLogin(LoginBranding::subtitle()==='Global Mind WeMail','Saved subtitle');
checkLogin(LoginBranding::settings([])['login_brand_subtitle']==='Backend-Zugang','Base inheritance');
checkLogin($_SESSION===$session,'Presentation does not alter identity or workspace');
checkLogin(str_contains(LoginBranding::media($pdo,'main_logo')['contents'],'Global Mind'),'Current saved logo');
checkLogin(LoginBranding::media($pdo,'login_background_image')===null,'Absent media has no Wenzel fallback');
try{LoginBranding::media($pdo,'pdf_letterhead');throw new RuntimeException('Private media accepted');}catch(DomainException){}
foreach(['wemail.global-mind.at','WEMAIL.GLOBAL-MIND.AT:443','wemail.global-mind.at.'] as $host) checkLogin(LoginBranding::applies(['HTTP_HOST'=>$host]),'Exact host accepted');
foreach(['evil.test','wemail.global-mind.at.evil.test','wemail.global-mind.at:8088',"wemail.global-mind.at\n",'weconnect.global-mind.at','weconnect.wenzel-logistics.com'] as $host) {
 $_SERVER['HTTP_HOST']=$host;$_SERVER['HTTP_X_FORWARDED_HOST']='wemail.global-mind.at';
 checkLogin(!LoginBranding::applies($_SERVER),'Unapproved host rejected');
 checkLogin(LoginBranding::settings(['sentinel'=>'unchanged'])===['sentinel'=>'unchanged'],'Other hosts unchanged');
}
$_SERVER['HTTP_HOST']='wemail.global-mind.at';$_SERVER['REQUEST_URI']='/mail';
checkLogin(LoginBranding::settings(['sentinel'=>'unchanged'])===['sentinel'=>'unchanged'],'Operative workspace unchanged');
$_SERVER['REQUEST_URI']='/system/login';
$pdo->exec('PRAGMA query_only=ON');
$settings=App\Admin\Layout::settings();checkLogin($settings['admin_brand_title']==='Global Mind','Actual Layout integration, read only');
ob_start();App\Admin\Layout::authBrand();$html=ob_get_clean();
checkLogin(str_contains($html,'alt="Global Mind"')&&!str_contains($html,'Wenzel'),'Actual brand markup');
$pdo->exec('PRAGMA query_only=OFF');
$pdo->exec("UPDATE tenant_design_parameter_assets SET contents='tampered'");
try{LoginBranding::media($pdo,'main_logo');throw new RuntimeException('Corrupt asset accepted');}catch(DomainException){}
$pdo->exec('DELETE FROM app_tenants WHERE id=7');
checkLogin(LoginBranding::settings([])['admin_brand_title']==='Global Mind','Neutral unavailable profile');
$_SERVER['HTTP_HOST']='weconnect.wenzel-logistics.com';checkLogin(LoginBranding::subtitle()==='Wenzel Angebots- und Kalkulationstool','Wenzel copy preserved');
echo "Login branding: host isolation, profile inheritance, public media, read-only rendering and Wenzel compatibility passed.\n";
