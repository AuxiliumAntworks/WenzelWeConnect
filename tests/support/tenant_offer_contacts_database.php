<?php
declare(strict_types=1);

// Shared only by local synthetic CLI/HTTP tests. Never reads .env or production bootstrap.
$root = dirname(__DIR__, 2);
spl_autoload_register(static function(string $class) use ($root): void {
    if (str_starts_with($class, 'App\\')) {
        $file=$root.'/app/'.str_replace('\\','/',substr($class,4)).'.php';
        if (is_file($file)) require $file;
    }
});
require_once $root.'/app/Helpers/helpers.php';
function offerContactsTestDatabase(bool $select = true): PDO
{
    $uid=posix_geteuid(); $runtime='/private/tmp/weconnect-numbering-mariadb-'.$uid;
    $db=(string)getenv('WECONNECT_OFFER_CONTACTS_TEST_DB');
    if (!preg_match('/^weconnect_offer_contacts_test_[a-f0-9]{12}$/D',$db)
        || is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid
        || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') {
        throw new RuntimeException('Guarded synthetic MariaDB required');
    }
    $pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch();
    if (realpath($server['d'])!==realpath($runtime.'/data') || (int)$server['n']!==1 || $server['e']!=='OFF') {
        throw new RuntimeException('Wrong database instance');
    }
    if ($select) $pdo->exec('USE `'.$db.'`');
    return $pdo;
}
