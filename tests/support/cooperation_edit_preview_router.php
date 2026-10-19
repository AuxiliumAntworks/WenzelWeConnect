<?php
// Synthetic UI fixture only; no production data or writes.
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
if($_SERVER['REQUEST_METHOD']==='POST'){header('Content-Type: text/plain; charset=utf-8');echo json_encode(['synthetic'=>true,'intro_text'=>$_POST['intro_text']??null],JSON_UNESCAPED_UNICODE);return;}
if($path==='/actions'||$path==='/system/offers/show'){require __DIR__.'/cooperation_edit_actions_preview.php';return;}
require __DIR__.'/cooperation_edit_preview.php';
