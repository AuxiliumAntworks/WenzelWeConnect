<?php
declare(strict_types=1);
require __DIR__.'/mail_communication_bootstrap.php';
function page_start(string $title,string $subtitle=''): void {echo '<!doctype html><html lang="de"><head><meta charset="utf-8"></head><body><main class="w-container"><h1>'.e($title).'</h1>';}
function page_end(): void {echo '</main></body></html>';}
$_SESSION=['_csrf'=>'isolated-csrf'];$_POST=[];
$mode=$argv[1]??'request';
$view=new App\Views\ViewRenderer(getenv('SALES_ASSIGNMENT_VIEW_ROOT')?:null);
if($mode==='review'){
    $request=['id'=>4,'entity_type'=>'customer','entity_id'=>1,'customer_name'=>'Müller & Söhne','requester_name'=>'Jörg Müller','created_at'=>'2026-09-09','previous_sales_label'=>'Bisheriger Kundenbetreuer','requested_contact_name'=>'Özlem Groß','reason'=>'Bitte übernehmen','status'=>'pending','notification_status'=>'sent','notification_error'=>''];
    echo $view->render('sales-assignment/review',['saved'=>false,'error'=>'','requests'=>[$request]]);
}else{
    $result=$mode==='success'?['id'=>4,'notification_status'=>'failed']:null;
    $error=$mode==='error'?'Diese Kundenbetreuer-Zuordnung besteht bereits.':'';
    echo $view->render('sales-assignment/request',['type'=>'customer','id'=>1,'target'=>['label'=>'Müller & Söhne'],'options'=>[],'currentLabel'=>'Jörg Müller','back'=>'/system/customers/show?id=1','error'=>$error,'result'=>$result]);
}
