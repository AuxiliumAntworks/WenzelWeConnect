<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/preview') {
 if($_SERVER['REQUEST_METHOD']==='POST') { header('Content-Type: text/html; charset=utf-8'); unset($_POST['_csrf']); echo '<h1>Isolierter Formular-Empfang</h1><pre>'.htmlspecialchars(json_encode($_POST,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),ENT_QUOTES,'UTF-8').'</pre>'; return; }
 require __DIR__.'/offer_freight_texts_page.php'; return;
}
$file=realpath($root.'/public'.$path);
if($file && str_starts_with($file,$root.'/public/') && is_file($file) && in_array(pathinfo($file,PATHINFO_EXTENSION),['css','js','svg','png','jpg','woff','woff2','ttf'])) return false;
http_response_code(404); echo 'Not found';
