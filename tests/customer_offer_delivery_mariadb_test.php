<?php
declare(strict_types=1);
require dirname(__DIR__).'/vendor/autoload.php';
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if(is_link($runtime)||fileowner($runtime)!==$uid||trim(file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1')throw new RuntimeException('Isolated DB required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server=$pdo->query('SELECT @@datadir d,@@skip_networking n,@@event_scheduler e')->fetch(PDO::FETCH_ASSOC);
if(realpath($server['d'])!==realpath($runtime.'/data')||(int)$server['n']!==1||$server['e']!=='OFF')throw new RuntimeException('Network-free synthetic DB required');
$db='wc_delivery_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
    $pdo->exec('USE `'.$db.'`');$pdo->exec('CREATE TABLE customers(id INT PRIMARY KEY,name VARCHAR(200)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO customers VALUES(1,'Synthetic old customer')");
    $migration=file_get_contents(dirname(__DIR__).'/_database/migrations/402_customer_offer_delivery_preference.sql');
    $pdo->exec('SET SESSION lock_wait_timeout=2');
    $start=microtime(true);
    foreach([1,2] as $_)foreach(App\Database\MigrationRunner::splitStatements($migration) as $sql)$pdo->exec($sql);
    if($pdo->query('SELECT preferred_offer_delivery FROM customers WHERE id=1')->fetchColumn()!==null)throw new RuntimeException('Existing customer changed');
    foreach(['link','pdf'] as $value){$pdo->prepare('UPDATE customers SET preferred_offer_delivery=? WHERE id=1')->execute([$value]);if($pdo->query('SELECT preferred_offer_delivery FROM customers WHERE id=1')->fetchColumn()!==$value)throw new RuntimeException('Persistence failed');}
    $pdo->exec('UPDATE customers SET preferred_offer_delivery=NULL WHERE id=1');
    echo 'PASS: MariaDB additive INSTANT migration, repeat execution, existing NULL, both values and clearing; '.round((microtime(true)-$start)*1000,2)." ms on synthetic data.\n";
} finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
