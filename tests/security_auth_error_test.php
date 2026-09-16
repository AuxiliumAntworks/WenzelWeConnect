<?php
declare(strict_types=1);
$root=dirname(__DIR__);$tmp=sys_get_temp_dir().'/weconnect-auth-error-'.bin2hex(random_bytes(6));mkdir($tmp,0700);
try{
 foreach(['login','2fa','device-verify'] as $page){
  $source=file_get_contents($root.'/public/admin/'.$page.'/index.php');
  $source=str_replace(['<?php','declare(strict_types=1);',"require __DIR__ . '/../_direct_bootstrap.php';"],'',$source);
  $prefix='<?php declare(strict_types=1); namespace App\\Core { final class Database { public static function optionalPdo(): ?\PDO { try { return self::pdo(); } catch (\Throwable) { return null; } } public static function pdo(): never { throw new \\RuntimeException("PRIVATE_DATABASE_ERROR /srv/private/config.php credential-sentinel"); } } } namespace {';
  $prefix.='require '.var_export($root.'/app/bootstrap.php',true).'; ini_set("display_errors","0"); ini_set("log_errors","1"); ini_set("error_log",'.var_export($tmp.'/errors.log',true).');';
  $prefix.='$_SERVER["REQUEST_METHOD"]="GET"; $_SESSION=["pre_2fa_user_id"=>7,"pre_device_user_id"=>7]; function direct_verify_csrf():void {} function direct_csrf_field():string{return "";} function direct_admin_html_start(string $title):void {echo "<h1>".e($title)."</h1>";} function direct_admin_html_end():void {} function direct_auth_brand():void {}';
  $file=$tmp.'/'.$page.'.php';file_put_contents($file,$prefix.$source.'}');
  $pipes=[];$process=proc_open([PHP_BINARY,$file],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
  $body=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($process);
  if($code!==0 || $stderr!=='' || !str_contains($body,'AUTH-') || str_contains($body,'PRIVATE_DATABASE_ERROR') || str_contains($body,'credential-sentinel') || str_contains($body,'/srv/private'))throw new RuntimeException($page.' leaks errors or fails rendering');
 }
 $log=file_get_contents($tmp.'/errors.log');if(!str_contains($log,'PRIVATE_DATABASE_ERROR')||!str_contains($log,'AUTH-'))throw new RuntimeException('Private diagnostics missing');
 $direct=file_get_contents($root.'/public/admin/_direct_bootstrap.php');if(!str_contains($direct,'ErrorDisplay::configure(false)'))throw new RuntimeException('Authentication debug display not disabled');
 echo "authentication exception disclosure tests passed\n";
}finally{foreach(glob($tmp.'/*') as $file)unlink($file);rmdir($tmp);}
