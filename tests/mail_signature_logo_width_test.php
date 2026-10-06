<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
function current_user_id(): ?int {return null;}
use App\Services\{MailEditorService as Editor,MailSignatureService as Signature,OfferMailTemplateDataService as Data,TenantMailLogoService as Logo,TenantMailTemplateStore as Store,EditorVariableCatalogService as Catalog};

$pdo=mailFixture();
foreach ([
 'CREATE TABLE app_tenants (id INTEGER PRIMARY KEY,code TEXT,name TEXT)',
 "INSERT INTO app_tenants VALUES(11,'wenzel','Alpha'),(22,'beta','Beta'),(33,'empty','Empty')",
 'CREATE TABLE tenant_operation_primary (id INTEGER,tenant_id INTEGER)',
 'INSERT INTO tenant_operation_primary VALUES(1,11)',
 'CREATE TABLE mail_template_binding (id INTEGER,legacy_tenant_id INTEGER,is_active INTEGER)',
 'INSERT INTO mail_template_binding VALUES(1,11,1)',
 'CREATE TABLE tenant_company_contact_audit (id INTEGER)',
 'CREATE TABLE tenant_company_contacts (tenant_id INTEGER,central_json TEXT,branches_json TEXT,pdf_title TEXT,page_break_mode TEXT,revision INTEGER)',
 'CREATE TABLE offer_companies (id INTEGER,name TEXT,number_prefix TEXT,is_active INTEGER)',
 'CREATE TABLE tenant_company_signatures (tenant_id INTEGER,company_id INTEGER,values_json TEXT)',
 'CREATE TABLE tenant_design_parameter_profiles (scope_id INTEGER PRIMARY KEY,values_json TEXT,revision INTEGER)',
 'CREATE TABLE tenant_design_parameter_assets (sha256 TEXT PRIMARY KEY,mime_type TEXT,file_name TEXT,contents BLOB)',
] as $sql) $pdo->exec($sql);
$GLOBALS['mail_settings']['app_base_url']='https://mail.example.test';
$_SESSION['tenant_workspace']=['tenant'=>22];
mailSame('https://mail.example.test/asset/mail-logo',Logo::url($pdo,11),'Legacy logo belongs only to verified owner');
mailSame('',Logo::url($pdo,22),'No foreign tenant legacy fallback');
$_ENV['TENANT_DESIGN_PARAMETERS']='1';
$bytes=file_get_contents(dirname(__DIR__).'/public/assets/branding/wenzel-logo-mail-v2.png');
$sha=hash('sha256',$bytes);
$pdo->prepare('INSERT INTO tenant_design_parameter_assets VALUES(?,?,?,?)')->execute([$sha,'image/png','fixture.png',$bytes]);
foreach([0=>['asset:main_logo_mail'=>$sha],11=>[],22=>['asset:main_logo_mail'=>''],33=>['asset:main_logo_mail'=>'']] as $tenant=>$values) {
 $pdo->prepare('INSERT INTO tenant_design_parameter_profiles VALUES(?,?,1)')->execute([$tenant,json_encode($values)]);
 if($tenant) $pdo->prepare("INSERT INTO tenant_company_contacts VALUES (?,?,'[]','Kontakt','none',1)")->execute([$tenant,json_encode(['company_name'=>'Tenant '.$tenant])]);
}
$pdo->exec('CREATE TABLE offers (id INTEGER, tenant_id INTEGER)');
$pdo->exec('INSERT INTO offers VALUES(77,22)');
mailSame('',Store::within($pdo,11,fn()=>Logo::forRecord($pdo,['id'=>77])),'Record tenant wins over scoped sender and workspace');
mailSame('',Store::within($pdo,22,fn()=>Logo::forRecord($pdo,[])),'General mail logo uses explicit sender tenant');
$url=Logo::url($pdo,11);
mailCheck(str_contains($url,'tenant=11&v='.$sha),'Tenant and immutable asset version in public URL');
mailSame('',Logo::url($pdo,22),'Explicit empty own logo overrides base');
mailSame(null,Logo::asset($pdo,999),'Unknown tenant cannot read base logo');
mailSame(null,Logo::asset($pdo,0),'Base profile has no public endpoint');
mailSame($bytes,Logo::asset($pdo,11)['contents'],'Only selected PNG contents returned');
mailSame($url,Data::values(['tenant_id'=>11],[])['{company.logo_url}'],'Selected tenant wins over workspace');
mailSame('',Data::values(['tenant_id'=>22],[])['{company.logo_url}'],'No Wenzel logo for empty foreign tenant');
$template=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'{company.name}<br>{company.logo_url:100}']]]]);
$GLOBALS['mail_settings']['offer_mail_signature_text']=$template;
$html=Signature::html(['tenant_id'=>11]);
mailCheck(!str_contains(Store::within($pdo,22,fn()=>Signature::html()),'<img'),'General signature without offer honors explicit foreign sender');
mailCheck(str_contains($html,'width="100"'),'General preview renders width');
mailCheck(str_contains($html,'height:auto')&&!str_contains($html,'height="100"'),'Width is not interpreted as height');
mailCheck(str_contains($html,'tenant=11&amp;v='.$sha),'Tenant URL survives mail-logo normalization');
mailCheck(!str_contains($html,'company.logo_url'),'No unresolved logo token in preview');
mailCheck(!str_contains(Signature::html(['tenant_id'=>22]),'<img'),'Missing logo produces no broken image');
$GLOBALS['mail_settings']['offer_mail_signature_enabled']='0';
mailSame('',Signature::html(['tenant_id'=>11]),'Disabled signatures stay disabled');
$GLOBALS['mail_settings']['offer_mail_signature_enabled']='1';
$pdo->exec("INSERT INTO offer_companies VALUES(7,'Custom','C',1)");
$pdo->prepare('INSERT INTO tenant_company_signatures VALUES(11,7,?)')->execute([json_encode(['logo_url'=>'https://custom.example.test/own.png'])]);
mailSame('https://custom.example.test/own.png',Data::values(['tenant_id'=>11,'offer_company_id'=>7],[])['{company.logo_url}'],'Offering-company logo retains precedence');
mailSame(1,substr_count(Signature::html(['tenant_id'=>11,'offer_company_id'=>7]),'<img'),'Explicit sized company logo does not duplicate automatic logo');
foreach([1,100,320,2000] as $width) {
 $html=Editor::htmlWithMap('{{company.logo_url:'.$width.'}}',['{company.logo_url}'=>$url]);
 mailCheck(str_contains($html,'width="'.$width.'"'),'Double brace width '.$width);
}
foreach(['javascript:alert(1)','data:image/svg+xml,bad','https://u:p@example.test/x','https://example.test/" onerror="x',''] as $unsafe) {
 mailCheck(!str_contains(Editor::htmlWithMap('{company.logo_url:100}',['{company.logo_url}'=>$unsafe]),'<img'),'Unsafe/missing URL rejected');
}
foreach(['0','2001','999999999999999999999999999'] as $width) mailCheck(!str_contains(Editor::htmlWithMap('{company.logo_url:'.$width.'}',['{company.logo_url}'=>$url]),'<img'),'Invalid width rejected');
mailSame('before '.htmlspecialchars($url,ENT_QUOTES).' after',Editor::htmlWithMap('before {company.logo_url} after',['{company.logo_url}'=>$url]),'Unsized token remains URL');
$attr=Editor::htmlWithMap('<a href="{company.logo_url:100}">unchanged</a>',['{company.logo_url}'=>$url]);
mailCheck(!str_contains($attr,'<img'),'No image markup in attributes');
$rich=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>Before</b><br><img src=x onerror=alert(1)>{company.logo_url:100}<br>After']]]]);
$richHtml=Editor::htmlWithMap($rich,['{company.logo_url}'=>$url]);
mailSame(1,substr_count($richHtml,'<img'),'Only generated image survives editor sanitizer');
mailCheck(str_contains($richHtml,'<b>Before</b>')&&str_contains($richHtml,'After')&&!str_contains($richHtml,'onerror'),'Existing text/format and sanitation retained');
$items=Catalog::items('mail-signature');
mailCheck(in_array('{company.logo_url:100}',array_column($items,'token'),true),'Sized image available in signature variable picker');
mailCheck(!in_array('{company.logo_url:100}',array_column(Catalog::items('offer-mail'),'token'),true),'Other mail contexts do not advertise unsupported image rendering');
$pdo->prepare('UPDATE tenant_design_parameter_assets SET contents=? WHERE sha256=?')->execute(['corrupt',$sha]);
mailThrows(fn()=>Logo::asset($pdo,11),'verändert');
$pdo->prepare('UPDATE tenant_design_parameter_assets SET contents=?,mime_type=? WHERE sha256=?')->execute([$bytes,'image/svg+xml',$sha]);
mailSame(null,Logo::asset($pdo,11),'Public mail-logo endpoint rejects other MIME types');
$pdo->prepare('UPDATE tenant_design_parameter_assets SET mime_type=? WHERE sha256=?')->execute(['image/png',$sha]);
mailSame($template,Editor::textareaValue($template),'Saving retains the sized token in Editor.js JSON');
echo "Signature logo width, aliases, editor sanitation, tenant isolation, inheritance, missing assets and company precedence passed.\n";
