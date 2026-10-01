<?php
// Loopback-only synthetic visual fixture. Never loads application .env or production data.
if(!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(403);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/responsive-preview'){
 echo '<!doctype html><html><head><title>Mobile Formularprüfung</title></head><body style="margin:0"><iframe title="Ausschreibungsformular mobil" src="/system/tenders/create?tenant=1" style="border:0;width:390px;height:844px"></iframe></body></html>';return;
}
if($path==='/system/tenders/portals'){
    $_GET['tenant_demo']=1;require __DIR__.'/tender_portal_page.php';return;
}
if($path==='/system/tenders/create'){
    $_GET['form_demo']=1;require __DIR__.'/tender_portal_page.php';return;
}
if(in_array($path,['/system/tenders/contact-search','/system/tenders/customer-search','/system/tenders/portal-options','/system/tenders/processor-search'],true)){
 header('Content-Type: application/json');
 $items=match($path){
 '/system/tenders/processor-search'=>[['id'=>1,'name'=>'Innendienst, Irene','subline'=>'irene@example.invalid']],
 '/system/tenders/customer-search'=>[['id'=>1,'name'=>'Musterunternehmen','number'=>'K000001','city'=>'Wien'],['id'=>2,'name'=>'Zweites Unternehmen','number'=>'K000002']],
 '/system/tenders/contact-search'=>(($_GET['customer_id']??'')==='1'?[['id'=>1,'name'=>'Mustermann, Maximilian','subline'=>'Disposition'],['id'=>4,'name'=>'Musterfrau, Maria','subline'=>'Einkauf · maria@example.invalid']]:[['id'=>2,'name'=>'Anderer Kontakt','subline'=>'Zweites Unternehmen']]),
 default=>(($_GET['customer_id']??'')==='1'?[['id'=>1,'name'=>'Unternehmensportal','url'=>'https://portal.example.invalid','is_active'=>1]]:[])};
 echo json_encode(['items'=>$items]);return;
}
if($path==='/system/tenders/portals/credentials'){
    header('Content-Type: application/json');
    echo json_encode(!empty($_POST['context'])&&!empty($_POST['signature'])?['password'=>'synthetic visual test']:['error'=>'Signed fields missing']);return;
}
if($path==='/system/tenders/portals/customers'){
    $argv=[__FILE__,$_GET['q']??''];require __DIR__.'/tender_portal_search.php';return;
}
$public=realpath(__DIR__.'/../../public');$file=realpath($public.$path);
if($file&&str_starts_with($file,$public.'/')&&is_file($file)&&in_array(pathinfo($file,PATHINFO_EXTENSION),['js','css','svg','woff','woff2','png'],true)){
    header('Content-Type: '.match(pathinfo($file,PATHINFO_EXTENSION)){'js'=>'application/javascript','css'=>'text/css','svg'=>'image/svg+xml','png'=>'image/png',default=>'font/woff2'});readfile($file);return;
}
http_response_code(404);
