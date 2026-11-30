<?php
declare(strict_types=1);
spl_autoload_register(static function(string $c):void { if(str_starts_with($c,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($c,4)).'.php'; });
use App\Database\MigrationRunner;
use App\Tenancy\{TenantMailRelease,TenantMailReleaseAdministration,TenantMailCatalog,TenantOperationSettings,TenantMailDelivery,TenantM365Connection,TenantMailOAuthSecret};
use App\Services\{GraphClient,GraphHttpTransport,MailMessage};
function verify(bool $ok,string $why):void{if(!$ok)throw new RuntimeException($why);}
function refuses(callable $fn,string $text):void{try{$fn();}catch(Throwable $e){verify(str_contains($e->getMessage(),$text),'Unexpected: '.$e->getMessage());return;}throw new RuntimeException('Expected refusal: '.$text);}
final class ReleaseHttp implements GraphHttpTransport {
    public array $requests=[];public mixed $afterToken=null;
    public function request(string $method,string $url,array $headers,?string $body,int $timeout,int $connectTimeout=8):array{
        $this->requests[]=compact('url','body');
        if(str_contains($url,'/token')){if($this->afterToken)($this->afterToken)();$data=['access_token'=>'globalmind-access','refresh_token'=>'globalmind-refresh','expires_in'=>3600,'scope'=>'User.Read Mail.Send'];}
        else $data=['mail'=>'globalmind@example.test'];
        return ['status'=>200,'body'=>json_encode($data),'content_type'=>'application/json'];
    }
    public function multiGet(array $urls,array $headers):array{return [];}
}
$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mail-settings-mariadb-'.$uid;
verify(!is_link($runtime)&&fileowner($runtime)===$uid&&trim(file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Synthetic marker');
$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',posix_getpwuid($uid)['name'],'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$pdo->query('SELECT @@datadir path,@@skip_networking isolated,@@event_scheduler events')->fetch();verify(realpath($server['path'])===realpath($runtime.'/data')&&(int)$server['isolated']===1&&$server['events']==='OFF','Wrong server');
$db='weconnect_mail_release_'.bin2hex(random_bytes(6));$pdo->exec('CREATE DATABASE `'.$db.'`');
try {
$pdo->exec('USE `'.$db.'`');$pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB");
$pdo->exec("INSERT INTO users VALUES(1,'active'),(2,'active'),(3,'locked'),(4,'active')");require __DIR__.'/support/tenant_administration_global_roles.php';
$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin'),(2,'superadmin','Superadmin')");$pdo->exec('INSERT INTO user_roles VALUES(1,1),(3,1),(4,2)');
foreach(['tenant-foundation.sql','tenant-domains.sql','tenant-operation-settings.sql','tenant-mail-m365-connections.sql','tenant-permissions.sql'] as $f)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$f)) as $sql)$pdo->exec($sql);
$pdo->exec('CREATE TABLE tenant_workspace_releases(tenant_id INT UNSIGNED PRIMARY KEY,is_ready INT)');$pdo->exec('INSERT INTO tenant_workspace_releases VALUES(1,1)');$pdo->exec("INSERT INTO tenant_permission_scopes VALUES(2,'offers.delivery',1),(2,'tenders.delivery',1)");
$pdo->exec('UPDATE app_tenants SET access_enabled=1 WHERE id=1');$pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');
foreach(['tenant_mail_configuration_binding','mail_template_binding'] as $table){$pdo->exec('CREATE TABLE '.$table.'(id INT PRIMARY KEY,is_active INT)');$pdo->exec('INSERT INTO '.$table.' VALUES(1,1)');}
$_ENV['TENANT_MAIL_KEY']='base64:'.base64_encode(random_bytes(32));$_ENV['APP_ENV']='local';
$defaults=TenantMailCatalog::defaults();foreach([1,2,3] as $tenant)$pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)')->execute([$tenant,json_encode($defaults)]);
$settings=new TenantOperationSettings($pdo);$profile=$defaults;$profile['transport']='microsoft_graph_system';$profile['from_email']='globalmind@example.test';$profile['m365_tenant_id']='11111111-1111-4111-8111-111111111111';$profile['m365_client_id']='22222222-2222-4222-8222-222222222222';
$settings->save(1,2,'mail','0',$settings->proposeMail(1,2,$profile,'',false,'gm-secret'));
$gate=new TenantMailRelease($pdo);$gate->requireEnabled(1);refuses(fn()=>$gate->requireEnabled(2),'nicht freigeschaltet');
$connection=new TenantM365Connection($pdo);refuses(fn()=>$connection->authorizationUrl(2,'state'),'nicht freigeschaltet');
foreach([1,2] as $pass)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/_database/migrations/382_tenant_mail_releases.sql')) as $sql)$pdo->exec($sql);
$release=new TenantMailReleaseAdministration($pdo);
// GM-5 (28.11.2026): no hard-coded tenant domain; separation is guaranteed by distinct ids and the unique entry domain index.
verify(!str_contains((string)file_get_contents(dirname(__DIR__).'/app/Tenancy/TenantMailReleaseAdministration.php'),'global-mind.at'),'Hard-coded tenant domain must be gone');
$review=$release->inspect(2);verify(!$review['microsoft_connected']&&$review['mail_revision']===1,'Review before OAuth');
$domain='weconnect.wenzel-logistics.com';
$beforeTenants=$pdo->query('SELECT * FROM app_tenants ORDER BY id')->fetchAll();$beforeRoles=$pdo->query('SELECT * FROM user_roles ORDER BY user_id')->fetchAll();
foreach([2,3,4] as $actor)refuses(fn()=>$release->change($actor,2,1,true,$domain),'Sysadmin');
refuses(fn()=>$release->change(1,2,0,true,$domain),'geändert');refuses(fn()=>$release->change(1,2,1,true,'attacker.example'),'Verwaltungsdomain');
$pdo->exec('DELETE FROM user_roles WHERE user_id=1');refuses(fn()=>$release->change(1,2,1,true,$domain),'Sysadmin');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$enabled=$release->change(1,2,1,true,$domain);verify($enabled['changed']&&$enabled['mail_revision']===2,'Explicit release');
verify(!$release->change(1,2,2,true,$domain)['changed'],'Idempotent');$gate->requireEnabled(2);$gate->requireEnabled(1);refuses(fn()=>$gate->requireEnabled(3),'nicht freigeschaltet');
foreach(['offers.delivery','tenders.delivery'] as $scope)verify(!(new App\Tenancy\TenantPermissionResolver($pdo))->resolve(1,2,$scope)->scopeAccessible,'Operational scope opened');
verify(array_column((new App\Tenancy\TenantWorkspace($pdo,''))->available(1),'id')===[1],'Workspace opened');
verify($pdo->query('SELECT * FROM app_tenants ORDER BY id')->fetchAll()===$beforeTenants,'Tenant access/domain changed');verify($pdo->query('SELECT * FROM user_roles ORDER BY user_id')->fetchAll()===$beforeRoles,'Role changed');verify((int)$pdo->query('SELECT COUNT(*) FROM user_tenant_memberships')->fetchColumn()===0,'Membership added');
$_ENV['APP_ENV']='production';$_SERVER['HTTP_HOST']=$domain;
verify($connection->redirectUri(2)==='https://'.$domain.TenantM365Connection::CALLBACK,'Admin callback');
$url=$connection->authorizationUrl(2,'state');parse_str(parse_url($url,PHP_URL_QUERY),$params);verify($params['redirect_uri']===$connection->redirectUri(2)&&$params['client_id']===$profile['m365_client_id'],'Own profile callback');
$_SERVER['HTTP_HOST']='attacker.example';refuses(fn()=>$connection->authorizationUrl(2,'state'),'bitte auf');$_SERVER['HTTP_HOST']=$domain;
$http=new ReleaseHttp();GraphClient::usingTransport($http,fn()=>refuses(fn()=>$connection->complete(2,'old',1,'1'),'geändert'));verify(!$http->requests,'Stale OAuth exchanged');
$revoked=new ReleaseHttp();$revoked->afterToken=fn()=>$pdo->exec('DELETE FROM user_roles WHERE user_id=1');
GraphClient::usingTransport($revoked,fn()=>refuses(fn()=>$connection->complete(2,'revoked-actor',1,'2'),'Berechtigung'));
verify(!$connection->status(2)['connected'],'Revoked actor stored tokens');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
GraphClient::usingTransport($http,fn()=>$connection->complete(2,'code',1,'2'));parse_str($http->requests[0]['body'],$tokenRequest);verify($tokenRequest['client_secret']==='gm-secret'&&$tokenRequest['redirect_uri']===$params['redirect_uri'],'Wrong credentials/callback');
$message=new MailMessage('recipient@example.test','Synthetic','Body','','','');$prepared=TenantMailDelivery::prepare($pdo,2,$message);verify($prepared['message']->tenantId===2&&$prepared['message']->fromEmail==='globalmind@example.test'&&$prepared['graph_sender']['access_token']==='globalmind-access','Own mail sender');
verify($release->inspect(2)['microsoft_connected'],'Connected status');
$pdo->exec("UPDATE tenant_mail_m365_connections SET connected_email='delegate@example.test',granted_scopes='Mail.Send Mail.Send.Shared' WHERE tenant_id=2");
$sharedReview=$release->inspect(2);verify($sharedReview['microsoft_connected']&&$sharedReview['sender_relation']==='shared_permission_check_on_send'&&!$sharedReview['external_connection_verified'],'Shared connection readiness overclaims external permission');
verify($connection->sender(2)['mailbox_type']==='shared','Mail-only release shared sender missing');
$pdo->exec("UPDATE tenant_mail_m365_connections SET granted_scopes='Mail.Send' WHERE tenant_id=2");verify(!$release->inspect(2)['microsoft_connected'],'Missing shared scope accepted');
$pdo->exec("UPDATE tenant_mail_m365_connections SET connected_email='globalmind@example.test' WHERE tenant_id=2");
$_ENV['APP_ENV']='local';refuses(fn()=>TenantMailDelivery::send($pdo,2,$message),'lokalen Testinstallation');$_ENV['APP_ENV']='production';
$profileRaw=$pdo->query('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=2')->fetchColumn();$tokens=$pdo->query('SELECT * FROM tenant_mail_m365_connections WHERE tenant_id=2')->fetch();
$release->change(1,2,3,false,'');refuses(fn()=>TenantMailDelivery::prepare($pdo,2,$message),'nicht freigeschaltet');refuses(fn()=>$connection->accessToken(2),'nicht freigeschaltet');
verify($pdo->query('SELECT * FROM tenant_mail_m365_connections WHERE tenant_id=2')->fetch()===$tokens,'Revocation changed credentials');verify($pdo->query('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=2')->fetchColumn()===$profileRaw,'Revocation changed settings');
$release->change(1,2,4,true,$domain);
$http=new ReleaseHttp();$http->afterToken=fn()=>$release->change(1,2,5,false,'');GraphClient::usingTransport($http,fn()=>refuses(fn()=>$connection->complete(2,'raced-code',1,'5'),'nicht freigeschaltet'));
verify($pdo->query('SELECT * FROM tenant_mail_m365_connections WHERE tenant_id=2')->fetch()===$tokens,'Disabled callback stored tokens');
$release->change(1,2,6,true,$domain);$pdo->exec('UPDATE tenant_mail_m365_connections SET token_expires_at=0 WHERE tenant_id=2');
$http=new ReleaseHttp();$http->afterToken=fn()=>$release->change(1,2,7,false,'');GraphClient::usingTransport($http,fn()=>refuses(fn()=>$connection->accessToken(2),'nicht freigeschaltet'));
$release->change(1,2,8,true,$domain);
$pdo->beginTransaction();$nested=new ReleaseHttp();GraphClient::usingTransport($nested,fn()=>$connection->accessToken(2));verify($pdo->inTransaction(),'Refresh committed caller transaction');$pdo->rollBack();
$pdo->exec("UPDATE app_tenants SET entry_domain='changed.example.test' WHERE id=1");refuses(fn()=>$gate->requireEnabled(2),'Verwaltungsdomain');$release->change(1,2,9,false,'');
$gate->requireEnabled(1);$audit=(string)$pdo->query('SELECT GROUP_CONCAT(CONCAT(before_values,after_values)) FROM tenant_operation_audit')->fetchColumn();foreach(['gm-secret','globalmind-access','globalmind-refresh'] as $secret)verify(!str_contains($audit,$secret),'Secret leaked');
echo "Tenant mail-only release: opt-in, rollback, repeat, live sysadmin, isolation, unchanged access/roles, callback host, own Graph tokens, stale state, revocation during OAuth/refresh, local send block passed.\n";
} finally { if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`'); }
