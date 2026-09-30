<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file=dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require_once $file;
    }
});

use App\Database\MigrationRunner;
use App\Services\{M365TokenCipher,OfferSettingStore};
use App\Tenancy\{TenantMailCatalog,TenantMailOAuthSecret,TenantPrimaryMailImport};

function primaryMailAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function primaryMailFails(callable $operation, string $contains): void
{
    try { $operation(); } catch (Throwable $exception) {
        primaryMailAssert(str_contains($exception->getMessage(), $contains), 'Unexpected error: '.$exception->getMessage());
        return;
    }
    throw new RuntimeException('Expected failure containing: '.$contains);
}

$uid=posix_geteuid();
$runtime='/private/tmp/weconnect-mariadb-'.$uid;
primaryMailAssert(!is_link($runtime) && is_dir($runtime) && fileowner($runtime)===$uid, 'Local runtime mismatch');
primaryMailAssert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1', 'Local marker missing');
$user=posix_getpwuid($uid)['name'];
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
$database='weconnect_tender_mail_activation_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');
$private=sys_get_temp_dir().'/tender-mail-activation-'.bin2hex(random_bytes(5));mkdir($private,0700);
$env=$_ENV;
try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)); INSERT INTO users VALUES(1,'active'),(2,'active')");
    $pdo->exec("CREATE TABLE roles(id INT PRIMARY KEY,code VARCHAR(100),name VARCHAR(100)); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");
    $pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT,PRIMARY KEY(user_id,role_id)); INSERT INTO user_roles VALUES(1,1)');
    foreach (['tenant-foundation.sql','tenant-domains.sql','tenant-operation-settings.sql','tenant-mail-m365-connections.sql'] as $file) foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/365_mail_logs.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec('CREATE TABLE tenant_permission_scopes(tenant_id INT,scope_code VARCHAR(100),is_enabled TINYINT,PRIMARY KEY(tenant_id,scope_code))');
    $pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT PRIMARY KEY,is_ready TINYINT); INSERT INTO tenant_workspace_releases VALUES(1,1)');
    $pdo->exec('CREATE TABLE tenant_registry_audit(id INT AUTO_INCREMENT PRIMARY KEY,tenant_id INT,actor_id INT,before_values LONGTEXT,after_values LONGTEXT)');
    $pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=1; INSERT INTO tenant_operation_primary VALUES(1,1)');
    foreach(array_keys(App\Tenancy\TenantTenderPermissionCatalog::LABELS) as $scope) $pdo->prepare('INSERT INTO tenant_permission_scopes VALUES(1,?,?)')->execute([$scope,in_array($scope,App\Tenancy\TenantTenderMailActivation::SCOPES,true)?0:1]);
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(2,'tenders.delivery',0)");
    $_ENV['TENANT_MAIL_KEY']='base64:'.base64_encode(random_bytes(32));
    $mail=TenantMailCatalog::defaults();$mail['transport']='microsoft_graph_system';$mail['from_email']='internal@example.test';$mail['archive_bcc']='archive@example.test';
    $mail['m365_tenant_id']='11111111-1111-4111-8111-111111111111';$mail['m365_client_id']='22222222-2222-4222-8222-222222222222';
    $pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json,revision) VALUES(1,?,1)')->execute([json_encode($mail,JSON_THROW_ON_ERROR)]);
    $pdo->prepare('INSERT INTO tenant_mail_m365_connections(tenant_id,client_secret_encrypted,access_token_encrypted,refresh_token_encrypted,connected_email,granted_scopes) VALUES(1,?,?,?,?,?)')->execute([
        TenantMailOAuthSecret::encrypt(1,'client_secret','synthetic-secret'),TenantMailOAuthSecret::encrypt(1,'access_token','synthetic-access'),TenantMailOAuthSecret::encrypt(1,'refresh_token','synthetic-refresh'),$mail['from_email'],'User.Read Mail.Send',
    ]);
    $logs=new App\Services\MailLogService($private.'/logs',static fn(array $row)=>App\Services\MailLogService::store($pdo,$row));
    foreach(['internal@example.test','external@elsewhere.test'] as $recipient) $logs->send(new App\Services\MailMessage($recipient,'Synthetic [WZ-MAIL-20260930-01]','Synthetic',$mail['from_email'],'Test','',bcc:$mail['archive_bcc'],tenantId:1),'microsoft_graph',static fn()=>true);
    [$internalLog,$externalLog]=array_map('intval',$pdo->query('SELECT id FROM mail_logs ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    $activation=new App\Tenancy\TenantTenderMailActivation($pdo,$logs);
    $inspect=fn()=>$activation->inspect($internalLog,$externalLog,1);
    $apply=function(int $actor=1,bool $receipt=true)use($activation,$private,$internalLog,$externalLog):array{
        $directory=$private.'/evidence-'.bin2hex(random_bytes(4));mkdir($directory,0700);
        return $activation->apply($actor,$internalLog,$externalLog,1,$receipt,$directory);
    };
    primaryMailAssert($inspect()['state']==='ready','Ready preview failed');
    primaryMailFails(fn()=>$apply(2),'Sysadmin');primaryMailFails(fn()=>$apply(1,false),'Eingang');
    primaryMailFails(fn()=>$activation->inspect($internalLog,$externalLog,2),'Revision');primaryMailFails(fn()=>$activation->inspect($internalLog,$internalLog,1),'getrennte');
    $pdo->exec('UPDATE app_tenants SET access_enabled=0 WHERE id=1');primaryMailFails($inspect,'Grundfreigabe');$pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=1');
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=1 AND scope_code='tenders.delivery'");primaryMailFails($inspect,'Teilfreigabe');$pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=0 WHERE tenant_id=1 AND scope_code='tenders.delivery'");
    $pdo->exec('UPDATE mail_logs SET tenant_id=2 WHERE id='.$externalLog);primaryMailFails($inspect,'Mailtestindex');$pdo->exec('UPDATE mail_logs SET tenant_id=1 WHERE id='.$externalLog);
    $pdo->exec("UPDATE mail_logs SET status='uncertain' WHERE id=$externalLog");primaryMailFails($inspect,'Mailtestindex');$pdo->exec("UPDATE mail_logs SET status='accepted' WHERE id=$externalLog");
    $pdo->exec("UPDATE tenant_mail_m365_connections SET granted_scopes='User.Read' WHERE tenant_id=1");primaryMailFails($inspect,'Graph-Verbindung');$pdo->exec("UPDATE tenant_mail_m365_connections SET granted_scopes='Mail.Send' WHERE tenant_id=1");
    $key=$pdo->query('SELECT log_key FROM mail_logs WHERE id='.$externalLog)->fetchColumn();$path=$private.'/logs/'.substr($key,0,6).'/'.$key.'.json';$original=file_get_contents($path);$corrupt=json_decode($original,true);$corrupt['tenant_id']=2;file_put_contents($path,json_encode($corrupt));primaryMailFails($inspect,'Mailarchiv');file_put_contents($path,$original);
    $pdo->exec("CREATE TRIGGER reject_activation BEFORE INSERT ON tenant_registry_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    primaryMailFails($apply,'Synthetic audit failure');primaryMailAssert($inspect()['state']==='ready','Audit failure did not roll back scopes');$pdo->exec('DROP TRIGGER reject_activation');
    $result=$apply();primaryMailAssert($result['changed']&&$inspect()['state']==='active','Activation failed');
    primaryMailAssert(!$apply()['changed']&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_registry_audit')->fetchColumn()===1,'Replay changed scopes or duplicated audit');
    primaryMailAssert((int)$pdo->query("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=2 AND scope_code='tenders.delivery'")->fetchColumn()===0,'Foreign tenant activated');
    primaryMailAssert((int)$pdo->query('SELECT COUNT(*) FROM mail_logs')->fetchColumn()===2,'Activation sent mail');
    $audit=$pdo->query('SELECT after_values FROM tenant_registry_audit')->fetchColumn();foreach(['synthetic-secret','synthetic-access','synthetic-refresh'] as $secret)primaryMailAssert(!str_contains($audit,$secret),'Secret leaked in audit');
    echo "Tender mail activation: profile and receipt evidence, tenant/sysadmin gates, archive mismatch, partial scope denial, audit rollback and idempotence passed.\n";
} finally {
    $_ENV=$env;if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$database.'`');
    $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($private,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($iterator as $file) {if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($private);
}
