<?php
declare(strict_types=1);
// Child process for the real CLI. Only the already verified synthetic socket/database is accepted.
[$runner,$runtime,$database,$fixtureRoot] = array_splice($argv,0,4);
$uid=posix_geteuid();
if (!preg_match('~^/private/tmp/weconnect-mariadb-'.$uid.'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)
    || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1'
    || !preg_match('/^weconnect_offer_workflow_test_[a-f0-9]{12}$/D',$database)
    || !preg_match('~^/private/tmp/weconnect-map-ownership-[a-f0-9]{12}$~D',$fixtureRoot)) throw new RuntimeException('Synthetic boundary required');
spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'App\\')) {
        $path=dirname(__DIR__,2).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if(is_file($path))require_once $path;
    }
});
$pdo=new App\Core\AuditedPDO('mysql:unix_socket='.$runtime.'/mysql.sock;dbname='.$database.';charset=utf8mb4',posix_getpwuid($uid)['name'],'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if(realpath($server['datadir'])!==realpath($runtime.'/data')||(int)$server['socket_only']!==1||$server['events']!=='OFF')throw new RuntimeException('Synthetic server required');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
array_unshift($argv,$fixtureRoot.'/tools/assign-address-map-ownership.php');
require $argv[0];
