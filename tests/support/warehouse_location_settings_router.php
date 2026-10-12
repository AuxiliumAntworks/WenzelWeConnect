<?php
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path==='/warehouse') { require __DIR__.'/warehouse_location_settings_page.php'; return true; }
$file=dirname(__DIR__,2).'/public'.$path;
if(is_file($file)){return false;}
http_response_code(404);
