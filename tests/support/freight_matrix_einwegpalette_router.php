<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$public=dirname(__DIR__,2).'/public';
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/')){
    $file=realpath($public.$path);
    if($file&&str_starts_with($file,$public.'/')&&is_file($file))return false;
    http_response_code(404);exit;
}
if($path!=='/preview'||$_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(404);exit;}
require __DIR__.'/freight_matrix_einwegpalette_preview.php';
