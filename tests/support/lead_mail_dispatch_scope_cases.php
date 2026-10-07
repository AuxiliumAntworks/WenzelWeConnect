<?php
// Actual draft/send and MIME preparation; external delivery is replaced and tokens are synthetic cached values.
repairAssert(!class_exists(App\Services\M365SenderService::class,false),'Dispatch test must install its no-network fakes before autoload');
require __DIR__.'/lead_mail_dispatch_fake.php';
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$oldSession=$_SESSION??[];$oldPost=$_POST;$oldGet=$_GET;$oldServer=$_SERVER;
try{
    $_SESSION=['user_id'=>1];$_SERVER['HTTP_HOST']='127.0.0.1:8088';$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>$w];
    $fields=App\Tenancy\LeadRequestContext::formFields($pdo);preg_match_all('/name="([^"]+)" value="([^"]*)"/',$fields,$matches,PREG_SET_ORDER);
    $signed=[];foreach($matches as$match)$signed[$match[1]]=html_entity_decode($match[2],ENT_QUOTES,'UTF-8');
    $_SERVER['REQUEST_METHOD']='POST';$_POST=$signed+['customer_id'=>'1','customer_contact_id'=>'1','subject'=>'Synthetic dispatch','body'=>'Synthetic dispatch body','offer_id'=>'0'];$_GET=[];
    $pdo->exec('ALTER TABLE lead_mail_log ADD COLUMN IF NOT EXISTS sender_connection_id BIGINT,ADD COLUMN IF NOT EXISTS sender_mailbox_id BIGINT,ADD COLUMN IF NOT EXISTS from_email VARCHAR(190),ADD COLUMN IF NOT EXISTS bcc_email TEXT');
    $service=new App\Services\LeadExternalMailService(App\Services\LeadMemoryMailTransport::create(...));
    $save=new ReflectionMethod($service,'saveDraft');$send=new ReflectionMethod($service,'sendDraft');$test=new ReflectionMethod($service,'sendTestMail');
    $user=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
    $id=$save->invoke($service,$pdo,0,0,null,$user);
    $test->invoke($service,$pdo,$id,$user);
    repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===1 && App\Services\LeadMemoryMailTransport::$messages[0]['to']===$user['email'],'Testmail recipient changed');
    repairAssert(App\Services\LeadMemoryMailTransport::$messages[0]['bcc']==='' && App\Services\LeadMemoryMailTransport::$messages[0]['cc']==='','Testmail gained archive or customer copies');
    repairAssert(App\Services\LeadMemoryMailTransport::$messages[0]['fromEmail']==='own-sender@example.test' && App\Services\LeadMemoryMailTransport::$messages[0]['tenantId']===$w,'Testmail lost tenant envelope');
    repairAssert($pdo->query('SELECT status_code FROM leads WHERE id='.$id)->fetchColumn()==='open','Testmail changed draft status');
    App\Services\LeadMemoryMailTransport::$result=false;
    repairAssert($refused(fn()=>$send->invoke($service,$pdo,$id,$user)),'Failed dispatch did not return failure');
    repairAssert($pdo->query('SELECT status_code FROM leads WHERE id='.$id)->fetchColumn()==='open','Existing failure path did not restore editable draft');
    App\Services\LeadMemoryMailTransport::$result=true;
    $send->invoke($service,$pdo,$id,$user);
    repairAssert($pdo->query('SELECT source FROM leads WHERE id='.$id)->fetchColumn()==='weconnect_mail','Successful dispatch did not keep existing completed transition');
    repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===3,'Unexpected dispatch count');
    repairAssert(App\Services\LeadMemoryMailTransport::$messages[2]['bcc']==='own-archive@example.test','Customer mail used another tenant archive');
    repairAssert($refused(fn()=>$send->invoke($service,$pdo,$id,$user)),'Completed draft sent again');
    repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===3,'Duplicate delivery reached adapter');
    foreach(['subject'=>'Concurrent subject','metadata_json'=>'{"bcc_email":"changed@example.test"}'] as $field=>$replacement){
        $race=$save->invoke($service,$pdo,0,0,null,$user);
        $snapshot=$pdo->query('SELECT * FROM leads WHERE id='.$race)->fetch();
        $pdo->prepare('UPDATE leads SET '.$field.'=? WHERE id=?')->execute([$replacement,$race]);
        repairAssert(App\Services\LeadMailWriteScope::claim($pdo,$snapshot,1)->rowCount()===0,'Concurrent draft edit was claimed with stale content');
        repairAssert($pdo->query('SELECT status_code FROM leads WHERE id='.$race)->fetchColumn()==='open','Concurrent edit changed delivery state');
    }
    $second=$save->invoke($service,$pdo,0,0,null,$user);
    App\Services\LeadMemoryMailTransport::$beforeTransport=static function()use($pdo,$w){$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");};
    repairAssert($refused(fn()=>$send->invoke($service,$pdo,$second,$user)),'Revocation during sender lookup did not stop delivery');
    repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===3,'Revoked actor reached external dispatch');
    $pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    repairAssert($pdo->query('SELECT status_code FROM leads WHERE id='.$second)->fetchColumn()==='planned','Denied dispatch incorrectly released its claim after rights revocation');
}finally{
    App\Services\LeadMemoryMailTransport::$beforeTransport=null;
    $_SESSION=$oldSession;$_POST=$oldPost;$_GET=$oldGet;$_SERVER=$oldServer;unset($_ENV['TENANT_LEAD_WORKFLOWS']);
}
echo "Lead mail dispatch service: existing test/failure/success/duplicate paths, live revocation, and no transaction around external delivery passed with a memory-only adapter.\n";
