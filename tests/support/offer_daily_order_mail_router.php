<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/baseline')require __DIR__.'/offer_contact_pdf_defaults_page.php';
else require __DIR__.'/offer_daily_order_mail_page.php';
