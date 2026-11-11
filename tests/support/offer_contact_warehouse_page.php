<?php declare(strict_types=1);
// Fixture „Lagerverwaltung“ (Nutzerauftrag 10.11.2026): echte Ansicht internal-choices/pdf-controls über isolierte SQLite-Testdaten.
require __DIR__.'/offer_contact_roles_bootstrap.php';
require __DIR__.'/contact_department_schema.php';
use App\Services\OfferContactDepartmentService as Selection;
use App\Services\OfferContactRoleService as Roles;
$pdo=$contactPdo;contactDepartmentTestSchema($pdo);
$pdo->exec("INSERT INTO wenzel_contact_roles(id,name,code,sort_order,is_active) VALUES(6,'Lagerverwaltung','warehouse',60,1)");
$pdo->exec("INSERT INTO wenzel_contacts(id,name,first_name,last_name,email,role_id,department_id,area_id,is_active,sort_order) VALUES
 (40,'Lara Lager','Lara','Lager','lara.lager@example.test',6,10,2,1,10),(41,'Leo Lager','Leo','Lager','leo.lager@example.test',6,10,2,1,20),
 (42,'Ina Inaktiv','Ina','Inaktiv','inaktiv@example.test',6,10,2,0,30)");
if (isset($_GET['long'])) $pdo->exec("UPDATE wenzel_contacts SET first_name='Alexandra',last_name='Lagerverwaltung mit besonders langem Doppelnamen',name='Alexandra Lagerverwaltung mit besonders langem Doppelnamen',email='alexandra.lagerverwaltung-mit-langem-namen@example.test' WHERE id=40");
$wenzelOfferContactRoles=Roles::config($pdo);unset($wenzelOfferContactRoles['area_lead'],$wenzelOfferContactRoles['mailbox']);
$wenzelOfferContactRoles['dispatcher']['label']='Disponenten';$wenzelOfferContactRoles['dispatcher']['multiple']=true;
$offerContactDepartments=Selection::form($pdo,1,$wenzelOfferContactRoles);
$assignedWenzelContacts=['processor'=>[1],'sales'=>[2],'dispatcher'=>[3],'warehouse'=>isset($_GET['empty'])?[]:[40]];
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $rows=[];
    foreach (['processor','dispatcher','sales','warehouse'] as $role) foreach ((array)($_POST['wenzel_contacts'][$role]??[]) as $cid) if (Roles::isValid($pdo,(int)$cid,$role)) $rows[]=['contact_id'=>(int)$cid,'role'=>$role,'show_on_pdf'=>1];
    $rows=Selection::attach($pdo,1,$rows,$_POST);
    App\Services\OfferContactAssignmentService::saveAssignments($pdo,1,$rows,true);
    $assignedWenzelContacts=[];
    foreach ($pdo->query('SELECT contact_id,assignment_role FROM offer_contact_assignments WHERE offer_id=1')->fetchAll() as $row) $assignedWenzelContacts[$row['assignment_role']][]=(int)$row['contact_id'];
    $offerContactDepartments=Selection::form($pdo,1,$wenzelOfferContactRoles);
}
$derivedAreaLeadContexts=$derivedOrderMailContexts=$dispatcherDerivations=[];$id=1;$canManageSales=true;
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><link rel="stylesheet" href="/assets/admin/company-picker.css"><script src="/assets/admin/company-picker.js" defer></script><script src="/vendor/uikit/uikit.min.js" defer></script><script src="/vendor/uikit/uikit-icons.min.js" defer></script><body class="wc-design-system"><main style="padding:16px;max-width:1200px;margin:auto"><form method="post" id="offer-form">';
echo (new App\Views\ViewRenderer())->render('offers/contact/internal-choices',get_defined_vars());
echo (new App\Views\ViewRenderer())->render('offers/contact/pdf-controls',['contactPdfRoles'=>[],'contactPdfWarehouse'=>isset($wenzelOfferContactRoles['warehouse']),'contactFunctionPdf'=>App\Services\OfferContactFunctionPdfService::DEFAULTS]);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') echo '<p role="status">Testzuordnung gespeichert und aus isolierter Datenbank geladen.</p>';
echo '<button type="submit">Speichern</button></form></main></body></html>';
