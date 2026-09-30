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
$database='weconnect_primary_mail_'.bin2hex(random_bytes(5));
$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4');

try {
    $pdo->exec('USE `'.$database.'`');
    $pdo->exec('CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE roles(id INT UNSIGNED PRIMARY KEY,code VARCHAR(100),name VARCHAR(100)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE user_roles(user_id INT UNSIGNED,role_id INT UNSIGNED,PRIMARY KEY(user_id,role_id)) ENGINE=InnoDB');
    $pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'); INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(1,1)");
    foreach (['tenant-foundation.sql','tenant-domains.sql','tenant-operation-settings.sql','tenant-mail-m365-connections.sql'] as $file) {
        foreach (MigrationRunner::splitStatements((string)file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql) $pdo->exec($sql);
    }
    $pdo->exec('CREATE TABLE tenant_permission_scopes(tenant_id INT UNSIGNED,scope_code VARCHAR(100),is_enabled TINYINT NOT NULL,PRIMARY KEY(tenant_id,scope_code)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value MEDIUMTEXT NOT NULL,setting_type VARCHAR(20) NOT NULL DEFAULT "text",label VARCHAR(190) NOT NULL DEFAULT "",description TEXT NOT NULL,is_active TINYINT NOT NULL DEFAULT 1,created_at DATETIME NULL,updated_at DATETIME NULL) ENGINE=InnoDB');
    $pdo->exec("UPDATE app_tenants SET access_enabled=1 WHERE code='wenzel'; INSERT INTO tenant_operation_primary VALUES(1,1)");
    $defaults=TenantMailCatalog::defaults();
    $pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)')->execute([1,json_encode($defaults,JSON_THROW_ON_ERROR)]);
    $pdo->exec('INSERT INTO tenant_mail_m365_connections(tenant_id) VALUES(1)');
    $pdo->exec("INSERT INTO tenant_permission_scopes VALUES(1,'tenders.delivery',0),(1,'tenders.delivery.reconcile',0)");

    $_ENV['APP_KEY']='local-primary-mail-app-key-'.str_repeat('x',32);
    $_ENV['TENANT_MAIL_KEY']='base64:'.base64_encode(random_bytes(32));
    $plainSecret='synthetic-client-secret';
    $plainAccess='header.'.rtrim(strtr(base64_encode(json_encode(['scp'=>'Mail.Send Mail.Send.Shared'],JSON_THROW_ON_ERROR)),'+/','-_'),'=').'.signature';
    $plainRefresh='synthetic-refresh-token';
    $settings=[
        'offer_mail_transport'=>'microsoft_graph_system',
        'offer_mail_from_email'=>'weconnect@example.test',
        'offer_mail_from_name'=>'Wenzel Test',
        'offer_mail_reply_to_email'=>'reply@example.test',
        'offer_mail_archive_bcc'=>'archive@example.test',
        'offer_mail_m365_tenant_hint'=>'11111111-1111-4111-8111-111111111111',
        'offer_mail_m365_client_id'=>'22222222-2222-4222-8222-222222222222',
        'offer_mail_m365_connected_email'=>'weconnect@example.test',
        'offer_mail_m365_token_expires_at'=>(string)(time()+3600),
        'offer_mail_m365_access_token'=>$plainAccess,
        'offer_mail_m365_refresh_token'=>$plainRefresh,
    ];
    foreach ($settings as $key=>$value) OfferSettingStore::save($pdo,$key,$value);
    $globalSecretCipher=M365TokenCipher::encrypt($pdo,$plainSecret);
    OfferSettingStore::save($pdo,'offer_mail_m365_client_secret_encrypted',$globalSecretCipher);

    $import=new TenantPrimaryMailImport($pdo);
    $preview=$import->inspect();
    primaryMailAssert($preview['state']==='empty' && $preview['can_apply']===true, 'Prepared import is not safe to apply');
    primaryMailFails(fn()=>$import->apply(2), 'Sysadmin');

    $result=$import->apply(1);
    primaryMailAssert($result['state']==='imported' && $result['changed']===true, 'Primary mail profile was not imported');
    primaryMailAssert($result['mail_scopes']===['tenders.delivery'=>0,'tenders.delivery.reconcile'=>0], 'Import enabled tender delivery');
    $row=$pdo->query('SELECT m.values_json,c.client_secret_encrypted,c.access_token_encrypted,c.refresh_token_encrypted,c.connected_email,c.granted_scopes FROM tenant_mail_settings m JOIN tenant_mail_m365_connections c ON c.tenant_id=m.tenant_id WHERE m.tenant_id=1')->fetch();
    $values=json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR);
    primaryMailAssert($values['transport']==='microsoft_graph_system' && $values['from_email']==='weconnect@example.test', 'Sender settings differ from source');
    primaryMailAssert(TenantMailOAuthSecret::decrypt(1,'client_secret',$row['client_secret_encrypted'])===$plainSecret, 'Client secret was not rebound to tenant');
    primaryMailAssert(TenantMailOAuthSecret::decrypt(1,'access_token',$row['access_token_encrypted'])===$plainAccess, 'Access token was not rebound to tenant');
    primaryMailAssert(TenantMailOAuthSecret::decrypt(1,'refresh_token',$row['refresh_token_encrypted'])===$plainRefresh, 'Refresh token was not rebound to tenant');
    primaryMailAssert($row['connected_email']==='weconnect@example.test' && str_contains($row['granted_scopes'],'Mail.Send'), 'Connection metadata missing');
    primaryMailAssert(OfferSettingStore::get($pdo,'offer_mail_m365_client_secret_encrypted')===$globalSecretCipher, 'Global connection was changed');
    $audit=(string)$pdo->query('SELECT CONCAT(before_values,after_values,reason) FROM tenant_operation_audit')->fetchColumn();
    foreach ([$plainSecret,$plainAccess,$plainRefresh,$globalSecretCipher,$row['client_secret_encrypted']] as $secret) primaryMailAssert(!str_contains($audit,$secret), 'Secret leaked to audit');

    $repeat=$import->apply(1);
    primaryMailAssert($repeat['changed']===false && (int)$pdo->query('SELECT COUNT(*) FROM tenant_operation_audit')->fetchColumn()===1, 'Repeated import was not idempotent');
    $pdo->exec("UPDATE tenant_permission_scopes SET is_enabled=1 WHERE scope_code='tenders.delivery'");
    primaryMailAssert($import->inspect()['can_apply']===false, 'Enabled delivery did not close the import guard');

    echo "Primary tenant mail import: source validation, Sysadmin gate, tenant-bound re-encryption, audit secrecy, disabled delivery and idempotence passed.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec('DROP DATABASE `'.$database.'`');
}
