<?php
declare(strict_types=1);
require __DIR__.'/offer_communication_bootstrap.php';
function alert_saved(): void {}
function page_start(string $title,string $subtitle): void {
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Signaturprüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '<script src="/assets/admin/editor-variables.js"></script></head><body class="wc-design-system"><main class="uk-container"><h1>'.e($title).'</h1>';
}
function page_end(): void {echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}
$pdo=communicationFixture();
$isSuperadmin=true;$defs=App\Services\SignatureFieldService::definitions();$rules=$defs;$stored=[];$adError='';$adLoadedAt='';$adValues=[];
$values=App\Services\UserSignatureService::effectiveValues($pdo,7);
$values['phone']='+43 316 000 123-45';$values['mobile']='+43 664 000 1234';$values['name']='Dr. Maximilian Muster mit langem Nachnamen';$values['logo_url']='';
if(isset($_GET['empty'])){$values['phone']='';$values['mobile']='';}
$template='<p>{name}</p><p>Telefon: {user.phone}</p><p>Mobil: {user.mobile}</p>';
if(isset($_GET['cl'])){$values['mobile']='';$template='<p>{name}</p><p>Telefon: {user.phone.cl}</p><p>Mobil: {user.mobile.cl}</p><p>Ende</p>';}
$values['website']='www.example.test';$values['url']='https://www.example.test/path?a=1&b=2';
$template='<p><a href="{company.url}">{company.website}</a></p><p><a href="tel:{user.mobile}">{user.mobile}</a></p>';
$html=App\Views\UserSignatureRenderer::html($values,$template);$plain=App\Views\UserSignatureRenderer::plain($values);
if(($_GET['view']??'')==='newsletter'){
 $campaign=null;$lists=[];$templates=[];$images=[];$senderUser=['name'=>$values['name'],'email'=>$values['email'],'signature_values'=>$values];$senderContacts=[];$designs=[];$previewHtml='';$systemSenderName='Test';$systemSenderEmail='test@example.invalid';$campaignPreset=['blocks'=>[['type'=>'signature','text'=>'<p>{user.phone} / {user.mobile}</p>','url'=>'']]];
 $campaignPreset['blocks'][0]['text']=$template;
 require dirname(__DIR__,2).'/app/Views/newsletters/campaign-edit.php';
}elseif(($_GET['view']??'')==='newsletter-template'){
 $template=['id'=>1,'name'=>'Synthetische Vorlage','subject'=>'Test','blocks'=>[['type'=>'signature','text'=>$template,'url'=>'']]];$images=[];$isNew=false;
 require dirname(__DIR__,2).'/app/Views/newsletters/template-edit.php';
}elseif(($_GET['view']??'')==='settings'){
 $preview=$html;$logoOptions=[];$selectedLogoChoice='__custom__';$selectedLogoUrl='';$pending=[];
 require dirname(__DIR__,2).'/app/Views/settings/signatures.php';
}else{require dirname(__DIR__,2).'/app/Views/users/signature.php';}
