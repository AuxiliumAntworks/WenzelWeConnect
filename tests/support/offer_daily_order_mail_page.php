<?php declare(strict_types=1);
require __DIR__.'/offer_contact_roles_bootstrap.php';
require __DIR__.'/contact_department_schema.php';
use App\Services\ContactDepartmentService as Departments;
use App\Services\OfferContactDepartmentService as Selection;
use App\Services\OfferContactRoleService as Roles;
use App\Services\DepartmentResponsibilityService as Hierarchy;
use App\Services\DepartmentAreaLeadService as Leadership;
$pdo=$contactPdo;contactDepartmentTestSchema($pdo);
$pdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_contact_defaults_json TEXT,pdf_layout_key TEXT,pdf_sales_order_mail_default INTEGER,pdf_sales_order_mail_position TEXT)');
$q=$pdo->prepare('INSERT INTO offer_templates(id,pdf_contact_defaults_json) VALUES(?,?)');$q->execute([12,json_encode(['processor'=>1,'sales'=>0,'dispatcher'=>0,'area_lead'=>0,'dispatcher_mail'=>0])]);$q->execute([11,null]);
$pdo->exec("UPDATE offer_templates SET pdf_layout_key=CASE WHEN id=12 THEN 'daily' ELSE 'annual' END,pdf_sales_order_mail_default=CASE WHEN id=12 THEN 1 ELSE 0 END,pdf_sales_order_mail_position='cover'");
$pdo->query('ALTER TABLE offers ADD template_id INTEGER');
$pdo->exec("INSERT INTO offers(id,created_by,customer_id) VALUES(1,101,10)");
if (!App\Core\DatabaseSchema::hasColumn($pdo,'offers','contact_pdf_roles_json')) $pdo->query('ALTER TABLE offers ADD COLUMN contact_pdf_roles_json TEXT');
if (isset($_GET['long'])) $pdo->exec("UPDATE wenzel_contacts SET email='auftragsannahme-mit-besonders-langem-namen@example.test' WHERE id IN (5,6)");

$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active,order_mail_contact_id) VALUES(11,'Intermodal',20,1,6)");
$pdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=5 WHERE id=10');
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,role_id,department_id,area_id,is_active,is_processor,sort_order) VALUES(30,'Leitung B','lead-b@example.test',4,10,1,1,0,10)");
foreach ([[10,1,[4]],[11,2,[30]]] as [$d,$a,$leaders]) Hierarchy::save($pdo,['department_id'=>$d,'area_id'=>$a,'lead_contact_ids'=>$leaders,'version'=>Hierarchy::version(Hierarchy::assignments($pdo),Leadership::configured($pdo),$d)]);
foreach([1=>'processor',3=>'dispatcher'] as $cid=>$role) Departments::save($pdo,$cid,Departments::validate($pdo,['contact_departments_present'=>1,'contact_departments'=>[$role=>[11]]]));
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,role_id,department_id,area_id,is_active,is_processor,sort_order) VALUES(31,'Weitere Disposition','dispatch31@example.test',3,10,1,1,1,10)");
$wenzelOfferContactRoles=Roles::config($pdo);unset($wenzelOfferContactRoles['area_lead'],$wenzelOfferContactRoles['mailbox']);
$wenzelOfferContactRoles['dispatcher']['multiple']=true;
$offerContactDepartments=Selection::form($pdo,1,$wenzelOfferContactRoles);
$assignedWenzelContacts=['processor'=>[1],'sales'=>[2],'dispatcher'=>[3]];
if (isset($_GET['empty'])) $assignedWenzelContacts=[];
if (isset($_GET['long'])) { foreach ($wenzelOfferContactRoles as &$testRole) foreach ($testRole['contacts'] as &$testContact) { if ((int)$testContact['id']===1) { $testContact['first_name']='Alexandra'; $testContact['last_name']='Musterperson mit besonders langem Doppelnamen'; $testContact['name']='Alexandra Musterperson mit besonders langem Doppelnamen'; $testContact['email']='alexandra.musterperson-mit-langem-namen@example.test'; } } unset($testRole,$testContact); }
$dailyTemplate=(int)($_POST['template_id']??(isset($_GET['annual'])?11:12));
$pdo->prepare('UPDATE offers SET template_id=? WHERE id=1')->execute([$dailyTemplate]);
$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active,order_mail_contact_id) VALUES(20,'Vertrieb',20,1,80)");
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,role_id,department_id,is_active,sort_order) VALUES(80,'Auftragsmail Tagespreis','sales@example.test',5,20,1,10)");
if(isset($_GET['missing']))$pdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id=80');
if(isset($_GET['long']))$pdo->exec("UPDATE wenzel_contacts SET email='tagespreis-auftragsannahme-mit-besonders-langem-namen@example.test' WHERE id=80");
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $rows=[];
    foreach (['processor','dispatcher','sales'] as $role) foreach ((array)($_POST['wenzel_contacts'][$role]??[]) as $cid) $rows[]=['contact_id'=>(int)$cid,'role'=>$role,'show_on_pdf'=>1];
    $rows=Selection::attach($pdo,1,$rows,$_POST);
    App\Services\OfferContactAssignmentService::saveAssignments($pdo,1,$rows);
    $assignedWenzelContacts=[];
    foreach ($pdo->query('SELECT contact_id,assignment_role FROM offer_contact_assignments WHERE offer_id=1')->fetchAll() as $row) $assignedWenzelContacts[$row['assignment_role']][]=(int)$row['contact_id'];
    App\Services\OfferContactPdfService::save($pdo,1,$_POST);
    $offerContactDepartments=Selection::form($pdo,1,$wenzelOfferContactRoles);
}
$orderMailPdfEnabled=!isset($_GET['native']);
$salesOrderMailDefaults=[11=>false,12=>true];
$salesOrderMailChoices=[['id'=>80,'department_name'=>'Vertrieb','email'=>isset($_GET['long'])?'auftragsannahme-mit-besonders-langem-namen@example.test':'sales@example.test','selected'=>!isset($_GET['annual']),'explicit'=>false]];
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') { $salesOrderMailChoices[0]['selected']=isset($_POST['offer_sales_order_mail'][80]); $salesOrderMailChoices[0]['explicit']=true; }

$hiddenOrderMails=App\Services\OfferOrderMailPdfService::stored($pdo,1);
$derivedAreaLeadContexts=$dispatcherDerivations=[];
$derivedOrderMailContexts=App\Services\OfferContactAreaService::orderMailContextsForDispatchers($pdo,$assignedWenzelContacts['dispatcher']??[],false,$offerContactDepartments['selected']['dispatcher']??[]);$id=1;$canManageSales=!isset($_GET['locked']);
$contactTemplateDefaults=[12=>App\Services\OfferContactPdfDefaults::forTemplate($pdo,12),11=>[]];
extract(App\Services\OfferContactPdfDefaults::form($pdo,1,['template_id'=>isset($_GET['annual'])?11:12],$derivedOrderMailContexts));
$dailyOrderMail=App\Services\OfferDailyOrderMailService::form($pdo,($_SERVER['REQUEST_METHOD']??'GET')==='POST'||isset($_GET['existing'])?1:0,['template_id'=>$dailyTemplate],[['id'=>11],['id'=>12]]);
$hiddenOrderMails=App\Services\OfferOrderMailPdfService::stored($pdo,1);
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js" defer></script><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script><body class="wc-design-system"><main style="padding:16px;max-width:1200px;margin:auto">';
// Use the real shared header markup; the production form's page_back_action remains unchanged.
$title='Tagespreisofferte';$subtitle='Isolierte synthetische Formularprüfung';$compact=false;$kicker='Angebote';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';
$headerAsideHtml=App\Admin\Ui::button('Zurück zur Übersicht','/system/offers','secondary','arrow-left',['class'=>'wc-page-header__back']);
$headerSource=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$headerStart=strpos($headerSource,"echo '<header class=\"w-page-hero");$headerEnd=strpos($headerSource,"echo '</header>';",$headerStart)+strlen("echo '</header>';");eval(substr($headerSource,$headerStart,$headerEnd-$headerStart));
echo '<form method="post" id="offer-form">';
echo '<label for=template>Vorlage</label><select id=template name=template_id><option value=12>Tagespreisofferte</option><option value=11'.($dailyTemplate===11?' selected':'').'>Jahresofferte</option></select>';
if (isset($_GET['customer'])) echo '<label for="offer-customer-select">Testkunde</label><select id="offer-customer-select"><option value="2">Kunde mit Kundenbetreuer</option><option value="0">Kunde ohne Kundenbetreuer</option></select><script>document.getElementById("offer-customer-select").addEventListener("change",function(){document.querySelectorAll("[data-offer-contact-role=sales]").forEach(input=>input.checked=input.value===this.value);});</script>';
echo (new App\Views\ViewRenderer())->render('offers/contact/internal-choices',get_defined_vars());
echo (new App\Views\ViewRenderer())->render('offers/contact/pdf-controls',get_defined_vars());
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') echo '<p role="status">Testzuordnung gespeichert und aus isolierter Datenbank geladen.</p>';
echo '<button type="reset">Zurücksetzen</button><button type="submit">Speichern</button></form></main></body></html>';
