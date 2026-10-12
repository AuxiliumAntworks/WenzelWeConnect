<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$public=dirname(__DIR__,2).'/public';
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/')){
 $file=realpath($public.$path);
 if($file&&str_starts_with($file,$public.'/')&&is_file($file))return false;
 http_response_code(404);exit;
}
if ($path === '/settings' || $path === '/settings-preview') {
 putenv('MATRIX_VIEW_BASELINE='.(!empty($_GET['before']) ? dirname(__DIR__,2).'/baseline' : dirname(__DIR__,2)));
 $argv[1]=$path === '/settings-preview' ? json_encode(['matrix_import_text'=>"Zonen\tAT\t1\n1\tFP\t50",'matrix_import_price_basis'=>'FP']) : '{}';
 require __DIR__.'/freight_matrix_import_selection_page.php';
 return;
}
require __DIR__.'/freight_wp_retirement_page.php';
