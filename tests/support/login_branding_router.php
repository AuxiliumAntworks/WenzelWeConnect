<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli-server' || ($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1') {http_response_code(404);exit;}
if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET'){http_response_code(405);exit;}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
$root=dirname(__DIR__,2);
if(str_starts_with($path,'/assets/') || str_starts_with($path,'/vendor/')) {
 $file=realpath($root.'/public'.$path);
 if(!$file||!(str_starts_with($file,$root.'/public/assets/') || str_starts_with($file,$root.'/public/vendor/'))||!is_file($file)){http_response_code(404);exit;}
 $mime=match(pathinfo($file,PATHINFO_EXTENSION)){'css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','png'=>'image/png','woff2'=>'font/woff2',default=>'application/octet-stream'};
 header('Content-Type: '.$mime);readfile($file);exit;
}
$_SERVER['HTTP_HOST']='wemail.global-mind.at';
require __DIR__.'/login_branding_fixture.php';loginBrandingFixture();
$_ENV['TENANT_WORKSPACE_UI']='0';$_ENV['TENANT_DESIGN_PARAMETERS']='0';
if($path==='/asset/login-logo'){(new App\Services\BrandAssetService())->loginLogo();}
if($path==='/asset/login-background'){(new App\Services\BrandAssetService())->loginBackground();}
if($path==='/asset/favicon'){(new App\Services\BrandAssetService())->favicon();}
if($path==='/system/login/password/'){require $root.'/public/admin/login/password/index.php';return;}
if($path==='/system/login'){require $root.'/public/admin/login/index.php';return;}
http_response_code(404);
