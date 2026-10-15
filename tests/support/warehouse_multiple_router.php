<?php
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if(in_array($path,['/offer','/settings','/state','/reset'],true)){require __DIR__.'/warehouse_multiple_page.php';return true;}
if(is_file(dirname(__DIR__,2).'/public'.$path))return false;
http_response_code(404);
