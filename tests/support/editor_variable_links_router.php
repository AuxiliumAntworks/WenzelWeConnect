<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/signature-links'){require __DIR__.'/editor_variable_links_signature_page.php';return true;}
require __DIR__.'/editor_variable_links_page.php';
