<?php
// „Logo für Mail – dunkler Balken“ (Nutzerauftrag 09.11.2026): eigenes Designmedium, öffentlich nur als Mail-Logo,
// automatisch im dunklen Mailkopf, wenn keine Logo-URL für den Mailkopf eingetragen ist.
use App\Services\{TenantMailLogoService as MailLogo,SystemMailTemplateService as SystemMail,TenantMailTemplateStore as MailStore,MailLogoService};
use App\Tenancy\{TenantDesignParameterAssets as Media,TenantDesignParameterCatalog as Catalog};

check(in_array('main_logo_mail_dark',Catalog::FILES,true)&&isset(Catalog::fields()['asset:main_logo_mail_dark']),'Dark mail bar logo registered as design medium');
rejected(fn()=>(new Media($pdo,22))->store('main_logo_mail_dark','<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>','dark.svg'),DomainException::class);
$dark=(new Media($pdo,22))->store('main_logo_mail_dark',$png.'dark22','dark22.png');
$profile22=json_decode((string)$pdo->query('SELECT values_json FROM tenant_design_parameter_profiles WHERE scope_id=22')->fetchColumn(),true);
$pdo->prepare('UPDATE tenant_design_parameter_profiles SET values_json=? WHERE scope_id=22')->execute([json_encode(['asset:main_logo_mail_dark'=>$dark]+$profile22)]);

$expected=MailLogoService::url().'?'.http_build_query(['tenant'=>22,'variant'=>'dark','v'=>$dark]);
check(MailLogo::darkBarUrl($pdo,22)===$expected,'Dark bar URL for own tenant logo');
check(MailLogo::darkBarUrl($pdo,11)===''&&MailLogo::darkBarUrl($pdo,0)==='','No dark bar URL without own logo or tenant');
check(MailLogo::asset($pdo,22,'dark')['contents']===$png.'dark22','Public dark variant serves pinned tenant bytes');
check(MailLogo::asset($pdo,11,'dark')===null,'Other tenant cannot serve the dark logo');
check(MailLogo::asset($pdo,22,'main_logo')===null&&MailLogo::asset($pdo,22,'bogus')===null,'Only mail logo variants are public');
check((MailLogo::asset($pdo,22)['sha256']??'')!==$dark,'Default mail logo variant never exposes the dark logo');
check(str_contains(json_encode(array_column((new App\Services\TenantMailHeaderLogoService($pdo))->choices(2,22),'label'),JSON_UNESCAPED_UNICODE),'Logo für Mail – dunkler Balken – dark22.png'),'Dark logo suggested for the mail header');

$database=new ReflectionProperty(App\Core\Database::class,'pdo');$previousPdo=$database->getValue();$database->setValue(null,$pdo);
try{
    [$p,$in]=$make(1,22);$in['system_mail_template_logo_url']='';$configuration->save(1,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
    check(MailStore::within($pdo,22,fn()=>SystemMail::logoUrl())===$expected,'Empty header URL uses the dark bar logo automatically');
    check(str_contains(MailStore::within($pdo,22,fn()=>SystemMail::html('Test','<p>x</p>')),'src="'.e($expected).'"'),'Rendered system mail shows the dark bar logo');
    check(!str_contains(MailStore::within($pdo,11,fn()=>SystemMail::logoUrl()),'tenant=22'),'Other tenant mail never uses the dark logo of tenant 22');
    [$p,$in]=$make(1,22);$in['system_mail_template_logo_url']='https://example.test/own-header.png';$configuration->save(1,22,$p['revision'],$p['base_revision'],$p['profile_revision'],$in);
    check(MailStore::within($pdo,22,fn()=>SystemMail::logoUrl())==='https://example.test/own-header.png','Explicit header URL keeps priority');
}finally{$database->setValue(null,$previousPdo);}
check($pdo->query('SELECT COUNT(*) FROM tenant_mail_test_log')->fetchColumn()===0,'No mail sent by dark bar logo checks');
echo "Dark mail bar logo: registration, PNG/JPEG only, tenant-scoped public variant, header suggestion, automatic header use and URL priority passed.\n";
