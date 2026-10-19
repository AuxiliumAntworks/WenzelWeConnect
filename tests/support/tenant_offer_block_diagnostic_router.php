<?php
declare(strict_types=1);
// Real read-only MariaDB/Auth/Router/controller/view. Only session login and page frame are fixtures.
if(PHP_SAPI!=='cli-server'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-numbering-mariadb-'.$uid;
$db=(string)getenv('WECONNECT_DIAGNOSTIC_TEST_DB');$temp=(string)getenv('WECONNECT_DIAGNOSTIC_TEST_DIR');
if(!preg_match('/^weconnect_diagnostic_[a-f0-9]{12}$/D',$db)
    ||is_link($runtime)||!is_dir($runtime)||fileowner($runtime)!==$uid
    ||trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1'
    ||is_link($temp)||!is_dir($temp)||fileowner($temp)!==$uid||realpath(dirname($temp))!=='/private/tmp'
    ||!str_starts_with(basename($temp),'weconnect-diagnostic-'))throw new RuntimeException('Isolated synthetic instance required');
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void{
    if(str_starts_with($class,'App\\')){ $file=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require $file; }
});
require $root.'/app/Helpers/helpers.php';
final class DiagnosticTracePDO extends PDO
{
    public array $trace=[];
    public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false
    { $this->trace[]=$query;return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$args); }
    public function prepare(string $query,array $options=[]): PDOStatement|false
    { $this->trace[]=$query;return parent::prepare($query,$options); }
    public function exec(string $statement): int|false
    { $this->trace[]=$statement;return parent::exec($statement); }
}
$pdo=new DiagnosticTracePDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$db.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
if(realpath($server['d'])!==realpath($runtime.'/data')||(int)$server['n']!==1||$server['e']!=='OFF')throw new RuntimeException('Wrong database server');
$pdo->exec('START TRANSACTION READ ONLY');$pdo->trace=[];
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['TENANT_WORKSPACE_UI']='0';
session_save_path($temp);session_name('DIAGNOSTIC_SYNTHETIC');session_start();
register_shutdown_function(static function()use($pdo,$temp):void{
    file_put_contents($temp.'/sql.jsonl',json_encode(['sql'=>$pdo->trace],JSON_THROW_ON_ERROR)."\n",FILE_APPEND|LOCK_EX);
    if($pdo->inTransaction())$pdo->rollBack();
});
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/fixture/session'){
    $actor=(int)($_GET['actor']??1);if(!in_array($actor,[0,1,2,3,4,5],true)){http_response_code(400);exit;}
    $_SESSION=['user_id'=>$actor,'2fa_passed'=>($_GET['mfa']??'1')==='1','device_credential_id'=>10+$actor];
    if(isset($_GET['view']))$_SESSION['superadmin_view_role_id']=3;
    echo 'session';return;
}
function require_login():void{App\Auth\Auth::requireLogin();}
function page_start(string $title,string $subtitle='',mixed $badge=null,string $kicker=''):void{
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title></head><body><main><h1>'.e($title).'</h1><p>'.e($subtitle).'</p>';
}
function page_end():void{echo '</main></body></html>';}
if($path==='/fixture/reference'){
    // Same original handler, outside the migration boundary; preserve the displayed request URI.
    $_SERVER['REQUEST_URI']=str_replace('/fixture/reference','/system/offers/load-block-check',$_SERVER['REQUEST_URI']);
    (new App\Http\Controller\OfferController())->loadBlockCheck();return;
}
$router=require $root.'/app/Http/routes.php';
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'No route';}
