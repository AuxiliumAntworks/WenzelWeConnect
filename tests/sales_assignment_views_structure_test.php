<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';
function page_start(string $title,string $subtitle=''): void {echo '<h1>'.e($title).'</h1>';}
function page_end(): void {}
$_SESSION=['_csrf'=>'isolated-csrf'];$_POST=[];
$view=new App\Views\ViewRenderer();
$request=['id'=>4,'entity_type'=>'customer','entity_id'=>1,'customer_name'=>'Müller <Söhne>','requester_name'=>'Jörg <Müller>','created_at'=>'2026-09-07','previous_sales_label'=>'Bisheriger <Kundenbetreuer>','requested_contact_name'=>'Özlem Groß','reason'=>'Bitte <ändern>','status'=>'pending','notification_status'=>'failed','notification_error'=>'Kein Empfänger'];
$html=$view->render('sales-assignment/settings',['saved'=>false,'error'=>'','config'=>['user_ids'=>[7],'recipient_id'=>7],'users'=>[['id'=>7,'name'=>'Jörg Müller','email'=>'joerg@example.test']]]);
mailCheck(str_contains($html,'value="7" selected')&&str_contains($html,'value="7" checked'),'Configured user and recipient must be selected.');
mailCheck(!str_contains($html,'value="approve"'),'Configuration must not offer decisions.');
$html=$view->render('sales-assignment/review',['saved'=>false,'error'=>'','requests'=>[$request]]);
mailCheck(!str_contains($html,'name="user_ids[]"')&&!str_contains($html,'name="recipient_id"'),'Review must not expose configuration.');
foreach(['Müller &lt;Söhne&gt;','Bisheriger &lt;Kundenbetreuer&gt;','Özlem Groß','Bitte &lt;ändern&gt;','Kein Empfänger','value="approve"','value="reject"','name="_csrf"','id="request-4"'] as $text)mailCheck(str_contains($html,$text),'Request review missing escaped data/control: '.$text);
$request['status']='approved';
$html=$view->render('sales-assignment/review',['saved'=>true,'error'=>'','requests'=>[$request]]);
mailCheck(!str_contains($html,'value="approve"')&&!str_contains($html,'value="reject"'),'Decided requests must not offer another decision.');
$html=$view->render('sales-assignment/request',['type'=>'customer','id'=>1,'target'=>['label'=>'Müller & Söhne'],'options'=>[],'currentLabel'=>'Jörg Müller','back'=>'/system/customers/show?id=1','error'=>'','result'=>null]);
foreach(['Jörg Müller','Müller &amp; Söhne','name="reason"','name="contact_id"','name="_csrf"']as$text)mailCheck(str_contains($html,$text),'Request form missing: '.$text);
$root=dirname(__DIR__);
$routes=file_get_contents($root.'/app/Http/routes.php');
foreach(['get','post'] as $method){
    mailCheck(str_contains($routes,"\$router->$method('/system/settings/sales-assignments', [\\App\\Http\\Controller\\SalesAssignmentController::class, 'settings'], Router::SUPERADMIN);"),'Review/settings routes must require Superadmin.');
    mailCheck(str_contains($routes,"\$router->$method('/system/sales-assignment-requests/create', [\\App\\Http\\Controller\\SalesAssignmentController::class, 'request'], Router::LOGIN);"),'Request route must require login and contextual controller permission.');
}
$customerForm=file_get_contents($root.'/app/Services/CustomerFormService.php');
mailCheck(str_contains($customerForm, '$canManageSales = $id === 0 || $canManageSales;'), 'Customer creation must allow the creator to assign sales without granting edit rights for existing customers.');
mailCheck(strpos($customerForm, '$canManageSales = $id === 0 || $canManageSales;') < strpos($customerForm, "if (\$method==='POST')"), 'Creation permission must apply to both the form and saving, before the new customer ID is assigned.');
mailCheck(str_contains($customerForm,"unset(\$customerData['default_sales_contact_id'])"),'Customer update must omit protected sales column.');
mailCheck(str_contains($customerForm,"if (\$canManageSales && \\App\\Core\\DatabaseSchema::hasColumn(\$pdo, 'customers','default_sales_contact_id'))"),'Secondary customer save path must protect sales.');
$offerController=file_get_contents($root.'/app/Http/Controller/OfferController.php');
mailCheck(str_contains($offerController,"\$saved,\$_POST,\\App\\Services\\SalesAssignmentPolicy::canManage()"),'Offer write boundary must pass the trusted policy.');
foreach(['customers/form.php','customers/show.php','offers/form.php','offers/contact/assignment-editor.php'] as $file){
    $source=file_get_contents($root.'/app/Views/'.$file);
    mailCheck(str_contains($source,'$canManageSales')&&str_contains($source,"' disabled'"),'Assignment inputs must respect prepared permission: '.$file);
}
foreach(['request','settings','review'] as $name){
    $source=file_get_contents($root.'/app/Views/sales-assignment/'.$name.'.php');
    foreach(['Database::','->query(','->prepare(','::pdo('] as $sql)mailCheck(!str_contains($source,$sql),'New views must not query the database.');
}
$migration=file_get_contents($root.'/_database/migrations/310_sales_assignment_requests.sql');
mailCheck(str_contains($migration,"'sales.assignments.edit'")&&!str_contains($migration,'INSERT IGNORE INTO role_permissions'),'Assignment permission must not be automatically granted to ordinary roles.');
echo "sales assignment views and structure test passed\n";
