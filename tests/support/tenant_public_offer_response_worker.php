<?php
declare(strict_types=1);
// Subprocess for the synthetic race test, never an HTTP endpoint or server tool.
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$uid=posix_geteuid();$runtime=(string)($input['runtime']??'');$database=(string)($input['database']??'');
if(!str_starts_with($runtime,'/private/tmp/weconnect-mariadb-'.$uid)||is_link($runtime)||!is_dir($runtime)||fileowner($runtime)!==$uid||trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1'||!preg_match('/^weconnect_public_links_test_[a-f0-9]{12}$/D',$database))throw new RuntimeException('Synthetic fixture required');
spl_autoload_register(static function(string $class):void{
    if(str_starts_with($class,'App\\')){$file=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}
});
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$s=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if(realpath($s['datadir'])!==realpath($runtime.'/data')||(int)$s['socket_only']!==1||$s['events']!=='OFF')throw new RuntimeException('Isolated socket-only database required');
$pdo->exec('SET innodb_lock_wait_timeout=8');
$_ENV['APP_ENV']='local';$_ENV['TENANT_OFFER_READS']='1';$_ENV['TENANT_PUBLIC_OFFER_LINKS']='1';
$effect=static fn(string $stage):Closure=>static function(array $offer,string $action)use($pdo,$stage):void{
    if($pdo->inTransaction())throw new RuntimeException('Effect before commit');
    $pdo->prepare('INSERT INTO response_effects(stage,offer_id,tenant_id,action_type) VALUES(?,?,?,?)')->execute([$stage,$offer['id'],$offer['tenant_id'],$action]);
};
echo json_encode(['connection_id'=>(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn()])."\n";flush();
echo json_encode(App\Services\OfferPortalActionService::applyPublic($pdo,(string)$input['token'],['customer_action'=>'accepted'],['HTTP_HOST'=>'weconnect.wenzel-logistics.com'],$effect('archive'),$effect('notify')))."\n";
