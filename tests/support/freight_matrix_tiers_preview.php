<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static function requireLogin():void{}
  public static function requirePermission(string $p):void{}
  public static function user():array{return ['id'=>(int)($_GET['actor']??4),'name'=>'Synthetische Prüfung'];}
  public static function isViewAsActive():bool{return false;}
  public static function isImpersonating():bool{return false;}
  public static function can(string $p):bool{return true;}
  public static function isSysadmin(?int $id=null):bool{return ($id??self::user()['id'])===4;}
 }
}
namespace App\Core {final class Database {public static function pdo():\PDO{return $GLOBALS['pdo'];}public static function optionalPdo():?\PDO{return self::pdo();}}}
namespace App\Http {final class OfferModuleAccess {public static function requireReady():void{}}}
namespace {
 if(PHP_SAPI!=='cli-server'||!in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)){http_response_code(404);exit;}
 $root=dirname(__DIR__,2);$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
 if(preg_match('~^/(assets|vendor)/~',$path)){
  $file=realpath($root.'/public'.$path);if(!$file||!str_starts_with($file,$root.'/public/')){http_response_code(404);exit;}
  $mime=['css'=>'text/css','js'=>'text/javascript','svg'=>'image/svg+xml','woff2'=>'font/woff2','woff'=>'font/woff','ttf'=>'font/ttf','png'=>'image/png'];header('Content-Type: '.($mime[pathinfo($file,PATHINFO_EXTENSION)]??'application/octet-stream'));readfile($file);exit;
 }
 if($path==='/tests/editorjs-paste'){header('Content-Type: text/html; charset=utf-8');readfile(__DIR__.'/editorjs-paste.html');exit;}
 if($path==='/tests/editorjs_paste_browser_test.js'){header('Content-Type: text/javascript');readfile(dirname(__DIR__).'/editorjs_paste_browser_test.js');exit;}
 session_start();if(isset($_GET['legacy']))$_SESSION['matrix_tiers_legacy']=$_GET['legacy']==='1';$_ENV['TENANT_DESIGN_PARAMETERS']=!empty($_SESSION['matrix_tiers_legacy'])?'0':'1';$_ENV['APP_ENV']='local';
 spl_autoload_register(static function(string $c):void{if(str_starts_with($c,'App\\')){$f=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($c,4)).'.php';if(is_file($f))require_once $f;}});
 $uid=posix_geteuid();$runtime='/private/tmp/weconnect-design-mariadb-'.$uid;
 if(is_link($runtime)||fileowner($runtime)!==$uid||trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic instance required');
 $db=trim(file_get_contents($runtime.'/fixture-db.txt'));
 if(!preg_match('/^weconnect_design_test_[a-f0-9]+$/D',$db))throw new RuntimeException('Synthetic fixture only');
 $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
 function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
 function csrf_field():string{$_SESSION['csrf']??=bin2hex(random_bytes(20));return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
 function csrf_check():void{if(!hash_equals($_SESSION['csrf'],(string)($_POST['csrf']??'')))throw new RuntimeException('CSRF');}
 function require_login():void{}
 function current_user_id():int{return App\Auth\Auth::user()['id'];}
 function alert_saved():void{App\Admin\Ui::alertSaved();}
 function page_start(string $title,string $subtitle=''):void{
  App\Admin\Layout::htmlStart($title);
  echo '<main class="uk-container w-container uk-margin-large-top uk-margin-large-bottom"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><span class="w-page-kicker wc-page-header__kicker">EINSTELLUNGEN · SYNTHETISCH</span><h1 class="w-page-title wc-page-header__title">'.e($title).'</h1><p class="w-page-subtitle wc-page-header__subtitle">'.e($subtitle).'</p></div><div class="wc-page-header__aside">'.App\Admin\SettingsNavigation::backButton($_SERVER['REQUEST_URI']).'</div></header>';
 }
 function page_end():void{echo '</main>';App\Admin\Layout::htmlEnd();}
 if($path==='/system/settings/design-media'){echo (new App\Http\Controller\TenantDesignParameterController())->media();exit;}
 $method=$_SERVER['REQUEST_METHOD']??'GET';
 $postPaths=['/system/settings/design','/system/settings/project-colors','/system/settings/customer-portal','/system/settings/design-system/spacing'];
 if($method==='POST'&&!in_array(rtrim($path,'/'),$postPaths,true)){http_response_code(405);exit;}
 $page=basename(rtrim($path,'/'));if($path==='/system/settings/design-system/spacing')$page='design-system';
 if(!in_array($page,['design','design-patterns','design-system','project-colors','customer-portal'],true)){http_response_code(404);exit;}
 echo !empty($_SESSION['matrix_tiers_legacy']) ? (new App\Http\Controller\DesignSettingsController())->index() : (new App\Http\Controller\TenantDesignParameterController())->page($page);
}
