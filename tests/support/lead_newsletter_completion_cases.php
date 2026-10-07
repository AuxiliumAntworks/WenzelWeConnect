<?php
// Real completion claim and stored tenant recipient; only final delivery is replaced.
$pdo->exec("ALTER TABLE app_tenants ADD COLUMN IF NOT EXISTS entry_domain VARCHAR(190); UPDATE app_tenants SET entry_domain='global.example.test' WHERE id=$g");
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/285_newsletter_queue_status_mail.sql')) as $sql)
    if(preg_match('/\bALTER TABLE\b/i',$sql))$pdo->exec($sql);
$pdo->prepare('INSERT INTO tenant_newsletter_settings(tenant_id,setting_key,setting_value) VALUES(?,?,?)')->execute([$g,'newsletter_queue_status_recipient_email','global-status@example.test']);
$completionService=new App\Services\NewsletterService($pdo,$gAccess,$transportFactory);
$notify=new ReflectionMethod($completionService,'notifyCampaignCompletion');
$pdo->exec("UPDATE newsletter_campaigns SET status='sent' WHERE id=$combinedId");
$before=count(App\Services\LeadMemoryMailTransport::$messages);
$notify->invoke($completionService,$combinedId);
$sent=end(App\Services\LeadMemoryMailTransport::$messages);
repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===$before+1 && $sent['to']==='global-status@example.test' && $sent['fromEmail']==='global-sender@example.test','Completion recipient/envelope not bound to campaign tenant');
repairAssert($pdo->query('SELECT completion_notified_at FROM newsletter_campaigns WHERE id='.$combinedId)->fetchColumn()!==null,'Successful status not recorded');
$notify->invoke($completionService,$combinedId);
repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===$before+1,'Completion sent twice');
$pdo->exec('UPDATE newsletter_campaigns SET completion_notified_at=NULL WHERE id='.$combinedId);
$pdo->prepare('UPDATE tenant_newsletter_settings SET setting_value=? WHERE tenant_id=? AND setting_key=?')->execute(['',$g,'newsletter_queue_status_recipient_email']);
$notify->invoke($completionService,$combinedId);
repairAssert(count(App\Services\LeadMemoryMailTransport::$messages)===$before+1,'Missing tenant status recipient fell back to Wenzel');
$state=$pdo->query('SELECT completion_notified_at,completion_notification_claimed_at,completion_notification_error FROM newsletter_campaigns WHERE id='.$combinedId)->fetch(PDO::FETCH_ASSOC);
repairAssert($state['completion_notified_at']===null && $state['completion_notification_claimed_at']===null && str_contains($state['completion_notification_error'],'Empfänger'),'Missing recipient did not leave a retryable diagnostic');
echo "Newsletter completion: own stored recipient/system sender, one-time claim and missing-recipient refusal passed.\n";
