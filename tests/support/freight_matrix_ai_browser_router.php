<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$root=dirname(__DIR__,2);
if($path==='/import'){require __DIR__.'/freight_matrix_ai_import_page.php';return;}
if($path==='/preview'){require __DIR__.'/freight_matrix_ai_page.php';return;}
if($path==='/system/settings/ai'){require __DIR__.'/ai_settings_page.php';return;}
if($path==='/system/offers/freight/'&&$_SERVER['REQUEST_METHOD']==='POST'){
    // Browser coordination fixture; deliberately no database or network writes.
    header('Content-Type: application/json');echo json_encode(['action'=>$_POST['freight_ai_action']??null,'token'=>$_POST['freight_ai_token']??null,'source'=>$_POST['excel_matrix_data']??null,'basis'=>$_POST['matrix_import_price_basis']??null,'file'=>isset($_FILES['freight_ai_file'])&&($_FILES['freight_ai_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE]);return;
}
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/')){
    $file=realpath($root.'/public'.$path);if($file&&str_starts_with($file,realpath($root.'/public').'/')&&is_file($file)){header('Content-Type: '.match(pathinfo($file,PATHINFO_EXTENSION)){'css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml',default=>'application/octet-stream'});readfile($file);return;}
}
http_response_code(404);echo 'Not found';
