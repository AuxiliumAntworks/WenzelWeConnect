<?php
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/responsive'){ $width=max(320,min(1440,(int)($_GET['width']??390)));$page=($_GET['page']??'mail')==='templates'?'mail-templates':'mail';echo '<!doctype html><html><body><iframe title="Responsive Mailprüfung" width="'.$width.'" height="900" src="/system/settings/'.$page.'?tenant='.(int)($_GET['tenant']??2).'&actor='.urlencode((string)($_GET['actor']??'')).'"></iframe></body></html>';return;}
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($path==='/system/settings/mail-templates'){require __DIR__.'/tenant_mail_templates_page.php';return;}
require __DIR__.'/tenant_mail_settings_page.php';
