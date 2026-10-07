<?php
declare(strict_types=1);
namespace App\Auth { final class Auth {
 public static function requireLogin():void{} public static function requirePermission(string $p):void{}
 public static function user():array{return ['id'=>1];} public static function isViewAsActive():bool{return false;} public static function isImpersonating():bool{return false;}
 public static function isSysadmin():bool{return true;}
} }
namespace App\Http { final class OfferModuleAccess {public static function requireReady():void{}} final class OfferBlockPrerequisites {public static function requireBlocks():void{}} }
namespace {
if(!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)){http_response_code(403);exit;}
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\')){$path=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($path))require_once $path;}});
require_once $root.'/app/Helpers/helpers.php';
session_start();$_SESSION['csrf_token']??='synthetic-contact-test-only';
$db=trim(file_get_contents('/private/tmp/weconnect-contact-tenancy-20261007/preview-db'));
if(!preg_match('/^weconnect_contacts_test_[a-f0-9]+$/D',$db))throw new \RuntimeException('Synthetic DB required');
$pdo=new \PDO('mysql:unix_socket=/private/tmp/weconnect-mariadb-'.posix_geteuid().'-contacts-20261007/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC,\PDO::ATTR_EMULATE_PREPARES=>false]);
(new \ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
function csrf_check():void{if(!hash_equals(csrf_token(),(string)($_POST['_csrf']??'')))throw new \DomainException('CSRF ungültig.');}
function current_user_is_superadmin():bool{return true;}
function current_user_is_sysadmin():bool{return true;}
function current_user_id():int{return 1;}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function checked(bool $v):string{return $v?' checked':'';}
function alert_saved():void{if(isset($_GET['saved']))echo '<div class="uk-alert-success">Gespeichert</div>';}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/editor-variables.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><h1 class="wc-page-header__title">'.e($title).'</h1><p>'.e($subtitle).'</p></div></header>';
}
function page_end():void{
 echo '</main>';
 foreach(['vendor/uikit/uikit.min.js','vendor/uikit/uikit-icons.min.js','vendor/editorjs/editorjs.umd.js','vendor/editorjs/header.umd.js','vendor/editorjs/list.umd.js','assets/admin/editor-variables.js','assets/admin/editorjs-init.js'] as $asset)echo '<script src="/'.$asset.'"></script>';
 echo '</body></html>';
}
$section=basename(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH));
if(!in_array($section,['contacts','departments','order-mail','responsibilities','contact-roles'],true)){http_response_code(404);exit;}
(new \App\Http\Controller\TenantContactSettingsController())->index($section);
}
