<?php
namespace App\Auth {
final class Auth {
 public static function requireLogin():void{if(empty($_SESSION['test_actor'])){http_response_code(401);exit;}}
 public static function requirePermission(string $p):void{self::requireLogin();}
 public static function user():array{return ['id'=>(int)$_SESSION['test_actor']];}
 public static function isViewAsActive():bool{return !empty($_SESSION['test_view']);}
 public static function isImpersonating():bool{return false;}
}
}
namespace App\Http {
final class OfferModuleAccess { public static function requireReady():void{} }
final class OfferBlockPrerequisites { public static function requireBlocks():void{} }
}
namespace {
if(str_starts_with(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),'/assets/')||str_starts_with(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH),'/vendor/'))return false;
require dirname(__DIR__,2).'/vendor/autoload.php';
require_once dirname(__DIR__,2).'/app/Helpers/helpers.php';
session_name('pdfTemplateHttpFixture');session_start();$_SESSION['csrf']??=bin2hex(random_bytes(24));
function csrf_check():void{verify_csrf();}
$db=getenv('WECONNECT_PDF_TEMPLATE_TEST_DB');if(!is_string($db)||!preg_match('/^test_pdf_template_layout_[a-f0-9]{12}$/D',$db))throw new \RuntimeException('Synthetic DB required');
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new \RuntimeException('Wrong local instance');
$pdo=new \PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir dir,@@skip_networking offline')->fetch();if(realpath($server['dir'])!==realpath($runtime.'/data')||(int)$server['offline']!==1)throw new \RuntimeException('Wrong DB');
(new \ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
if(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)==='/fixture-login'){$_SESSION['test_actor']=(int)($_GET['actor']??1);$_SESSION['test_view']=isset($_GET['view']);echo 'synthetic session';return;}
if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') { echo (new \App\Http\Controller\OfferPdfTemplateSettingsController())->save(); return; }
\App\Auth\Auth::requireLogin();
$isCover=isset($_GET['cover']);$editBlock=$isCover?['id'=>1,'code'=>'cover.customer','group_code'=>'cover']:['id'=>2,'code'=>'intro.signature','group_code'=>'intro'];
$pdfTemplatePanel=\App\Services\OfferBlockPdfTemplatePanel::load($pdo,$editBlock);
require __DIR__.'/offer_pdf_template_settings_page.php';
}
