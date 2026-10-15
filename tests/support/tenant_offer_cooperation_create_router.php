<?php
declare(strict_types=1);
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
if($path!=='/'&&is_file(dirname(__DIR__,2).'/public'.$path))return false;
require __DIR__.'/tenant_offer_cooperation_create_preview.php';
