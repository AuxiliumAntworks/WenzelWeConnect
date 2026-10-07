<?php
declare(strict_types=1);
require __DIR__.'/support/mail_communication_bootstrap.php';

use App\Services\{GraphClient,M365ConnectionTokenService,UserMicrosoftAssignmentService};
use App\Tenancy\UserTenantAssignment;

$pdo=mailFixture();
$pdo->exec('CREATE TABLE users(id INT PRIMARY KEY,status TEXT)');$pdo->exec("INSERT INTO users VALUES(1,'active'),(7,'active')");
$pdo->exec('CREATE TABLE roles(id INT PRIMARY KEY,code TEXT,name TEXT)');$pdo->exec("INSERT INTO roles VALUES(1,'sysadmin','Sysadmin')");
$pdo->exec('CREATE TABLE user_roles(user_id INT,role_id INT)');$pdo->exec('INSERT INTO user_roles VALUES(1,1)');
$pdo->exec('CREATE TABLE tenant_registry_administrators(user_id INT)');
$pdo->exec('CREATE TABLE tenant_lead_microsoft_defaults(user_id INT,tenant_id INT,source_kind TEXT,binding_id INT)');
$pdo->exec('CREATE TABLE tenant_lead_microsoft_bindings(id INT,connection_id INT,provider_tenant_id TEXT,provider_user_id TEXT,source_id TEXT,source_name TEXT,source_hash TEXT,mailbox_id INT,is_enabled INT)');
$connection=mailConnection($pdo,7,'User.Read Calendars.ReadWrite Mail.Read');
$identity=$pdo->query('SELECT * FROM user_m365_connections WHERE id='.$connection)->fetch();
mailSame('access-7',M365ConnectionTokenService::pinned($pdo,7,$connection,$identity['tenant_id'],$identity['microsoft_user_id']),'Pinned token selected');
mailThrows(fn()=>M365ConnectionTokenService::pinned($pdo,7,$connection,$identity['tenant_id'],'another-account'),'nicht mehr verfügbar');
$service=new UserMicrosoftAssignmentService($pdo);
$http=new MailGraphAdapter();
$calendar=['id'=>'cal-a','name'=>'Gobal WeLead','canEdit'=>true,'owner'=>['address'=>'joerg@example.test']];
$http->responses=[['body'=>json_encode(['value'=>[$calendar,$calendar+['unused'=>true]],'@odata.nextLink'=>'https://graph.microsoft.com/v1.0/me/calendars?$skip=2'])],['body'=>json_encode(['value'=>[['id'=>'cal-b','name'=>'Gobal WeLead','canEdit'=>true],['id'=>'private-readonly','name'=>'Read only','canEdit'=>false]]])]];
$catalog=GraphClient::usingTransport($http,fn()=>$service->catalog(1,7,$connection));
mailSame(['cal-a','cal-b'],array_column($catalog['calendars'],'id'),'Names do not define source identity; all pages read and repeated IDs deduplicated');
mailSame(1,count($catalog['mailboxes']),'Readable mailbox listed');
$empty=UserTenantAssignment::version([]);
$http->responses=[['body'=>json_encode(['value'=>[$calendar,['id'=>'cal-b','name'=>'Global WeConnect','canEdit'=>true]]])]];
$sources=GraphClient::usingTransport($http,fn()=>$service->prepare(1,7,$empty,[2=>['connection_id'=>(string)$connection,'appointments'=>'cal-b','leads'=>'cal-a','mailbox'=>'1']]));
mailSame(['cal-b','cal-a','joerg@example.test'],array_column($sources,'source_id'),'Verified calendar and mailbox IDs used');
mailSame([2,2,2],array_column($sources,'tenant_id'),'Explicit application tenant retained');
$count=count($http->requests);
GraphClient::usingTransport($http,fn()=>mailThrows(fn()=>$service->prepare(1,7,'stale',[]),'inzwischen'));
mailSame($count,count($http->requests),'Stale form reached Microsoft');
$http->responses=[['body'=>json_encode(['value'=>[],'@odata.nextLink'=>'https://untrusted.example.test/token-target'])]];
GraphClient::usingTransport($http,fn()=>mailThrows(fn()=>$service->catalog(1,7,$connection),'Ungültige'));
mailCheck(!array_filter($http->requests,static fn($request)=>str_contains($request['url'],'untrusted.example.test')),'Pagination sent token to a foreign host');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$count=count($http->requests);GraphClient::usingTransport($http,fn()=>mailThrows(fn()=>$service->catalog(1,7,$connection),'Berechtigung'));
mailSame($count,count($http->requests),'Locked administrator reached Microsoft');
// A reconnect or disconnect during token refresh must never receive the old token.
$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$original=$pdo->query('SELECT * FROM user_m365_connections WHERE id='.$connection)->fetch();
foreach(['identity','disconnect'] as $race) {
    $pdo->prepare('UPDATE user_m365_connections SET microsoft_user_id=?,connection_status="connected",token_expires_at=0 WHERE id=?')->execute([$identity['microsoft_user_id'],$connection]);
    $http->handler=static function(array $request)use($pdo,$connection,$race):array {
        if($race==='identity')$pdo->prepare('UPDATE user_m365_connections SET microsoft_user_id="replacement-account" WHERE id=?')->execute([$connection]);
        else $pdo->prepare('UPDATE user_m365_connections SET connection_status="disconnected" WHERE id=?')->execute([$connection]);
        return ['body'=>'{"access_token":"must-not-be-saved","expires_in":3600}','status'=>200,'content_type'=>'application/json'];
    };
    GraphClient::usingTransport($http,fn()=>mailThrows(fn()=>M365ConnectionTokenService::pinned($pdo,7,$connection,$identity['tenant_id'],$identity['microsoft_user_id']),'geändert'));
    $after=$pdo->query('SELECT * FROM user_m365_connections WHERE id='.$connection)->fetch();
    mailSame($original['access_token_cipher'],$after['access_token_cipher'],'Account change received obsolete refreshed token');
    mailSame($race==='disconnect'?'disconnected':'connected',$after['connection_status'],'Refresh resurrected or damaged changed account');
}
echo "Microsoft assignment metadata: pinned identity, calendar IDs, pagination, source validation, stale forms and live administrator access passed.\n";
