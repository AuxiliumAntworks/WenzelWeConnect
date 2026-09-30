<?php
declare(strict_types=1);
// Only the isolated, socket-only synthetic instance may be used.
function catalogCheck(bool $ok,string $message): void { if(!$ok)throw new RuntimeException($message); }
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
catalogCheck(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime ownership mismatch');
catalogCheck(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic instance marker missing');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
catalogCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_ldm_test_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE freight_pallet_types(id INT AUTO_INCREMENT PRIMARY KEY,code VARCHAR(80) UNIQUE,name VARCHAR(180),short_label VARCHAR(40),length_cm DECIMAL(8,2),width_cm DECIMAL(8,2),description TEXT,category_codes_json LONGTEXT,is_active INT,sort_order INT,created_at DATETIME,updated_at DATETIME)');
    $migration=file_get_contents(__DIR__.'/../_database/migrations/356_loading_meter_equipment.sql');
    $pdo->exec($migration);$pdo->exec($migration);
    $rows=$pdo->query('SELECT * FROM freight_pallet_types')->fetchAll();
    catalogCheck(count($rows)===1 && $rows[0]['name']==='Lademeter' && $rows[0]['length_cm']===null && $rows[0]['width_cm']===null,'Wrong/idempotent catalog entry');
    foreach ([['LM_CUSTOM','Lademeter',1],['LM_CUSTOM','Lademeter (ldm)',1],['LDM','Lademeter',0],['LM_CUSTOM','Lademeter',0]] as [$code,$name,$active]) {
        $pdo->exec('DELETE FROM freight_pallet_types');
        $pdo->prepare('INSERT INTO freight_pallet_types(code,name,is_active) VALUES(?,?,?)')->execute([$code,$name,$active]);
        $pdo->exec($migration);
        $rows=$pdo->query('SELECT code,name,is_active FROM freight_pallet_types')->fetchAll();
        catalogCheck(count($rows)===1 && $rows[0]['code']===$code && (int)$rows[0]['is_active']===$active,'Existing/disabled catalog entry changed');
    }
    echo "Loading meter migration: creation, no dimensions, idempotence, custom and disabled codes passed.\n";
} finally {$pdo->exec('DROP DATABASE `'.$db.'`');}
