<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/system/offers/create'){require __DIR__.'/offer_creation_template_page.php';return true;}
if($path==='/system/settings/block-templates'){require __DIR__.'/offer_template_compact_page.php';return true;}
http_response_code(404);echo 'Synthetic preview route not found';
