<?php
declare(strict_types=1);

// Only the existing socket-only synthetic MariaDB instance is allowed.
$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-mariadb-'.$uid.'-offerprice';
if (is_link($runtime) || !is_dir($runtime) || fileowner($runtime)!==$uid
    || trim((string)file_get_contents($runtime.'/instance-marker'))!=='weconnect-local-synthetic-only-v1') {
    throw new RuntimeException('Synthetic local instance required.');
}
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
if (realpath($server['datadir'])!==realpath($runtime.'/data') || (int)$server['socket_only']!==1 || $server['events']!=='OFF') {
    throw new RuntimeException('Wrong local server.');
}
$database='test_colli_'.bin2hex(random_bytes(6));
$pdo->exec('CREATE DATABASE `'.$database.'`');
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE app_tenants(id INT PRIMARY KEY,code VARCHAR(40));CREATE TABLE tenant_offer_resources(resource_kind VARCHAR(40),resource_id INT,owner_tenant_id INT);CREATE TABLE offer_templates(id INT PRIMARY KEY,pdf_layout_key VARCHAR(40),pdf_cover_layout_json LONGTEXT NULL,updated_at DATETIME);');
    $pdo->exec("INSERT INTO app_tenants VALUES (1,'wenzel'),(2,'other');INSERT INTO tenant_offer_resources VALUES ('template',11,1),('template',12,1),('template',13,1),('template',21,2);INSERT INTO offer_templates VALUES (11,'daily',NULL,NOW()),(12,'annual',NULL,NOW()),(13,'daily','{\"colli_layout\":\"legacy\"}',NOW()),(21,'daily',NULL,NOW())");
    $sql=file_get_contents(__DIR__.'/../_database/migrations/437_daily_offer_compact_colli_layout.sql');
    $pdo->exec($sql);
    $pdo->exec($sql);
    $rows=$pdo->query('SELECT id,pdf_cover_layout_json FROM offer_templates ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    if (json_decode($rows[11],true)!==['colli_layout'=>'compact'] || $rows[12]!==null
        || json_decode($rows[13],true)!==['colli_layout'=>'legacy'] || $rows[21]!==null) {
        throw new RuntimeException('Colli migration changed the wrong template or overwrote a choice.');
    }
    echo "daily Colli settings migration test passed\n";
} finally {
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
