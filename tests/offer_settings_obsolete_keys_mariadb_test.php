<?php
declare(strict_types=1);
// Nutzerentscheidung GM3-4 (26.11.2026): migration 555 deletes only the listed obsolete keys and the replaced mail template
// values from offer_settings; every other key (e.g. system cron key, mail configuration, portal colours) stays; repeatable.
// Isolated synthetic database only.
require __DIR__.'/../app/bootstrap.php';
function obsoleteCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
obsoleteCheck(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid&&trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Only isolated synthetic runtime allowed');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only')->fetch();
obsoleteCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1,'Wrong database instance');
$db='weconnect_obsolete_keys_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try{
    $pdo->exec('USE `'.$db.'`');
    preg_match('/CREATE TABLE `offer_settings` \(.*?ENGINE=[^;]*;/s',(string)file_get_contents(__DIR__.'/support/grundmandant_gm3a_schema.sql'),$m);
    obsoleteCheck(isset($m[0]),'offer_settings schema');$pdo->exec($m[0]);
    $migration=(string)file_get_contents(__DIR__.'/../_database/migrations/555_offer_settings_remove_obsolete_keys.sql');
    preg_match_all("/'([a-z0-9_]+)'/",$migration,$listed);$listed=array_values(array_unique($listed[1]));
    obsoleteCheck(count($listed)===114,'114 keys listed: '.count($listed));
    $keep=['system_cron_key','offer_mail_from_email','customer_portal_color_accept','newsletter_mail_width','offer_mail_m365_refresh_token'];
    obsoleteCheck(array_intersect($keep,$listed)===[],'Kept keys are not listed');
    $ins=$pdo->prepare("INSERT INTO offer_settings(setting_key,setting_value,setting_type,label,is_active,created_at,updated_at) VALUES(?,?,'text','',1,NOW(),NOW())");
    foreach(array_merge($listed,$keep) as $key)$ins->execute([$key,'x']);
    $pdo->exec($migration);
    $left=$pdo->query('SELECT setting_key FROM offer_settings ORDER BY setting_key')->fetchAll(PDO::FETCH_COLUMN);
    sort($keep);
    obsoleteCheck($left===$keep,'Only listed keys deleted: '.json_encode($left));
    $pdo->exec($migration);
    obsoleteCheck($pdo->query('SELECT setting_key FROM offer_settings ORDER BY setting_key')->fetchAll(PDO::FETCH_COLUMN)===$keep,'Repeatable without changes');
    echo "Obsolete offer_settings keys MariaDB: 114 listed keys deleted, other keys kept, repeatable passed.\n";
}finally{
    try{$pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');}catch(Throwable){}
}
