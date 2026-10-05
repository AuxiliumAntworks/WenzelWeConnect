<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\')){$file=dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';if(is_file($file))require_once $file;}});

use App\Database\MigrationRunner;
use App\Services\{GraphClient,GraphHttpTransport,MailMessage};
use App\Tenancy\{TenantM365Connection,TenantMailDelivery,TenantMailOAuthSecret,TenantOperationSettings};

function m365Assert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function m365Fails(callable $fn,string $contains=''):void{try{$fn();}catch(Throwable $e){m365Assert($contains===''||str_contains($e->getMessage(),$contains),'Unexpected error: '.$e->getMessage());return;}throw new RuntimeException('Expected failure');}
final class TenantM365FakeHttp implements GraphHttpTransport{
    public array $responses=[],$requests=[];public mixed $afterRequest=null;
    public function request(string $method,string $url,array $headers,?string $body,int $timeout,int $connectTimeout=8):array{$this->requests[]=compact('method','url','headers','body');if($this->afterRequest)($this->afterRequest)();$r=array_shift($this->responses)??['status'=>200,'body'=>'{}'];return ['status'=>$r['status']??200,'body'=>$r['body']??'{}','content_type'=>'application/json'];}
    public function multiGet(array $urls,array $headers):array{return [];}
}

$uid=posix_geteuid();$runtime='/private/tmp/weconnect-mariadb-'.$uid;
m365Assert(!is_link($runtime)&&is_dir($runtime)&&fileowner($runtime)===$uid,'Local runtime mismatch');m365Assert(trim((string)file_get_contents($runtime.'/instance-marker'))==='weconnect-local-synthetic-only-v1','Local marker missing');
$user=posix_getpwuid($uid)['name'];$pdo=new PDO('mysql:unix_socket='.$runtime.'/mysql.sock;charset=utf8mb4',$user,'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db='weconnect_tenant_m365_'.bin2hex(random_bytes(5));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');
try{
    $pdo->exec('USE `'.$db.'`');$pdo->exec("CREATE TABLE users(id INT UNSIGNED PRIMARY KEY,status VARCHAR(20)) ENGINE=InnoDB");$pdo->exec("INSERT INTO users VALUES(1,'active')");
    require __DIR__.'/support/tenant_administration_global_roles.php';
    foreach(['tenant-foundation.sql','tenant-domains.sql','tenant-operation-settings.sql','tenant-mail-m365-connections.sql'] as $file)foreach(MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__).'/tools/local-test/'.$file)) as $sql)$pdo->exec($sql);
    $pdo->exec('UPDATE app_tenants SET access_enabled=1');$defaults=App\Tenancy\TenantMailCatalog::defaults();
    foreach([1,2] as $tenant){$pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)')->execute([$tenant,json_encode($defaults,JSON_THROW_ON_ERROR)]);$pdo->prepare("INSERT INTO tenant_operation_permissions VALUES(1,?,'mail',1)")->execute([$tenant]);}
    $pdo->exec('INSERT INTO tenant_operation_primary VALUES(1,1)');$_ENV['TENANT_MAIL_KEY']='base64:'.base64_encode(random_bytes(32));$_ENV['APP_ENV']='local';
    $settings=new TenantOperationSettings($pdo);$mail=$defaults;$mail['transport']='microsoft_graph_system';$mail['from_email']='tenant@example.test';$mail['from_name']='Tenant Mail';$mail['m365_tenant_id']='11111111-1111-4111-8111-111111111111';$mail['m365_client_id']='22222222-2222-4222-8222-222222222222';
    $draft=$settings->proposeMail(1,1,$mail,'',false,'client-secret-one');$settings->save(1,1,'mail','0',$draft);
    $connection=new TenantM365Connection($pdo);$status=$connection->status(1);m365Assert($status['has_client_secret']&&!$status['connected'],'Client secret status incorrect');m365Assert($status['redirect_uri']==='http://127.0.0.1:8088'.TenantM365Connection::CALLBACK,'Local callback not stable');
    $cipher=(string)$pdo->query('SELECT client_secret_encrypted FROM tenant_mail_m365_connections WHERE tenant_id=1')->fetchColumn();m365Assert($cipher!==''&&!str_contains($cipher,'client-secret-one'),'Client secret stored in plaintext');m365Assert(TenantMailOAuthSecret::decrypt(1,'client_secret',$cipher)==='client-secret-one','Client secret decrypt failed');m365Fails(fn()=>TenantMailOAuthSecret::decrypt(2,'client_secret',$cipher),'entschlüsselt');m365Fails(fn()=>TenantMailOAuthSecret::decrypt(1,'access_token',$cipher),'entschlüsselt');
    $state='state-one';$url=$connection->authorizationUrl(1,$state);m365Assert(str_contains($url,'login.microsoftonline.com/11111111-1111-4111-8111-111111111111')&&str_contains($url,urlencode($state)),'Authorization URL incorrect');
    $staleHttp=new TenantM365FakeHttp();GraphClient::usingTransport($staleHttp,fn()=>m365Fails(fn()=>$connection->complete(1,'stale-code',1,'0'),'geändert'));m365Assert($staleHttp->requests===[],'Stale OAuth state reached Microsoft');
    $http=new TenantM365FakeHttp();$http->responses=[['body'=>json_encode(['access_token'=>'access-one','refresh_token'=>'refresh-one','expires_in'=>3600,'scope'=>'openid User.Read Mail.Send'])],['body'=>json_encode(['mail'=>'tenant@example.test','displayName'=>'Tenant Mail'])]];
    GraphClient::usingTransport($http,fn()=>$connection->complete(1,'auth-code',1,'1'));parse_str((string)$http->requests[0]['body'],$form);m365Assert($form['client_secret']==='client-secret-one'&&$form['code']==='auth-code','OAuth exchange did not use tenant credentials');
    $status=$connection->status(1);m365Assert($status['connected']&&$status['connected_email']==='tenant@example.test','Connection status missing');
    $http=new TenantM365FakeHttp();$http->responses=[['body'=>json_encode(['access_token'=>'wrong-access','refresh_token'=>'wrong-refresh','expires_in'=>3600,'scope'=>'Mail.Send'])],['body'=>json_encode(['mail'=>'other-tenant@example.test'])]];GraphClient::usingTransport($http,fn()=>m365Fails(fn()=>$connection->complete(1,'wrong-account',1,'2'),'Absenderadresse'));m365Assert($connection->status(1)['connected_email']==='tenant@example.test','Wrong Microsoft identity replaced tenant connection');
    $prepared=TenantMailDelivery::prepare($pdo,1,new MailMessage('recipient@example.test','Subject','Body','forged@example.test','Forged',''));
    m365Assert($prepared['transport']==='microsoft_graph_system'&&$prepared['graph_sender']['access_token']==='access-one'&&$prepared['message']->fromEmail==='tenant@example.test','Tenant Graph sender not selected');
    $pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=2')->execute([json_encode($mail,JSON_THROW_ON_ERROR)]);m365Fails(fn()=>TenantMailDelivery::prepare($pdo,2,new MailMessage('r@example.test','S','B','','','')),'nicht verbunden');
    $pdo->exec('UPDATE tenant_mail_m365_connections SET token_expires_at=0 WHERE tenant_id=1');$http=new TenantM365FakeHttp();$http->responses=[['body'=>json_encode(['access_token'=>'access-two','refresh_token'=>'refresh-two','expires_in'=>3600,'scope'=>'User.Read Mail.Send'])]];
    $token=GraphClient::usingTransport($http,fn()=>$connection->accessToken(1));m365Assert($token==='access-two','Token refresh failed');parse_str((string)$http->requests[0]['body'],$refreshForm);m365Assert($refreshForm['refresh_token']==='refresh-one'&&$refreshForm['client_secret']==='client-secret-one','Refresh crossed credential boundary');
    $tokens=$pdo->query('SELECT access_token_encrypted,refresh_token_encrypted FROM tenant_mail_m365_connections WHERE tenant_id=1')->fetch();m365Assert(TenantMailOAuthSecret::decrypt(1,'access_token',$tokens['access_token_encrypted'])==='access-two'&&TenantMailOAuthSecret::decrypt(1,'refresh_token',$tokens['refresh_token_encrypted'])==='refresh-two','Rotated tokens not encrypted correctly');
    $copy=$settings->proposeCopy(1,2);$settings->save(1,2,'mail','0',$copy);m365Assert(!$connection->status(2)['has_client_secret']&&!$connection->status(2)['connected'],'Copy transferred Microsoft credentials');
    $connection->disconnect(1,1,'2');$status=$connection->status(1);m365Assert(!$status['connected']&&$status['has_client_secret'],'Disconnect removed client configuration');m365Fails(fn()=>$connection->sender(1),'nicht verbunden');
    // A delegated shared mailbox keeps its own tenant-bound credentials and visible sender.
    $shared=$mail;$shared['from_email']='shared@example.test';
    $settings->save(1,2,'mail','1',$settings->proposeMail(1,2,$shared,'',false,'shared-secret'));
    $http=new TenantM365FakeHttp();$http->responses=[['body'=>json_encode(['access_token'=>'shared-access','refresh_token'=>'shared-refresh','expires_in'=>3600,'scope'=>'User.Read Mail.Send Mail.Send.Shared'])],['body'=>json_encode(['mail'=>'delegate@example.test'])]];
    GraphClient::usingTransport($http,fn()=>$connection->complete(2,'shared-code',1,'2'));
    parse_str($http->requests[0]['body'],$sharedForm);m365Assert($sharedForm['client_secret']==='shared-secret','Shared OAuth used foreign secret');
    m365Assert($connection->status(2)['connected_email']==='delegate@example.test','Connected account must remain the delegate');
    $prepared=TenantMailDelivery::prepare($pdo,2,new MailMessage('recipient@example.test','Synthetic','Body','forged@example.test','Forged',''));
    m365Assert($prepared['graph_sender']['mailbox_type']==='shared'&&$prepared['graph_sender']['mailbox_address']==='shared@example.test'&&$prepared['graph_sender']['access_token']==='shared-access'&&$prepared['message']->fromEmail==='shared@example.test','Delegated tenant sender incorrect');
    $sharedCipher=$pdo->query('SELECT access_token_encrypted FROM tenant_mail_m365_connections WHERE tenant_id=2')->fetchColumn();m365Fails(fn()=>TenantMailOAuthSecret::decrypt(1,'access_token',$sharedCipher),'entschlüsselt');
    m365Assert(!$connection->status(1)['connected']&&$connection->status(1)['has_client_secret'],'Shared connection altered another tenant');
    $http=new TenantM365FakeHttp();$http->responses=[['body'=>json_encode(['access_token'=>'denied-access','refresh_token'=>'denied-refresh','scope'=>'Mail.Send'])],['body'=>json_encode(['mail'=>'delegate@example.test'])]];
    GraphClient::usingTransport($http,fn()=>m365Fails(fn()=>$connection->complete(2,'missing-shared-scope',1,'3'),'Mail.Send.Shared'));
    m365Assert($pdo->query('SELECT access_token_encrypted FROM tenant_mail_m365_connections WHERE tenant_id=2')->fetchColumn()===$sharedCipher,'Denied OAuth overwrote connection');
    $pdo->exec("UPDATE tenant_mail_m365_connections SET granted_scopes='Mail.Send',token_expires_at=0 WHERE tenant_id=2");
    $http=new TenantM365FakeHttp();GraphClient::usingTransport($http,fn()=>m365Fails(fn()=>$connection->sender(2),'Mail.Send.Shared'));m365Assert(!$http->requests,'Missing shared scope reached network');
    $pdo->exec("UPDATE tenant_mail_m365_connections SET granted_scopes='Mail.Send Mail.Send.Shared' WHERE tenant_id=2");
    $http=new TenantM365FakeHttp();$http->responses=[['body'=>json_encode(['access_token'=>'reduced-access','refresh_token'=>'reduced-refresh','expires_in'=>3600,'scope'=>'Mail.Send'])]];
    GraphClient::usingTransport($http,fn()=>m365Fails(fn()=>$connection->sender(2),'Mail.Send.Shared'));
    m365Assert(count($http->requests)===1&&str_contains($http->requests[0]['url'],'/token'),'Reduced refresh scopes were not checked before send');
    $pdo->exec("UPDATE tenant_mail_m365_connections SET granted_scopes='Mail.Send Mail.Send.Shared',token_expires_at=0 WHERE tenant_id=2");
    $http=new TenantM365FakeHttp();$http->responses=[['body'=>json_encode(['access_token'=>'raced-access','refresh_token'=>'raced-refresh','expires_in'=>3600,'scope'=>'Mail.Send Mail.Send.Shared'])]];
    $http->afterRequest=fn()=>$pdo->exec('UPDATE tenant_mail_settings SET revision=revision+1 WHERE tenant_id=2');
    GraphClient::usingTransport($http,fn()=>m365Fails(fn()=>$connection->sender(2),'geändert'));
    m365Assert(TenantMailOAuthSecret::decrypt(2,'access_token',$pdo->query('SELECT access_token_encrypted FROM tenant_mail_m365_connections WHERE tenant_id=2')->fetchColumn())==='reduced-access','Concurrent change stored stale refresh');
    $connection->disconnect(2,1,'4');m365Fails(fn()=>$connection->sender(2),'nicht verbunden');
    $audit=(string)$pdo->query('SELECT GROUP_CONCAT(CONCAT(before_values,after_values)) FROM tenant_operation_audit')->fetchColumn();foreach(['access-one','access-two','refresh-one','refresh-two','client-secret-one','shared-access','shared-refresh','shared-secret','reduced-access','reduced-refresh','raced-access',$cipher] as $secret)m365Assert(!str_contains($audit,$secret),'OAuth secret leaked to audit');
    echo "Tenant Microsoft 365: tenant-bound secret, OAuth exchange, identity check, token rotation, delivery selection, copy isolation and disconnect passed.\n";
}finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->exec('DROP DATABASE `'.$db.'`');}
