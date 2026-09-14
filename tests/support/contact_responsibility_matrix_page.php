<?php declare(strict_types=1);
require __DIR__.'/offer_contact_roles_bootstrap.php';
require __DIR__.'/department_responsibility_schema.php';
use App\Services\DepartmentResponsibilityService as Hierarchy;
use App\Services\DepartmentAreaLeadService as Leadership;
use App\Services\OfferContactAreaService as Area;
use App\Services\ContactResponsibilityMatrixService as Matrix;
$pdo=$contactPdo;departmentResponsibilityTestSchema($pdo);
$pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active) VALUES(11,'Intermodal',20,1),(12,'Seefracht',30,1)");
$pdo->exec("INSERT INTO wenzel_contacts(id,name,first_name,last_name,department_id,area_id,role_id,is_active,sort_order,email) VALUES(30,'Jörg Müller','Jörg','Müller',11,1,4,1,10,'mueller@example.test'),(31,'Özlem Adler','Özlem','Adler',11,1,3,1,10,'adler@example.test')");
Area::saveAreaRoles($pdo,1,[4,30],[3,31]);
foreach ([10=>[1,4],11=>[2,30]] as $d=>[$a,$c]) Hierarchy::save($pdo,['department_id'=>$d,'area_id'=>$a,'lead_contact_ids'=>[$c],'version'=>Hierarchy::version(Hierarchy::assignments($pdo),Leadership::configured($pdo),$d)]);
if (($argv[1]??'')==='save') {
 parse_str(stream_get_contents(STDIN),$post);Hierarchy::save($pdo,$post);
 echo json_encode(['leads'=>array_keys(Area::leadContextsForDispatchers($pdo,[3,31])),'intermodal_area'=>Area::dispatcherAreaIds($pdo,[31]),'saved_leads'=>array_column(Leadership::configured($pdo)[(int)$post['department_id']],'contact_id')]);exit;
}
parse_str($argv[1]??'',$_GET);
$areas=$pdo->query('SELECT * FROM wenzel_contact_areas')->fetchAll();$departments=$pdo->query('SELECT * FROM wenzel_contact_departments')->fetchAll();$contacts=$pdo->query('SELECT * FROM wenzel_contacts')->fetchAll();
$responsibilityMatrix=Matrix::prepare($pdo,$areas,$departments,$contacts,0);$editArea=null;$areaForm=['id'=>0,'name'=>'','sort_order'=>100,'is_active'=>1];
echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><body class="wc-design-system"><main style="padding:20px;max-width:1200px;margin:auto">';
echo (new App\Views\ViewRenderer())->render('settings/contact-responsibility-matrix',compact('responsibilityMatrix','editArea','areaForm'));
echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';
