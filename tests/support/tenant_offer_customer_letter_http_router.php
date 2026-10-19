<?php
declare(strict_types=1);
// Actual Router/Auth/tenant services on a guarded synthetic database. No production bootstrap/.env.
if(PHP_SAPI!=='cli-server'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);$loader=require $root.'/vendor/autoload.php';$loader->setPsr4('App\\',$root.'/app');
require $root.'/app/Helpers/helpers.php';
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
$db=(string)getenv('WECONNECT_LETTER_HTTP_DB');$out=(string)getenv('WECONNECT_LETTER_HTTP_OUT');
if(!preg_match('/^weconnect_offer_workflow_test_[a-f0-9]{12}$/D',$db)||is_link($runtime)||fileowner($runtime)!==$uid
 ||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1'
 ||is_link($out)||fileowner($out)!==$uid||realpath(dirname($out))!=='/private/tmp'||!str_starts_with(basename($out),'weconnect-letter-http-'))throw new RuntimeException('Isolated fixture required');
final class LetterHttpPdo extends PDO {
 public array $statements=[];
 public function exec(string $sql):int|false{$this->statements[]=$sql;return parent::exec($sql);}
 public function prepare(string $sql,array $options=[]):PDOStatement|false{$this->statements[]=$sql;return parent::prepare($sql,$options);}
 public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false{$this->statements[]=$sql;return $mode===null?parent::query($sql):parent::query($sql,$mode,...$args);}
}
$pdo=new LetterHttpPdo('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
if(realpath($server['d'])!==realpath($runtime.'/data')||(int)$server['n']!==1||$server['e']!=='OFF')throw new RuntimeException('Wrong database');
$pdo->exec('USE `'.$db.'`');$pdo->statements=[];
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_WORKSPACE_UI']='1';
$_ENV['APP_KEY']='synthetic-offer-letter-pdf-test-key-only-20261016';
session_save_path($out);session_name('LETTER_SYNTHETIC');session_start();
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if($path==='/fixture/session') {
 $actor=(int)($_GET['actor']??1);if(!in_array($actor,[0,1,2,3],true))throw new RuntimeException('Unknown actor');
 $_SESSION=['user_id'=>$actor,'2fa_passed'=>($_GET['mfa']??'1')==='1','device_credential_id'=>(int)($_GET['device']??10+$actor)];
 if(isset($_GET['view']))$_SESSION['superadmin_view_role_id']=80;
 if(isset($_GET['impersonate'])){$_SESSION['superadmin_impersonation_origin_user_id']=3;$_SESSION['superadmin_impersonated_user_id']=$actor;$_SESSION['device_credential_id']=13;}
 $workspace=new App\Tenancy\TenantWorkspace($pdo);$workspace->state($actor,$_SESSION);
 $_SESSION['tenant_workspace']['tenant']=(int)($_GET['workspace']??1);
 $_SESSION['fixture_mode']=$_GET['mode']??'1';$_SESSION['fixture_env']=$_GET['env']??'local';
 echo 'session';return;
}
$_ENV['TENANT_OFFER_READS']=$_SESSION['fixture_mode']??'1';$_ENV['APP_ENV']=$_SESSION['fixture_env']??'local';
register_shutdown_function(static function()use($pdo,$out,$path):void {
 file_put_contents($out.'/requests.jsonl',json_encode(['path'=>$path,'status'=>http_response_code(),'session_closed'=>session_status()!==PHP_SESSION_ACTIVE,'transaction'=>$pdo->inTransaction(),'sql'=>$pdo->statements],JSON_THROW_ON_ERROR)."\n",FILE_APPEND);
});
function current_user_is_superadmin():bool{return App\Auth\Auth::isSuperadmin();}
function current_user_id():int{return (int)(App\Auth\Auth::user()['id']??0);}
$router=require $root.'/app/Http/routes.php';
if(!$router->dispatch($_SERVER['REQUEST_METHOD'],$path)){http_response_code(404);echo 'Missing route';}
