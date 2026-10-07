<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$public=getenv('WECONNECT_TEST_PUBLIC_ROOT');
if($public&&preg_match('~^/(assets|vendor)/~',$path)){$file=realpath($public.$path);$base=realpath($public);if($file&&is_file($file)&&str_starts_with($file,$base.'/')){header('Content-Type: '.match(pathinfo($file,PATHINFO_EXTENSION)){'css'=>'text/css','js'=>'application/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2',default=>'application/octet-stream'});readfile($file);return;}}
if($path==='/preview'){require __DIR__.'/tenant_offer_mail_form_preview.php';return;}
http_response_code(404);
