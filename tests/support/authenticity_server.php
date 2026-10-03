<?php
declare(strict_types=1);
// Local, synthetic HTTP integration fixture. Never load the project's .env or external transports.
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(404); exit; }
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_starts_with($path, '/assets/') || str_starts_with($path, '/vendor/')) { return false; }
require $root.'/app/bootstrap.php';
$testRoot = '/private/tmp/weconnect-authenticity-preview';
if (!is_dir($testRoot)) { mkdir($testRoot, 0700, true); }
$_ENV['AUTHENTICITY_CHECK_ENABLED']='1'; $_ENV['AUTHENTICITY_DIRECTORY']=$testRoot.'/proofs'; $_ENV['MAIL_LOG_DIRECTORY']=$testRoot.'/mails';
$pdo = new PDO('sqlite:'.$testRoot.'/test.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
(new ReflectionProperty(\App\Core\Database::class, 'pdo'))->setValue(null, $pdo);
$pdo->exec("CREATE TABLE IF NOT EXISTS app_tenants(id INTEGER PRIMARY KEY,code TEXT,name TEXT,entry_domain TEXT,access_enabled INTEGER);
    INSERT OR IGNORE INTO app_tenants VALUES(11,'wenzel','Wenzel Testunternehmen mit langem Namen & internationalen Niederlassungen','wenzel.example.test',1);
    CREATE TABLE IF NOT EXISTS offer_settings(setting_key TEXT,setting_value TEXT,is_active INTEGER);");
session_start();
if (!is_file($testRoot.'/fixture.json')) {
    $bytes="%PDF-1.7\nWeConnect synthetic authenticity test\0";
    file_put_contents($testRoot.'/synthetic-offer.pdf', $bytes);
    file_put_contents($testRoot.'/changed-offer.pdf', $bytes.'changed');
    $service=new \App\Services\AuthenticityService($pdo);
    $log=new \App\Services\MailLogService(indexWriter:static fn()=>null,authenticity:$service);
    $mail=new \App\Services\MailMessage('customer@example.test',str_repeat('Angebot Österreich & internationale Transportleistungen – ',3).'<script>unsafe()</script>','Synthetische Testmail','sender@example.test','Wenzel Test','',attachments:[['name'=>'test.pdf','content'=>$bytes]],format:'attachments',tenantId:11);
    $code='';
    $log->send($mail,'synthetic',static function($prepared)use(&$code):bool{preg_match('/Prüfcode: ([A-F0-9-]+)/',$prepared->body,$m);$code=$m[1];return true;});
    file_put_contents($testRoot.'/fixture.json',json_encode(['code'=>$code,'sha256'=>hash('sha256',$bytes)],JSON_THROW_ON_ERROR));
}
$_SERVER['HTTP_HOST']='wenzel.example.test';
if ($path==='/mail-preview') {
    $proof=(new \App\Services\AuthenticityService($pdo))->prepare(11);
    header('Content-Type: text/html; charset=utf-8');
    echo \App\Services\AuthenticityService::append('<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><p>Synthetische Nachricht zur Prüfung des Mailfußes.</p></body></html>',true,$proof);return;
}
$router=require $root.'/app/Http/routes.php';
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'Not found';}
