<?php
// Extends the same guarded local MariaDB fixture; Graph is entirely synthetic.
$pdo->exec('INSERT IGNORE INTO tenant_registry_administrators VALUES(1)');
$beforeMailboxSchema=$bindings->snapshot(2);
foreach ([1,2] as $pass) foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/394_lead_microsoft_mailbox_ownership.sql')) as $sql)$pdo->exec($sql);
repairAssert($bindings->snapshot(2)===$beforeMailboxSchema,'Additive mailbox schema modified existing bindings');
$pdo->exec("INSERT INTO user_m365_connections(id,user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,connection_status,granted_scopes,access_token_cipher,token_expires_at) VALUES(30,2,'provider-provision','account-provision','person@example.test','Provision','connected','Mail.Read Mail.Read.Shared Calendars.ReadWrite Calendars.ReadWrite.Shared','synthetic-token',UNIX_TIMESTAMP()+3600)");
$pdo->exec("INSERT INTO user_m365_mailboxes VALUES(301,30,'person@example.test','Own','personal',1,1,'verified'),(302,30,'global@example.test','Global','shared',1,1,'verified'),(303,30,'alias@example.test','Global alias','shared',1,1,'verified')");
$graph=new class implements App\Services\GraphHttpTransport {
    public array $requests=[],$calendars=['me'=>[],'global'=>[]];
    public bool $failAfterFirst=false;
    public function request(string $method,string $url,array $headers,?string $body,int $timeout,int $connectTimeout=8):array {
        $this->requests[]=compact('method','url','body');
        $path=rawurldecode(parse_url($url,PHP_URL_PATH));
        $key=str_contains($path,'/me/')?'me':'global';
        $owner=$key==='me'?'person@example.test':'global@example.test';
        if($method==='GET' && str_ends_with($path,'/calendar'))$data=['id'=>'primary-'.$key,'owner'=>['address'=>$owner]];
        elseif($method==='GET' && str_ends_with($path,'/calendars'))$data=['value'=>$this->calendars[$key]];
        elseif($method==='POST' && str_ends_with($path,'/calendars')) {
            $interrupt=$this->failAfterFirst && count($this->calendars[$key])===1;
            $data=['id'=>$key.'-'.(count($this->calendars[$key])+1),'name'=>json_decode($body,true)['name'],'canEdit'=>true,'owner'=>['address'=>$owner]];
            $this->calendars[$key][]=$data;
            if($interrupt){$this->failAfterFirst=false;throw new RuntimeException('Synthetic lost response after second create');}
        } elseif($method==='GET' && str_contains($path,'/calendarView/delta'))$data=['value'=>[],'@odata.deltaLink'=>$url];
        elseif($method==='POST' && str_ends_with($path,'/cancel'))$data=[];
        else throw new RuntimeException('Unexpected synthetic request: '.$method.' '.$url);
        return ['body'=>json_encode($data),'status'=>200,'content_type'=>'application/json'];
    }
    public function multiGet(array $urls,array $headers):array{throw new RuntimeException('No live requests');}
};
$provision=new App\Services\LeadTenantCalendarProvisionService($pdo);
$version=fn()=>App\Tenancy\UserTenantAssignment::version($bindings->snapshot(2));
$ensure=fn(int $tenant,int $mailbox)=>App\Services\GraphClient::usingTransport($graph,fn()=>$provision->ensure(1,2,$tenant,30,$mailbox,$version()));
$count=count($graph->requests);
$fails(fn()=>App\Services\GraphClient::usingTransport($graph,fn()=>$provision->ensure(1,2,2,30,302,'stale')),App\Tenancy\PermissionConflict::class);
repairAssert(count($graph->requests)===$count,'Stale form reached Graph');
$graph->failAfterFirst=true;
$fails(fn()=>$ensure(2,302),RuntimeException::class);
repairAssert(count($graph->calendars['global'])===2,'Synthetic lost response did not create the calendar');
$result=$ensure(2,302);
repairAssert(count($graph->calendars['global'])===2 && count($result['created'])===0,'Retry did not reuse calendars after lost response');
repairAssert(array_column($graph->calendars['global'],'name')===['Global WeConnect','Gobal WeLead'],'Wrong tenant calendar names');
$result=$ensure(2,302);
repairAssert($result['created']===[] && count($graph->calendars['global'])===2,'Repeated load duplicated calendars');
$posts=count(array_filter($graph->requests,fn($r)=>$r['method']==='POST'));
$fails(fn()=>$ensure(1,303),DomainException::class);
repairAssert($posts===count(array_filter($graph->requests,fn($r)=>$r['method']==='POST')),'Alias bypassed mailbox tenant ownership');
$result=$ensure(1,301);
repairAssert(array_column($graph->calendars['me'],'name')===['Wenzel WeConnect','Wenzel WeLead'],'Personal mailbox provisioning changed names');

$assignment=new App\Services\UserMicrosoftAssignmentService($pdo);
$input=[2=>['connection_id'=>'30','mailbox'=>'302','appointments'=>'global-1','leads'=>'global-2']];
$sources=App\Services\GraphClient::usingTransport($graph,fn()=>$assignment->prepare(1,2,$version(),$input));
$write($sources);
$read=App\Services\UserMicrosoftAssignmentService::selection($bindings->snapshot(2));
repairAssert($read[2]['mailbox']==='302' && $read[2]['appointments']==='global-1','Save/reload lost selected mailbox or calendar');
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$binding=$bindings->current(2,2,'appointments');
$context=App\Services\LeadCalendarContext::forBinding($pdo,2,(int)$binding['id']);
repairAssert($context->sharedMailbox() && $context->calendarUrl('global-1')==='https://graph.microsoft.com/v1.0/users/global%40example.test/calendars/global-1','Runtime did not pin shared owner mailbox');
App\Services\GraphClient::usingTransport($graph,fn()=>App\Services\LeadCalendarGraphService::cancelIfExists($context->token(),'global-1','event','synthetic cancellation',$context));
repairAssert(str_contains(end($graph->requests)['url'],'/users/global%40example.test/calendars/global-1/events/event/cancel'),'Cancellation fell back to personal calendar');
$count=count($graph->requests);
$subscription=App\Services\GraphClient::usingTransport($graph,fn()=>App\Services\LeadCalendarSubscriptionService::ensure(null,[],$pdo,2,false,(int)$binding['id']));
repairAssert($subscription['status']==='polling' && count($graph->requests)===$count,'Shared calendar attempted unsupported subscription');
App\Services\GraphClient::usingTransport($graph,fn()=>App\Services\LeadCalendarDeltaService::apply(null,[],$pdo,2,false,true,(int)$binding['id']));
repairAssert(str_contains(end($graph->requests)['url'],'/users/global%40example.test/calendars/global-1/calendarView/delta'),'Import fell back to personal calendar');
$pdo->exec('UPDATE user_m365_mailboxes SET is_enabled=0 WHERE id=302');
$fails(fn()=>$context->calendarUrl('global-1'),DomainException::class);
$pdo->exec('UPDATE user_m365_mailboxes SET is_enabled=1 WHERE id=302');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");
$count=count($graph->requests);$fails(fn()=>$ensure(2,302),DomainException::class);
repairAssert(count($graph->requests)===$count,'Locked actor reached Graph');
$pdo->exec("UPDATE users SET status='active' WHERE id=1");
$pdo->exec('INSERT IGNORE INTO user_roles(user_id,role_id) VALUES(4,99)');
App\Services\GraphClient::usingTransport($graph,fn()=>$provision->ensure(4,2,2,30,302,$version()));
$pdo->exec('DELETE FROM user_roles WHERE user_id=4');
$count=count($graph->requests);
$fails(fn()=>App\Services\GraphClient::usingTransport($graph,fn()=>$provision->ensure(4,2,2,30,302,$version())),DomainException::class);
repairAssert(count($graph->requests)===$count,'Revoked global sysadmin reached Graph');
$pdo->exec('DELETE FROM tenant_registry_administrators WHERE user_id=1');
$count=count($graph->requests);$fails(fn()=>$ensure(2,302),DomainException::class);
repairAssert(count($graph->requests)===$count,'Revoked actor reached Graph');
unset($_ENV['TENANT_LEAD_WORKFLOWS']);
echo "Mailbox provisioning: repeatable schema, own/shared target, partial retry, no duplicates, alias tenant isolation, saved context, owner cancellation/import, shared polling and live revocation passed.\n";
