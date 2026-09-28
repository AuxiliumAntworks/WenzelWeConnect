<?php declare(strict_types=1);
require __DIR__.'/offer_contact_roles_bootstrap.php';
require __DIR__.'/department_area_lead_schema.php';
set_error_handler(static function(int $severity,string $message,string $file,int $line): never { throw new ErrorException($message,0,$severity,$file,$line); });
parse_str($argv[1] ?? '',$_GET);
if (!function_exists('checked')) { function checked(bool $value): string { return $value ? ' checked' : ''; } }
if (!function_exists('selected')) { function selected(mixed $a,mixed $b): string { return (string)$a===(string)$b ? ' selected' : ''; } }
if (!function_exists('current_user_is_superadmin')) { function current_user_is_superadmin(): bool { return true; } }
function alert_saved(): void {}
function page_start(string $title,string $subtitle): void {
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/vendor/uikit/uikit.min.css"><link rel="stylesheet" href="/assets/admin/admin-pro.css"><link rel="stylesheet" href="/assets/design-system/wc-design-system.css"><body class="wc-design-system"><main style="max-width:1200px;margin:auto;padding:20px"><h1>'.e($title).'</h1>';
}
function page_end(): void { echo '</main></body></html>'; }
$pdo=$contactPdo; departmentLeadTestSchema($pdo);
if (isset($_GET['hierarchy'])) {
    require __DIR__.'/department_responsibility_schema.php';
    departmentResponsibilityTestSchema($pdo);
    App\Services\DepartmentResponsibilityService::save($pdo,['department_id'=>10,'area_id'=>2,'lead_contact_ids'=>[4], 'version'=>App\Services\DepartmentResponsibilityService::version([],[],10)]);
}
if (isset($_GET['departments'])) {
    require __DIR__.'/contact_department_schema.php';
    contactDepartmentTestSchema($pdo);
    $pdo->exec("INSERT INTO wenzel_contact_departments(id,name,sort_order,is_active) VALUES(11,'Intermodal',20,1)");
}
$contactAreas=$pdo->query('SELECT * FROM wenzel_contact_areas')->fetchAll();
$departments=$activeDepartments=$pdo->query('SELECT * FROM wenzel_contact_departments')->fetchAll();
$contactRoles=$pdo->query('SELECT * FROM wenzel_contact_roles')->fetchAll();
$contacts=$pdo->query('SELECT wc.*,a.name AS area_name,d.name AS department_name,r.name AS contact_role_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_areas a ON a.id=wc.area_id LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id LEFT JOIN wenzel_contact_roles r ON r.id=wc.role_id')->fetchAll();
$editArea=$editRole=null;
if (($_GET['edit']??'')==='area') $editArea=$contactAreas[0];
if (($_GET['edit']??'')==='role') $editRole=$contactRoles[0];
$contactForm=(($_GET['edit']??'')==='contact') ? $contacts[3] : ['id'=>0,'name'=>'','first_name'=>'','last_name'=>'','salutation'=>'','email'=>'','phone'=>'','mobile'=>'','is_active'=>1,'is_processor'=>1,'is_sales'=>0,'sort_order'=>100];
if (!empty($contactForm['id']) && empty($contactForm['first_name']) && empty($contactForm['last_name'])) { $parts=App\Services\PersonNameService::parts($contactForm['name']); $contactForm['first_name']=$parts['first_name']; $contactForm['last_name']=$parts['last_name']; }
$contactForm += ['is_active'=>1,'is_processor'=>1,'is_sales'=>0,'signature_text'=>'Testsignatur','show_on_pdf_default'=>1];
$linkedUsersByContact=[];
if (isset($_GET['linked'])) $linkedUsersByContact[(int)$contactForm['id']]=[['id'=>100,'first_name'=>'Jörg','last_name'=>'Müller','name'=>'Jörg Müller','email'=>'user@example.test','signature_text'=>'Signatur aus Benutzerprofil']];
$orderMailContacts=[];$hasContactSoftDelete=true;$showDeletedContacts=false;$contactStatusFilter='';
$responsibilityMatrix=App\Services\ContactResponsibilityMatrixService::prepare($pdo,$contactAreas,$departments,$contacts,(int)($editArea['id']??0));
$contactDepartmentsReady=App\Services\ContactDepartmentService::ready($pdo);
$contactDepartmentAssignments=App\Services\ContactDepartmentService::additional($pdo,(int)$contactForm['id']);
echo (new App\Views\ViewRenderer())->render('settings/contacts',get_defined_vars());
