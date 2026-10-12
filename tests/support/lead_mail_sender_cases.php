<?php
// No Graph/SMTP requests: cached synthetic tokens and a memory-only final transport.
use App\Services\{LeadMailSenderService as LeadSender,LeadTenantMailTransport as LeadTransport,LeadMemoryMailTransport as MemoryMail,MailMessage};
use App\Tenancy\{LeadRecordAccess as MailAccess,TenantM365SenderAccess as SenderGrant};
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$wAccess=new MailAccess($pdo,1,$w);$gAccess=new MailAccess($pdo,1,$g);
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$g,'leads',3) ON DUPLICATE KEY UPDATE access_level=3");
$pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Read Mail.Send Mail.Send.Shared',connection_status='connected'");
$pdo->exec("INSERT INTO user_m365_mailboxes(id,connection_id,mailbox_address,display_name,mailbox_type,can_read,is_enabled,can_send) VALUES(104,101,'shared@example.test','Shared','shared',1,1,1)");
$pdo->exec("INSERT INTO user_m365_connections(id,user_id,tenant_id,microsoft_user_id,microsoft_email,display_name,connection_status,granted_scopes,access_token_cipher,token_expires_at) VALUES(105,2,'synthetic-provider','foreign-actor','foreign@example.test','Foreign','connected','Mail.Send','foreign-token',UNIX_TIMESTAMP()+3600)");
$pdo->exec("INSERT INTO user_m365_mailboxes(id,connection_id,mailbox_address,display_name,mailbox_type,can_read,is_enabled,can_send) VALUES(105,105,'foreign@example.test','Foreign','personal',1,1,1)");
$grantSender=static function(int $tenant,int $mailbox)use($pdo):void{
    $s=$pdo->prepare('SELECT '.SenderGrant::COLUMNS.' FROM user_m365_mailboxes m JOIN user_m365_connections c ON c.id=m.connection_id JOIN users u ON u.id=c.user_id WHERE m.id=?');$s->execute([$mailbox]);$row=$s->fetch();
    $pdo->prepare('INSERT INTO tenant_m365_sender_grants(tenant_id,mailbox_id,identity_hash,is_allowed,revision,updated_by) VALUES(?,?,?,1,1,1) ON DUPLICATE KEY UPDATE identity_hash=VALUES(identity_hash),is_allowed=1')->execute([$tenant,$mailbox,SenderGrant::identity($row)]);
};
$grantSender($w,101);$grantSender($g,102);$grantSender($w,104);$grantSender($w,105);
$globalSettings=array_replace($settings,['from_email'=>'global-sender@example.test','from_name'=>'Global synthetic','archive_bcc'=>'global-archive@example.test']);
$pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)')->execute([$g,json_encode($globalSettings)]);
$pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json) VALUES(?,?)')->execute([$g,json_encode(['offer_mail_reply_to_mode'=>'user','system_mail_template_enabled'=>'0'])]);
$originalMailCount=count(MemoryMail::$messages);
$factory=MemoryMail::create(...);
$user=$pdo->query('SELECT * FROM users WHERE id=1')->fetch();
$message=new MailMessage('customer@example.test','Synthetic MIME','<p>Synthetic</p>','','','','copy@example.test','manual@example.test',true,[['name'=>'synthetic.txt','mime'=>'text/plain','content'=>'synthetic attachment']],'attachments');
try {
    repairAssert(array_column((new SenderGrant($pdo))->options(1,$w),'id')===[101,104],'Sender options included foreign tenant/account or lost shared mailbox');
    repairAssert($refused(fn()=>LeadSender::forAccess($pdo,$wAccess,102)),'Explicit foreign mailbox silently fell back');
    repairAssert($refused(fn()=>LeadSender::forAccess($pdo,$wAccess,105)),'Another actor account was borrowed');
    repairAssert($refused(fn()=>LeadSender::forAccess($pdo,$wAccess,999)),'Missing explicit sender silently fell back');
    // A remembered foreign default is only a preference, never an explicit request.
    $pdo->exec('INSERT INTO user_m365_mail_preferences(user_id,last_sender_mailbox_id) VALUES(1,102)');
    repairAssert((int)LeadSender::forAccess($pdo,$wAccess)['id']===101,'Foreign preference selected foreign mailbox');
    $pdo->exec('UPDATE user_m365_mail_preferences SET last_sender_mailbox_id=104 WHERE user_id=1');
    repairAssert((int)LeadSender::forAccess($pdo,$wAccess)['id']===101,'Matching personal sender must precede remembered permitted shared sender');
    repairAssert((int)LeadSender::forAccess($pdo,$wAccess,104)['id']===104,'Explicit permitted shared sender must remain selected');
    $transport=new LeadTransport($pdo,$wAccess,1,101,$user,true,$factory);
    $transport->send($message);$sent=end(MemoryMail::$messages);
    repairAssert((int)$pdo->query('SELECT last_sender_mailbox_id FROM user_m365_mail_preferences WHERE user_id=1')->fetchColumn()===101,'Last sender preference not retained');
    repairAssert($sent['tenantId']===$w && $sent['fromEmail']==='mail101@example.test','Personal sender/tenant not preserved');
    repairAssert($sent['bcc']==='manual@example.test, own-archive@example.test' && $sent['cc']==='copy@example.test','Tenant archive/manual recipients changed');
    repairAssert($sent['attachments']===$message->attachments && $sent['body']===$message->body,'Envelope adapter changed content/attachments');
    (new LeadTransport($pdo,$gAccess,900,102,$user,true,$factory))->send($message);$sent=end(MemoryMail::$messages);
    repairAssert($sent['tenantId']===$g && $sent['fromEmail']==='mail102@example.test' && !str_contains($sent['bcc'],'own-archive'),'Global sender inherited Wenzel envelope');
    repairAssert(str_contains($sent['bcc'],'global-archive@example.test'),'Global archive missing');
    (new LeadTransport($pdo,$wAccess,1,104,$user,false,$factory))->send($message);$sent=end(MemoryMail::$messages);
    repairAssert($sent['fromEmail']==='shared@example.test' && $sent['bcc']==='manual@example.test','Shared selection/test archive rule changed');
    $pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Send' WHERE id=101");
    repairAssert($refused(fn()=>new LeadTransport($pdo,$wAccess,1,104,$user,true,$factory)),'Shared mailbox without shared scope admitted');
    $pdo->exec("UPDATE user_m365_connections SET granted_scopes='Mail.Send Mail.Send.Shared' WHERE id=101");
    $before=count(MemoryMail::$messages);
    $transport=new LeadTransport($pdo,$wAccess,1,101,$user,true,$factory);
    MemoryMail::$beforeTransport=fn()=>$pdo->exec("UPDATE tenant_m365_sender_grants SET is_allowed=0 WHERE tenant_id=$w AND mailbox_id=101");
    repairAssert($refused(fn()=>$transport->send($message)),'Grant revoked after preparation still sent');
    repairAssert(count(MemoryMail::$messages)===$before,'Revocation reached real transport');
    MemoryMail::$beforeTransport=null;$grantSender($w,101);
    $transport=new LeadTransport($pdo,$wAccess,1,101,$user,true,$factory);
    $pdo->exec("UPDATE user_m365_connections SET microsoft_user_id='changed-account' WHERE id=101");
    repairAssert($refused(fn()=>$transport->send($message)),'Token reused after account replacement');
    $pdo->exec("UPDATE user_m365_connections SET microsoft_user_id='account-101' WHERE id=101");
    $pdo->exec("INSERT INTO roles VALUES(98,'sysadmin','Sysadmin'); INSERT INTO user_roles VALUES(1,98)");
    $pdo->exec("DELETE FROM tenant_m365_sender_grants WHERE tenant_id=$w; UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
    (new LeadTransport($pdo,$wAccess,1,101,$user,true,$factory))->send($message);
    repairAssert($refused(fn()=>new LeadTransport($pdo,$wAccess,1,105,$user,true,$factory)),'Sysadmin borrowed another personal account');
    $transport=new LeadTransport($pdo,$wAccess,1,101,$user,true,$factory);
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    repairAssert($refused(fn()=>$transport->send($message)),'Locked sysadmin sent');
    $pdo->exec("UPDATE users SET status='active' WHERE id=1; DELETE FROM user_roles WHERE user_id=1 AND role_id=98");
    repairAssert($refused(fn()=>$transport->send($message)),'Revoked sysadmin sent');
} finally {
    MemoryMail::$beforeTransport=null;
    $pdo->exec("UPDATE users SET status='active' WHERE id=1; DELETE FROM user_roles WHERE role_id=98; DELETE FROM roles WHERE id=98; UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
    $pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=$g AND scope_code='leads'; DELETE FROM tenant_mail_configuration WHERE tenant_id=$g; DELETE FROM tenant_mail_settings WHERE tenant_id=$g");
    unset($_ENV['TENANT_LEAD_WORKFLOWS']);
}
echo "Lead sender transport: tenant grants, personal/shared identity, explicit rejection, live revocation, sysadmin, archive/test envelopes and attachment preservation passed.\n";
