<?php
declare(strict_types=1);

spl_autoload_register(static function(string $class):void {
    if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Database\MigrationRunner;

function check(bool $ok,string $message):void { if(!$ok)throw new RuntimeException($message); }
$uid=posix_geteuid();
$runtime=getenv('WECONNECT_TRANSITION_TEST_RUNTIME')?:'/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-contactgroups_1';
check(preg_match('~^/private/tmp/weconnect-mariadb-'.$uid.'-offer-transition-[a-z0-9_]+$~D',$runtime)===1,'Unsafe runtime');
check(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic marker missing');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();
check(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong database');
$names=['383_tenant_m365_sender_grants.sql','384_tenant_newsletter_policy.sql','385_tenant_sms.sql'];
$directory=sys_get_temp_dir().'/weconnect-numbered-migration-test-'.bin2hex(random_bytes(8));
mkdir($directory,0700);
foreach($names as $name)copy(dirname(__DIR__).'/_database/migrations/'.$name,$directory.'/'.$name);
$execute=static function(string $sql)use($pdo):void { foreach(MigrationRunner::splitStatements($sql) as $statement)$pdo->exec($statement); };
$snapshot=static function()use($pdo):array {
    $data=[];
    foreach($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table){
        if($table==='schema_migrations')continue;
        $data[$table]=$pdo->query('SELECT * FROM `'.$table.'`')->fetchAll();
    }
    ksort($data);return $data;
};
try {
    foreach(['fresh','existing'] as $scenario){
        $db='weconnect_numbered_migrations_'.bin2hex(random_bytes(6));
        $pdo->exec('CREATE DATABASE `'.$db.'`');
        try {
            $pdo->exec('USE `'.$db.'`');
            $pdo->exec('CREATE TABLE app_tenants(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
            $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY) ENGINE=InnoDB');
            $pdo->exec('INSERT INTO app_tenants VALUES(1),(2)');$pdo->exec('INSERT INTO users VALUES(1)');
            foreach(App\Tenancy\NewsletterTenantScope::TABLES as $table){
                $pdo->exec('CREATE TABLE '.$table.'(id INT UNSIGNED PRIMARY KEY,name VARCHAR(190)) ENGINE=InnoDB');
                $pdo->exec("INSERT INTO ".$table." VALUES(1,'Existing content')");
            }
            $pdo->exec('ALTER TABLE newsletter_campaign_templates ADD UNIQUE INDEX uq_newsletter_campaign_template_name(name)');
            $pdo->exec('ALTER TABLE newsletter_attachment_categories ADD UNIQUE INDEX uq_newsletter_attachment_category_name(name)');
            if($scenario==='existing'){
                foreach($names as $name)$execute(file_get_contents($directory.'/'.$name));
                $pdo->exec("INSERT INTO tenant_m365_sender_grants(tenant_id,mailbox_id,identity_hash,is_allowed,revision,updated_by) VALUES(2,10,REPEAT('a',64),1,7,1)");
                $pdo->exec("INSERT INTO tenant_newsletter_policies VALUES(2,'[\"presentation\"]',4)");
                $pdo->exec('INSERT INTO tenant_newsletter_binding(id,legacy_tenant_id,is_active,activated_by,activated_at) VALUES(1,1,1,1,NOW())');
                $pdo->exec("INSERT INTO tenant_newsletter_settings VALUES(2,'subject','Existing subject')");
                $pdo->exec("INSERT INTO tenant_sms_settings(tenant_id,enabled,test_mode,token_cipher,sender,revision,updated_by) VALUES(2,1,0,'synthetic-cipher','Existing',8,1)");
                $pdo->exec('INSERT INTO tenant_sms_permissions(tenant_id,user_id,can_send,view_others,revision,updated_by) VALUES(2,1,1,1,3,1)');
            }
            $before=$snapshot();
            $runner=new MigrationRunner($pdo,$directory);
            check(array_column($runner->migrate(true),'migration')===$names,'Wrong migration order');
            check(array_column($runner->migrate(),'migration')===$names,'Migration execution missing');
            check($runner->migrate()===[],'Runner repeated completed migrations');
            check(count($runner->applied())===3,'Migration ledger incomplete');
            if($scenario==='existing')check($snapshot()===$before,'Existing data, grants or activation changed');
            else {
                foreach(['tenant_m365_sender_grants','tenant_newsletter_policies','tenant_newsletter_binding','tenant_sms_settings','tenant_sms_permissions'] as $table)
                    check((int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn()===0,'Automatic grant or activation: '.$table);
                foreach(App\Tenancy\NewsletterTenantScope::TABLES as $table)
                    check($pdo->query('SELECT name,tenant_id FROM '.$table)->fetch()===['name'=>'Existing content','tenant_id'=>null],'Historical newsletter row changed');
            }
            $after=$snapshot();
            foreach($names as $name)$execute(file_get_contents($directory.'/'.$name));
            check($snapshot()===$after,'Direct SQL replay changed existing data');
            check(count($runner->status()['pending'])===0,'Unexpected pending migration');
        } finally { $pdo->exec('DROP DATABASE `'.$db.'`'); }
    }
    echo "OK: migrations 383–385, ordered runner execution, ledger, existing data/grants/activation preserved, repeatable SQL\n";
} finally {
    foreach($names as $name)unlink($directory.'/'.$name);
    rmdir($directory);
}
