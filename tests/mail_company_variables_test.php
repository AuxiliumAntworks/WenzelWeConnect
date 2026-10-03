<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';

function current_user_id(): ?int { return null; }

use App\Services\{MailCompanyVariableService as Company, TenantMailTemplateStore as Store, EditorVariableCatalogService as Catalog, MailEditorService};

$pdo=mailFixture();
foreach ([
    'CREATE TABLE offers (id INTEGER,tenant_id INTEGER)',
    'INSERT INTO offers VALUES (77,22)',
    'CREATE TABLE app_tenants (id INTEGER PRIMARY KEY,code TEXT,name TEXT)',
    'CREATE TABLE tenant_operation_primary (id INTEGER,tenant_id INTEGER)',
    'CREATE TABLE mail_template_binding (id INTEGER,legacy_tenant_id INTEGER,is_active INTEGER)',
    'CREATE TABLE tenant_company_contact_audit (id INTEGER)',
    'CREATE TABLE tenant_company_contacts (tenant_id INTEGER,central_json TEXT,branches_json TEXT,pdf_title TEXT,page_break_mode TEXT,revision INTEGER)',
    'CREATE TABLE offer_companies (id INTEGER,name TEXT,number_prefix TEXT,is_active INTEGER)',
    'CREATE TABLE tenant_company_signatures (tenant_id INTEGER,company_id INTEGER,values_json TEXT)',
    'CREATE TABLE tenant_mail_templates (tenant_id INTEGER,values_json TEXT,revision INTEGER)',
    "INSERT INTO app_tenants VALUES (11,'wenzel','Tenant A'),(22,'other','Tenant B')",
    'INSERT INTO tenant_operation_primary VALUES (1,11)',
    'INSERT INTO mail_template_binding VALUES (1,11,1)',
] as $sql) $pdo->exec($sql);
$profiles=[];
foreach ([11=>'Alpha GmbH',22=>'Beta "Logistik" & Partner'] as $id=>$name) {
    $profiles[$id]=['company_name'=>$name,'street'=>'Musterstraße '.$id,'zip'=>'1010','city'=>'Wien','country'=>'Österreich','phone'=>'+43 '.$id,
        'email'=>'office'.$id.'@example.test','website'=>'https://tenant'.$id.'.example.test','uid'=>'ATU'.$id,'company_register'=>'FN '.$id,
        'court'=>'Wien','legal_notes'=>'Hinweis "'.$id.'" & Bedingungen','certifications'=>$id===11?'Nur Alpha':''];
    $pdo->prepare("INSERT INTO tenant_company_contacts VALUES (?,?,'[]','Kontakt','none',1)")->execute([$id,json_encode($profiles[$id])]);
}
$_SESSION['tenant_workspace']=['tenant'=>11];
$tokens=array_column(Company::catalog(),'token');
$template=implode(' / ',$tokens);
$rich=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>$template]]]]);
foreach ([22,11,22] as $tenant) {
    $record=['tenant_id'=>$tenant,'id'=>0,'title'=>'Test','tenant_name'=>'Registry label','expires_at'=>'2026-10-16 09:52:00'];
    $expected=Company::values($pdo,$record);
    mailSame($profiles[$tenant]['company_name'],$expected['{company.name}'],'Company belongs to record, regardless of workspace/cache');
    mailSame('Österreich',$expected['{company.country}'],'Country names are written out');
    mailSame($expected['{company.name}'],$expected['{{company.name}}'],'Double-brace alias');
    mailSame($tenant===11?'Nur Alpha':'',$expected['{company.certifications}'],'Empty tenant values never inherit another company');
    $maps=[
        'offer-mail'=>App\Services\OfferMailTemplateDataService::values($record,[]),
        'lead'=>App\Services\LeadMailTemplateDataService::values($record,[]),
        'price-request'=>App\Services\SpotPriceRequestService::mailTemplateMap($record,[],[]),
        'tender-documents'=>App\Services\TenderMailService::finalDocumentsTemplateMap($record,[],'',1792144320,[]),
        'tender-submission'=>App\Services\TenderSubmissionMessage::values($record,[],[],[],[],[],$pdo),
        'invitation'=>Store::within($pdo,$tenant,fn()=>App\Services\UserInvitationTemplateService::templateMap($pdo,[],'')),
    ];
    foreach ($maps as $context=>$map) {
        foreach ($tokens as $token) mailSame($expected[$token],$map[$token],$context.' resolves '.$token);
        $rendered=MailEditorService::applyMap($rich,$map);
        mailCheck(editorjs_is_json($rendered),$context.' retains valid editor JSON with quotes');
        mailCheck(!str_contains($rendered,'{company.'),$context.' resolves every company token');
    }
    $GLOBALS['mail_settings']['public_request_customer_body']=$rich;
    $public=Store::within($pdo,$tenant,fn()=>App\Services\PublicRequestMailService::customerHtml([],'fixture'));
    mailCheck(str_contains(MailEditorService::plainFromHtml($public),$profiles[$tenant]['company_name']),'Public confirmation uses explicit owner');
    mailCheck(!str_contains($public,'{company.'),'Public confirmation resolves every company token');
    $pdo->prepare('INSERT INTO tenant_mail_templates VALUES (?,?,1)')->execute([$tenant,json_encode(['tender_package_body'=>$rich])]);
    $package=(new App\Services\TenderPackageTemplateService($pdo))->forPackage($record);
    mailCheck(str_contains(MailEditorService::plainFromHtml($package['body_html']),$profiles[$tenant]['company_name']),'Download page uses company profile');
    mailCheck(!str_contains($package['body_html'],'{company.'),'Download page resolves all company tokens');
}
$pdo->exec("INSERT INTO offer_companies VALUES (5,'Anbietendes Unternehmen', 'B',1)");
$pdo->prepare('INSERT INTO tenant_company_signatures VALUES (22,5,?)')->execute([json_encode(['phone'=>'+43 Anbieter'])]);
$offerMap=App\Services\OfferMailTemplateDataService::values(['tenant_id'=>22,'offer_company_id'=>5],[]);
foreach(['{company.name}','{{company.name}}','{company}','{{company}}'] as $token) mailSame('Anbietendes Unternehmen',$offerMap[$token],'Existing offer company takes precedence for both brace forms');
mailSame('+43 Anbieter',$offerMap['{{company.phone}}'],'Existing offering-company signature preserved');
$_SESSION['tenant_workspace']=['tenant'=>22];
mailSame('Beta "Logistik" & Partner',App\Services\SpotPriceRequestService::mailTemplateMap(['offer_id'=>77],[],[])['{company.name}'],'Price request follows its associated offer tenant');
mailSame('Alpha GmbH',Company::values($pdo)['{company.name}'],'Legacy public jobs remain bound to Wenzel owner');
try { Store::within($pdo,22,static function (): void { throw new RuntimeException('fixture'); }); } catch (RuntimeException) {}
mailSame('Alpha GmbH',Company::values($pdo)['{company.name}'],'Scope restored after exception');
foreach (App\Services\MailTemplateSettingsService::fields() as $group) foreach($group['fields'] as $key=>$field) {
    if (($field['kind']??'')!=='textarea') continue;
    $offered=array_column(Catalog::forMailField($key),'token');
    foreach($tokens as $token) mailCheck(in_array($token,$offered,true),$key.' offers '.$token);
    mailSame(count($offered),count(array_unique($offered)),$key.' has no duplicated variables');
}
mailSame('Österreich',Company::fromCentral(['country'=>'AT'])['{company.country}'],'ISO country expanded');
$unsafe=Company::fromCentral(['company_name'=>'<img src=x onerror=alert(1)> "A" & B']);
$html=MailEditorService::html(MailEditorService::applyMap($rich,$unsafe));
mailCheck(!str_contains($html,'<img'),'Company text cannot create editor HTML');
mailCheck(str_contains($html,'&lt;img'),'Company HTML-like text is escaped');
$legacyPdo=mailFixture();
$legacyPdo->exec('CREATE TABLE app_tenants (id INTEGER,code TEXT,name TEXT)');
$legacyPdo->exec("INSERT INTO app_tenants VALUES (11,'wenzel','Legacy owner'),(22,'other','Other tenant')");
$legacyPdo->exec('CREATE TABLE tenant_operation_primary (id INTEGER,tenant_id INTEGER)');
$legacyPdo->exec('INSERT INTO tenant_operation_primary VALUES (1,11)');
$GLOBALS['mail_settings']['wenzel_company_contact_central_json']=json_encode(['company_name'=>'Legacy Wenzel','uid'=>'PRIVATE-WENZEL']);
mailSame('Legacy Wenzel',Company::values($legacyPdo)['{company.name}'],'Before contact migration verified legacy values remain');
$foreign=Company::values($legacyPdo,['tenant_id'=>22]);
mailSame('Other tenant',$foreign['{company.name}'],'Unconfigured foreign tenant uses only its own registry name');
mailSame('',$foreign['{company.uid}'],'Unconfigured foreign tenant cannot inherit Wenzel UID');
echo "Company variables: every mail area, two tenants, legacy scope, aliases, empty fields and editor escaping passed.\n";
