<?php
declare(strict_types=1);
namespace App\Auth { final class Auth { public static function requireLogin():void{} public static function requirePermission(string $p):void{} public static function isViewAsActive():bool{return false;} public static function isImpersonating():bool{return false;} public static function user():array{return ['id'=>1];} } }
namespace {
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $c)use($root):void{if(str_starts_with($c,'App\\'))require $root.'/app/'.str_replace('\\','/',substr($c,4)).'.php';});
$runtime='/private/tmp/weconnect-numbering-mariadb-'.posix_geteuid();
if(trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new \RuntimeException('Not synthetic');
$pdo=new \PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid(posix_geteuid())['name'],'',[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n')->fetch();if(realpath($server['d'])!==realpath($runtime.'/data')||!$server['n'])throw new \RuntimeException('Unsafe instance');
$db='weconnect_annual_numbering_preview';
if(PHP_SAPI==='cli'){
 if(($argv[1]??'')==='rollover'){$pdo->exec('USE '.$db);$previous=(int)\App\Services\AnnualNumberSequence::date()->format('Y')-1;$pdo->exec('UPDATE number_range_years SET number_year='.$previous);exit;}
 if(($argv[1]??'')==='drop'){$pdo->exec('DROP DATABASE IF EXISTS '.$db);exit;}
 $pdo->exec('CREATE DATABASE '.$db);$pdo->exec('USE '.$db);require __DIR__.'/tenant_numbering_fixture.php';
 foreach(\App\Database\MigrationRunner::splitStatements(file_get_contents($root.'/_database/migrations/446_annual_number_sequences.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("ALTER TABLE wenzel_contacts ADD role_title VARCHAR(100) DEFAULT '',ADD email VARCHAR(100) DEFAULT '';UPDATE wenzel_contacts SET name='Synthetischer Ansprechpartner mit besonders langem Namen',role_title='Innendienst',email='test@example.invalid' WHERE id=1");exit;
}
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($path,'/assets/')||str_starts_with($path,'/vendor/'))return false;
$pdo->exec('USE '.$db);(new \ReflectionProperty(\App\Core\Database::class,'pdo'))->setValue(null,$pdo);
session_start();$_SESSION['csrf']='synthetic-numbering-csrf';
require $root.'/app/Helpers/helpers.php';
function csrf_check():void{verify_csrf();}
function selected(mixed $a,mixed $b):string{return (string)$a===(string)$b?' selected':'';}
function page_back_action(string $url,string $label='Zurück'):void{}
function alert_saved():void{if(isset($_GET['saved']))echo '<div class="uk-alert-success" role="status">Einstellungen gespeichert.</div>';}
function page_start(string $title,string $subtitle=''):void {
 echo '<!doctype html><html lang="de"><head><meta name="viewport" content="width=device-width,initial-scale=1"><meta charset="utf-8"><title>'.e($title).'</title>';
 foreach(['vendor/uikit/uikit.min.css','assets/admin/admin-pro.css','assets/design-system/wc-design-system.css','assets/admin/company-picker.css'] as $asset)echo '<link rel="stylesheet" href="/'.$asset.'">';
 echo '<script src="/vendor/uikit/uikit.min.js"></script><script src="/vendor/uikit/uikit-icons.min.js"></script></head><body class="wc-design-system"><main class="uk-container w-container"><header class="w-page-hero wc-page-header"><div class="wc-page-header__content"><div class="w-page-kicker wc-page-header__kicker">Einstellungen</div><h1 class="wc-page-header__title">'.e($title).'</h1><p>'.e($subtitle).'</p></div></header>';
}
function page_end():void{echo '</main><script src="/assets/admin/company-picker.js"></script></body></html>';}
echo (new \App\Http\Controller\OfferNumberingController())->index();
}
