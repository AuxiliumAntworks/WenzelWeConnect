<?php
// Actual internal forwarding path and MIME preparation, memory-only final transport.
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$oldSession=$_SESSION??[];$oldPost=$_POST;$oldGet=$_GET;$oldServer=$_SERVER;
$documentPath=App\Services\LeadDocumentStorageService::root().'/synthetic-internal-'.bin2hex(random_bytes(6)).'.txt';
file_put_contents($documentPath,'Synthetic internal document');
try {
    $_SESSION=['user_id'=>1];$_SERVER['REQUEST_METHOD']='GET';$_GET=['tenant'=>$w];
    $fields=App\Tenancy\LeadRequestContext::formFields($pdo);preg_match_all('/name="([^"]+)" value="([^"]*)"/',$fields,$matches,PREG_SET_ORDER);
    $signed=[];foreach($matches as$match)$signed[$match[1]]=html_entity_decode($match[2],ENT_QUOTES,'UTF-8');
    $_GET=[];$_SERVER['REQUEST_METHOD']='POST';
    $_POST=$signed+['recipient_contact_ids'=>['7'],'to_email'=>'manual@example.test; SELECTED@example.test','cc_email'=>'copy@example.test','subject'=>'Synthetic internal forwarding','body'=>'<p>{lead.subject}</p><p>{lead.url}</p>','document_ids'=>['71']];
    $lead=$pdo->query('SELECT * FROM leads WHERE id=1')->fetch();$lead['customer_name']='Synthetic customer';
    $user=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
    $recipients=[7=>['email'=>'selected@example.test']];
    $docs=[['id'=>71,'storage_path'=>basename($documentPath),'original_name'=>'Document.txt','mime_type'=>'text/plain']];
    $service=new App\Services\LeadInternalMailService(App\Services\LeadMemoryMailTransport::create(...));
    $send=new ReflectionMethod($service,'send');
    $dispatch=fn()=>$send->invoke($service,$pdo,1,$lead,$docs,$user,$recipients);
    $before=count(App\Services\LeadMemoryMailTransport::$messages);
    $url=$dispatch();$message=end(App\Services\LeadMemoryMailTransport::$messages);
    repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===$before+1 && str_contains($url,'lead_mail_sent=1') && str_contains($url,'tenant='.$w),'Internal forwarding lost success/context');
    repairAssert($message['tenantId']===$w && $message['fromEmail']==='own-sender@example.test' && $message['bcc']==='own-archive@example.test','Internal mail fell back to global sender/archive');
    repairAssert(strtolower($message['to'])==='selected@example.test, manual@example.test' && $message['cc']==='copy@example.test','Internal manual/selected recipient behavior changed');
    repairAssert($message['attachments'][0]['content']==='Synthetic internal document' && str_contains($message['body'],'tenant='.$w),'Internal attachment or Lead URL changed');
    repairAssert($pdo->query('SELECT status FROM lead_mail_log WHERE lead_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn()==='sent','Internal success not logged');
    App\Services\LeadMemoryMailTransport::$result=false;
    repairAssert(str_contains($dispatch(),'lead_mail_error='),'Internal transport failure not reported');
    repairAssert($pdo->query('SELECT status FROM lead_mail_log WHERE lead_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn()==='failed','Internal failure not logged');
    App\Services\LeadMemoryMailTransport::$result=true;
    $before=count(App\Services\LeadMemoryMailTransport::$messages);$_POST['sender_mailbox_id']=102;
    repairAssert(str_contains($dispatch(),'lead_mail_error=') && count(App\Services\LeadMemoryMailTransport::$messages)===$before,'Foreign-tenant mailbox reached internal transport');
    $grantSender($w,101);$_POST['sender_mailbox_id']=101;
    repairAssert(str_contains($dispatch(),'lead_mail_sent=1'),'Granted personal internal sender refused');
    $message=end(App\Services\LeadMemoryMailTransport::$messages);
    repairAssert($message['fromEmail']==='mail101@example.test' && $message['tenantId']===$w,'Internal personal mailbox lost tenant');
    $before=count(App\Services\LeadMemoryMailTransport::$messages);
    App\Services\LeadMemoryMailTransport::$beforeTransport=fn()=>$pdo->exec("UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE tenant_id=$w AND mailbox_id=101");
    repairAssert(str_contains($dispatch(),'lead_mail_error=') && count(App\Services\LeadMemoryMailTransport::$messages)===$before,'Revoked internal sender still delivered');
    repairAssert($pdo->query('SELECT status_code FROM leads WHERE id=1')->fetchColumn()===$lead['status_code'],'Internal forwarding changed lead status');
}finally{
    @unlink($documentPath);App\Services\LeadMemoryMailTransport::$beforeTransport=null;App\Services\LeadMemoryMailTransport::$result=true;
    $_SESSION=$oldSession;$_POST=$oldPost;$_GET=$oldGet;$_SERVER=$oldServer;unset($_ENV['TENANT_LEAD_WORKFLOWS']);
}
echo "Internal Lead mail: tenant system/personal sender, archive, manual/selected recipients, attachments, logs, failure and live grant revocation passed without external delivery.\n";
