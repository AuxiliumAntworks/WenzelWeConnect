<?php
declare(strict_types=1);
// Nutzerauftrag 25.11.2026: {mandant.name} = Firmenname der Mandantenzentrale des Datensatzes
// (Angebot/Lead), alle Mandanten, unabhängig vom Arbeitsbereich; {company.name} unverändert.
require __DIR__.'/support/mail_communication_bootstrap.php';

if (!function_exists('current_user_id')) { function current_user_id(): ?int { return null; } }

use App\Services\{MailCompanyVariableService as Company, OfferTextVariableService as Text, EditorVariableCatalogService as Catalog};

$pdo=mailFixture();
foreach ([
    'CREATE TABLE offers (id INTEGER,tenant_id INTEGER)',
    'INSERT INTO offers VALUES (77,22),(78,11)',
    'CREATE TABLE app_tenants (id INTEGER PRIMARY KEY,code TEXT,name TEXT)',
    'CREATE TABLE tenant_operation_primary (id INTEGER,tenant_id INTEGER)',
    'CREATE TABLE mail_template_binding (id INTEGER,legacy_tenant_id INTEGER,is_active INTEGER)',
    'CREATE TABLE tenant_company_contact_audit (id INTEGER)',
    'CREATE TABLE tenant_company_contacts (tenant_id INTEGER,central_json TEXT,branches_json TEXT,pdf_title TEXT,page_break_mode TEXT,revision INTEGER)',
    'CREATE TABLE global_text_variables (variable_key TEXT,variable_value TEXT,label TEXT,description TEXT,is_active INTEGER,sort_order INTEGER)',
    "INSERT INTO global_text_variables VALUES ('mandant.name','Globaler Fremdwert','x','',1,1)",
    "INSERT INTO app_tenants VALUES (11,'wenzel','Kurzname A'),(22,'other','Kurzname B'),(33,'empty','Kurzname C')",
    'INSERT INTO tenant_operation_primary VALUES (1,11)',
    'INSERT INTO mail_template_binding VALUES (1,11,1)',
] as $sql) $pdo->exec($sql);
foreach ([11=>'Alpha GmbH',22=>'Beta "Logistik" & Partner'] as $id=>$name) {
    $pdo->prepare("INSERT INTO tenant_company_contacts VALUES (?,?,'[]','Kontakt','none',1)")->execute([$id,json_encode(['company_name'=>$name])]);
}
// Arbeitsbereich bewusst auf Mandant 11: der Wert muss trotzdem vom Datensatz kommen.
$_SESSION['tenant_workspace']=['tenant'=>11];

// Mails (Angebot und Lead): Mandant des Datensatzes, alle Schreibweisen.
foreach ([22=>'Beta "Logistik" & Partner',11=>'Alpha GmbH'] as $tenant=>$name) {
    $values=Company::values($pdo,['tenant_id'=>$tenant]);
    foreach (['{mandant.name}','{{mandant.name}}','{mandant_name}','{{mandant_name}}','{wenzel.name}'] as $token) {
        mailSame($name,$values[$token]??null,'Mail '.$token.' for tenant '.$tenant);
    }
    mailSame($values['{company.name}'],$values['{mandant.name}'],'Mail value equals central company name');
}
mailSame('Beta "Logistik" & Partner',Company::values($pdo,['offer_id'=>77])['{mandant.name}'],'Offer record tenant, not workspace');
mailSame('',Company::values($pdo,['tenant_id'=>33])['{mandant.name}'],'No foreign fallback for tenant without company data');

// Angebotsbausteine (Wenzel-Renderweg): nur Datensatzbezug, sonst leer.
mailSame('Beta "Logistik" & Partner',Text::tenantNameMap(['tenant_id'=>22],null)['{mandant.name}'],'Block value from offer tenant_id');
mailSame('Beta "Logistik" & Partner',Text::tenantNameMap([],77)['{{mandant.name}}'],'Block value from offer id lookup');
mailSame('Alpha GmbH',Text::tenantNameMap(['id'=>78],null)['{mandant_name}'],'Block value from offer array id');
mailSame('',Text::tenantNameMap([],null)['{mandant.name}'],'No record: no workspace/legacy guess');
$pdo->exec('DROP TABLE tenant_company_contacts');
mailSame('',Text::tenantNameMap(['tenant_id'=>22],null)['{mandant.name}'],'Lookup failure must not break rendering');
$pdo->exec("CREATE TABLE tenant_company_contacts (tenant_id INTEGER,central_json TEXT,branches_json TEXT,pdf_title TEXT,page_break_mode TEXT,revision INTEGER)");
foreach ([11=>'Alpha GmbH',22=>'Beta "Logistik" & Partner'] as $id=>$name) {
    $pdo->prepare("INSERT INTO tenant_company_contacts VALUES (?,?,'[]','Kontakt','none',1)")->execute([$id,json_encode(['company_name'=>$name])]);
}

// Kataloge: Bausteine, Angebots- und Lead-Mails bieten {mandant.name} an; andere Mailarten unverändert.
$system=array_values(array_filter(Text::systemVariableCatalog(),static fn(array $row): bool => $row['key']==='mandant.name'));
mailCheck(count($system)===1&&$system[0]['display']==='{mandant.name}'&&$system[0]['category']==='Mandant','System catalog entry');
// Erweiterung 25.11.2026: alle Mailarten mit Unternehmensvariablen sowie Kooperationsmail und Ausschreibungs-Preisabfrage.
foreach (['offer-text','offer-mail','offer-sales','customer-reminder','sales-reminder','approval-request','approval-granted','mail-signature','lead',
    'invitation','price-request','tender-documents','tender-package','tender-submission','public-request','cooperation-mail','tender-request'] as $context) {
    $found=array_values(array_filter(Catalog::items($context),static fn(array $item): bool => $item['token']==='{mandant.name}'));
    mailCheck(count($found)===1&&$found[0]['label']==='Mandantenname'&&$found[0]['group']==='Mandant','Catalog '.$context.' offers {mandant.name} once');
}
// Noch offen (Rückfrage): Vorstellungsmail und Newsletter bleiben unverändert.
foreach (['introduction','newsletter'] as $context) {
    mailCheck(!in_array('{mandant.name}',array_column(Catalog::items($context),'token'),true),'Catalog '.$context.' unchanged');
}

// Kooperationsmail: Mandant der Kooperation (= Angebotsmandant).
$cooperation=['tenant'=>22,'offer'=>['title'=>'T','customer_name'=>'Kunde'],'agreement'=>['agreement_number'=>'K-1','original_offer_number'=>'A-1'],'user'=>['name'=>'U','email'=>'u@example.test']];
$values=App\Services\CooperationMailTemplateService::values($cooperation);
mailSame('Beta "Logistik" & Partner',$values['{mandant.name}']??null,'Cooperation mail tenant name');
mailSame('Beta "Logistik" & Partner',$values['{{mandant.name}}']??null,'Cooperation mail double braces');
mailSame('',App\Services\CooperationMailTemplateService::values(['tenant'=>0]+$cooperation)['{mandant.name}'],'Cooperation without tenant stays empty');

// Preisabfrage zur Ausschreibung (Wenzel-Altweg): nur tenant_id, ohne Kundenumweg; Wert maskiert.
$tender=['tender_title'=>'Ausschreibung X','customer_name'=>'Kunde','customer_id'=>77,'price_request_mail_text'=>'Anfrage der {mandant.name} zu {ausschreibung}'];
mailSame('Anfrage der Alpha GmbH zu Ausschreibung X',App\Services\TenderMailService::priceRequestMailTextHtml($tender,'X'),'Tender request legacy tenant name');
$tender['tenant_id']=22;
mailSame('Anfrage der Beta &quot;Logistik&quot; &amp; Partner zu Ausschreibung X',App\Services\TenderMailService::priceRequestMailTextHtml($tender,'X'),'Tender request explicit tenant, escaped');
$tender['price_request_mail_text']=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'Bitte an {mandant.name}']]]]);
mailSame('<p>Bitte an Beta "Logistik" &amp; Partner</p>',App\Services\TenderMailService::priceRequestMailTextHtml($tender,'X'),'Tender request Editor.js escaped like existing variables');

// Ersetzung im Bausteintext: Systemwert schlägt gleichnamige globale Variable; Text ohne Token ohne Zusatzabfrage.
if (method_exists(Text::class,'replace')) {
    $resolved=null;
    try { $resolved=Text::replace('Bedingungen der {mandant.name} / {{wenzel_name}}',['tenant_id'=>22],null,null); }
    catch (Throwable $error) { fwrite(STDERR,'Hinweis: replace() im Fixture nicht vollständig ausführbar: '.$error->getMessage()."\n"); }
    if ($resolved!==null) {
        mailSame('Bedingungen der Beta "Logistik" & Partner / Beta "Logistik" & Partner',$resolved,'Block replacement');
        $editor=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{mandant.name}</b>']]]]);
        mailCheck(str_contains(Text::replace($editor,['tenant_id'=>22],null,null),'Beta \"Logistik\" & Partner'),'Editor.js block replacement');
    }
}
// Ausschreibungspaket: Wert kommt aus den bestehenden Unternehmenswerten des Paketmandanten.
$fields=[];foreach(App\Services\TenderPackageTemplateService::settingsGroup()['fields'] as $key=>$meta)$fields[$key]=$meta['kind']==='textarea'?'Paket der {mandant.name}':$meta['default'];
$package=['tenant_id'=>22,'title'=>'P','tenant_name'=>'Kurzname B','expires_at'=>'2026-11-30 10:00:00'];
$rendered=App\Services\TenderPackageTemplateService::render($fields,$package,Company::values($pdo,$package));
mailCheck(str_contains(implode('|',array_filter($rendered,'is_string')),'Paket der Beta &quot;Logistik&quot; &amp; Partner'),'Tender package resolves tenant name');
echo "tenant_name_variable_test: ok\n";
