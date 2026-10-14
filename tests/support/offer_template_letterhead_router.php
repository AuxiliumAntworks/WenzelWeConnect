<?php
declare(strict_types=1);
namespace App\Auth {
 final class Auth {
  public static function requireLogin():void{}
  public static function requirePermission(string $p):void{}
  public static function user():array{return ['id'=>10];}
  public static function isViewAsActive():bool{return false;}
  public static function isImpersonating():bool{return false;}
 }
}
namespace App\Http { final class OfferModuleAccess { public static function requireReady():void{} } }
namespace {
$root=dirname(__DIR__,2);
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/')) return false;
if($path!=='/system/settings/pdf-templates'){http_response_code(404);exit;}
require $root.'/vendor/autoload.php';
session_name('annualLetterheadSynthetic');session_start();$_SESSION['user_id']=10;
$database=trim(file_get_contents(getenv('LETTERHEAD_FIXTURE_FILE')));
if(!preg_match('/^weconnect_letterhead_[a-f0-9]{10}$/D',$database))throw new \RuntimeException('Invalid fixture');
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-servicegroups';
$pdo=new \PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);
(new \ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function csrf_field():string{return '<input type="hidden" name="_csrf" value="'.e(App\Security\Csrf::token($_SESSION)).'">';}
function csrf_check():void{App\Security\Csrf::verifyRequest();}
function alert_saved():void{if(isset($_GET['saved']))echo '<p role="status">Synthetische Vorlage gespeichert und neu geladen.</p>';}
function page_back_action(string $href,string $label='Zurück',array $attributes=[]):void{$GLOBALS['fixture_back']=[$href,$label];}
function page_start(string $title,string $subtitle=''):void{
 echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).' – isolierte Prüfung</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css'] as $a)echo '<link rel="stylesheet" href="/'.$a.'">';
 echo '</head><body class="wc-design-system"><main class="uk-container w-container uk-margin-top">';
 $compact=false;$kicker='Einstellungen';$subtitleBadge=null;$subtitleAsBadge=false;$subtitleStatus='neutral';$headerAsideHtml='';
 if(isset($GLOBALS['fixture_back']))$headerAsideHtml=\App\Admin\Ui::button($GLOBALS['fixture_back'][1],$GLOBALS['fixture_back'][0],'secondary','arrow-left',['class'=>'wc-page-header__back','data-settings-back'=>'1']);
 $layout=file_get_contents(dirname(__DIR__,2).'/app/Admin/Layout.php');$start=strpos($layout,"echo '<header class=\"w-page-hero");$end=strpos($layout,"echo '</header>';",$start)+strlen("echo '</header>';");
 eval(substr($layout,$start,$end-$start));
}
function page_end():void{echo '</main><script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></body></html>';}

echo (new \App\Http\Controller\OfferTemplateLetterheadController())->index();
}
