<?php
declare(strict_types=1);
// Nutzerentscheidung 26.11.2026: migration 553 removes own mail texts of further tenants that contain "Wenzel" (they inherit
// the neutral base set afterwards); other own texts, the base set (tenant 0) and the legacy owner stay unchanged; repeatable.
// Isolated synthetic database only.
require __DIR__.'/../app/bootstrap.php';
function mailResetCheck(bool $ok,string $why): void {if(!$ok)throw new RuntimeException($why);}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;$web='/private/tmp/weconnect-web-'.$uid;
foreach([$runtime=>'weconnect-local-synthetic-only-v1',$web=>'weconnect-local-web-synthetic-only-v1'] as $path=>$marker){
    mailResetCheck(!is_link($path)&&is_dir($path)&&fileowner($path)===$uid&&trim((string)file_get_contents($path.'/instance-marker'))===$marker,'Only isolated synthetic runtime allowed');
}
$manifest=json_decode((string)file_get_contents($web.'/ready.json'),true);$source=$manifest['database']??'';
mailResetCheck(($manifest['synthetic_only']??false)===true&&preg_match('/^weconnect_web_[a-f0-9]{12}$/D',$source)===1,'Synthetic source required');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir datadir,@@skip_networking socket_only,@@event_scheduler events')->fetch();
mailResetCheck(realpath($server['datadir'])===realpath($runtime.'/data')&&(int)$server['socket_only']===1&&$server['events']==='OFF','Wrong database instance');
$db='weconnect_mail_reset_test_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
try{
    $pdo->exec('USE `'.$db.'`');
    $pdo->exec('CREATE TABLE app_tenants LIKE `'.$source.'`.app_tenants');$pdo->exec('INSERT INTO app_tenants SELECT * FROM `'.$source.'`.app_tenants');
    $schema=(string)file_get_contents(__DIR__.'/support/grundmandant_gm2_schema.sql');
    foreach(['tenant_operation_primary','tenant_mail_templates'] as $table){
        preg_match('/CREATE TABLE `'.$table.'` \(.*?ENGINE=[^;]*;/s',$schema,$m);mailResetCheck(isset($m[0]),'Schema for '.$table);
        $pdo->exec(preg_replace('/CONSTRAINT `[^`]+` FOREIGN KEY \(`(updated_by|actor_id)`\) REFERENCES `users` \(`id`\),?\n/','',$m[0]));
    }
    $pdo->exec('INSERT INTO tenant_operation_primary(id,tenant_id) VALUES(1,1)');
    $wenzelText=['user_invitation_mail_subject'=>'Ihr Zugang zum Wenzel Angebots- und Kalkulationstool','system_mail_template_eyebrow'=>'WENZEL WeConnect','offer_customer_reminder_body'=>'Freundliche Grüße<br>Wenzel Logistics','public_request_order_internal_to'=>'office@wenzel-logistics.com'];
    $own=['offer_sales_reminder_body'=>'Eigener Text ohne Bestandsmandant','lead_responsible_update_body'=>'Eigene Lead-Nachricht'];
    $ins=$pdo->prepare('INSERT INTO tenant_mail_templates(tenant_id,values_json,revision) VALUES(?,?,1)');
    $ins->execute([0,json_encode(['user_invitation_mail_subject'=>'Ihr Zugang zu WeConnect','system_mail_template_eyebrow'=>'WeConnect'],JSON_UNESCAPED_UNICODE)]);
    $ins->execute([1,json_encode($wenzelText+$own,JSON_UNESCAPED_UNICODE)]);
    $ins->execute([2,json_encode($wenzelText+$own,JSON_UNESCAPED_UNICODE)]);
    $ins->execute([3,json_encode(['user_invitation_mail_subject'=>'Ihr Zugang bei WeCombi']+$own,JSON_UNESCAPED_UNICODE)]);
    $read=static fn(int $t): array => ['values'=>json_decode((string)$pdo->query('SELECT values_json FROM tenant_mail_templates WHERE tenant_id='.$t)->fetchColumn(),true),'revision'=>(int)$pdo->query('SELECT revision FROM tenant_mail_templates WHERE tenant_id='.$t)->fetchColumn()];
    $before=[0=>$read(0),1=>$read(1),3=>$read(3)];
    $migration=(string)file_get_contents(__DIR__.'/../_database/migrations/553_tenant_mail_templates_reset_wenzel_texts.sql');
    $pdo->exec($migration);
    $gm=$read(2);
    foreach(['user_invitation_mail_subject','system_mail_template_eyebrow','offer_customer_reminder_body'] as $key) mailResetCheck(!array_key_exists($key,$gm['values']),'Wenzel text removed (inherits base): '.$key);
    mailResetCheck($gm['values']['offer_sales_reminder_body']==='Eigener Text ohne Bestandsmandant'&&$gm['values']['lead_responsible_update_body']==='Eigene Lead-Nachricht','Other own texts kept');
    mailResetCheck(($gm['values']['public_request_order_internal_to']??'')==='office@wenzel-logistics.com','Fields outside the migration list (recipients) untouched');
    mailResetCheck($read(0)===$before[0]&&$read(1)===$before[1]&&$read(3)===$before[3],'Base set, legacy owner and tenant without Wenzel texts unchanged');
    $after=json_encode([$read(0),$read(1),$read(2),$read(3)]);$pdo->exec($migration);
    mailResetCheck(json_encode([$read(0),$read(1),$read(2),$read(3)])===$after,'Migration 553 repeatable without changes');
    echo "Tenant mail template reset MariaDB: Wenzel texts of further tenants removed (inherit base), other own texts, recipients, base set and legacy owner unchanged, repeatable passed.\n";
}finally{
    try{$pdo->exec('DROP DATABASE IF EXISTS `'.$db.'`');}catch(Throwable){}
}
