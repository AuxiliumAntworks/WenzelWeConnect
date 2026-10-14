<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/settings'){require __DIR__.'/offer_intro_settings_page.php';return;}
require __DIR__.'/offer_intro_form_page.php';
