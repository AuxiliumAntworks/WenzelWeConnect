<?php
// Isolated synthetic preview. No live database, mail transport or production routes.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);exit('Preview only');}
if($path==='/settings'){require __DIR__.'/cooperation_mail_settings_preview.php';return;}
require __DIR__.'/cooperation_mail_preview.php';
