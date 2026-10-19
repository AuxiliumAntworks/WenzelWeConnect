<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
spl_autoload_register(static function(string $class)use($root):void{if(str_starts_with($class,'App\\')){$p=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($p))require $p;}});
require_once $root.'/app/Helpers/helpers.php';
function documentHttpTestDatabase():PDO {
 $uid=posix_geteuid();$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME') ?: '/private/tmp/weconnect-mariadb-'.$uid;$db=(string)getenv('WECONNECT_DOCUMENT_HTTP_DB');
 if(preg_match('~^/private/tmp/weconnect-mariadb-'.preg_quote((string)$uid,'~').'(?:-offer-transition-[a-z0-9_]+)?$~D',$runtime)!==1)throw new RuntimeException('Invalid synthetic runtime path');
 if(!preg_match('/^weconnect_offer_workflow_test_[a-f0-9]{12}$/D',$db)||is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Synthetic database required');
 $pdoClass=getenv('WECONNECT_DOCUMENT_AUDITED_TEST')==='1'?App\Core\AuditedPDO::class:PDO::class;
 $p=new $pdoClass('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
 $s=$p->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();if(realpath($s['d'])!==realpath($runtime.'/data')||(int)$s['n']!==1||$s['e']!=='OFF')throw new RuntimeException('Wrong database');$p->exec('USE `'.$db.'`');return $p;
}
