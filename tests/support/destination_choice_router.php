<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$file=dirname(__DIR__,2).'/public'.$path;
if(is_file($file)) return false;
if($_SERVER['REQUEST_METHOD']==='POST') {
 header('Content-Type: application/json');
 echo json_encode(['synthetic_submission'=>$_POST]);return;
}
$argv=[__FILE__,json_encode($_GET)];
require __DIR__.'/tenant_offer_group_overview_preview.php';
