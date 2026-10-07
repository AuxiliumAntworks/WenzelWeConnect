<?php
// Uses the parent's native MariaDB fixture. No delivery adapter can send externally.
$pdo->exec('ALTER TABLE customers ADD phone VARCHAR(80)');
$pdo->exec('ALTER TABLE customer_contacts ADD salutation VARCHAR(40),ADD title VARCHAR(80),ADD position VARCHAR(80),ADD department VARCHAR(80)');
$pdo->exec('ALTER TABLE leads ADD COLUMN IF NOT EXISTS metadata_json LONGTEXT');
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_settings(setting_key VARCHAR(190) PRIMARY KEY,setting_value TEXT,is_active TINYINT DEFAULT 1)');
(new ReflectionProperty(App\Core\Database::class,'pdo'))->setValue(null,$pdo);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/329_lead_notification_queue.sql'))as$sql)$pdo->exec($sql);
$_ENV['TENANT_LEAD_WORKFLOWS']='1';
$builder=App\Services\LeadNotificationMessageService::class;
$queue=App\Services\LeadNotificationQueueService::class;
repairAssert($builder::visible($pdo,1,1),'Authorized notification recipient refused');
repairAssert(!$builder::visible($pdo,1,2),'Recipient without lead permission admitted');
$mail=$builder::build($pdo,1,1,'customer_lead_changed',1,'Synthetic change');
repairAssert($mail['tenant_id']===$w && str_contains($mail['body'],'&tenant='.$w),'Notification lost persisted tenant context');
$queue::enqueue($pdo,1,2,'customer_lead_changed',1,'Foreign message',array_replace($mail,['to'=>'foreign@example.test']));
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn()===0,'Unauthorized notification entered queue');
$queue::enqueue($pdo,1,1,'customer_lead_changed',1,'Synthetic change',$mail);
repairAssert((int)$pdo->query('SELECT COUNT(*) FROM lead_notification_queue')->fetchColumn()===1,'Authorized notification not queued');
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
$transport=new class implements App\Services\MailTransport {public function send(App\Services\MailMessage $message):bool {throw new RuntimeException('Revoked recipient reached delivery');}};
$result=$queue::process($pdo,$transport,time()+301);
repairAssert($result===['sent'=>0,'failed'=>0,'skipped'=>1],'Queued notification did not honor live membership revocation');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
foreach(['380_tenant_mail_configuration.sql','373_tenant_mail_templates.sql']as$file){
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/'.$file))as$sql)$pdo->exec($sql);
}
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id BIGINT UNSIGNED PRIMARY KEY,values_json LONGTEXT,smtp_password_encrypted TEXT NULL)');
$pdo->exec("INSERT INTO tenant_mail_configuration_binding(id,legacy_tenant_id,is_active) VALUES(1,$w,1)");
$pdo->exec("INSERT INTO mail_template_binding(id,legacy_tenant_id,is_active) VALUES(1,$w,1)");
$settings=App\Tenancy\TenantMailCatalog::defaults();
$settings=array_replace($settings,['transport'=>'php_mail','from_email'=>'own-sender@example.test','from_name'=>'Own tenant','reply_to_email'=>'fixed@example.test','archive_bcc'=>'own-archive@example.test']);
$pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json) VALUES(?,?)')->execute([$w,json_encode($settings)]);
$pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json) VALUES(?,?)')->execute([$w,json_encode(['offer_mail_reply_to_mode'=>'user','system_mail_template_enabled'=>'0'])]);
$transport=new class implements App\Services\MailTransport {
    public ?App\Services\MailMessage $last=null;
    public function send(App\Services\MailMessage $message):bool{$this->last=$message;return true;}
};
$mail=$builder::build($pdo,1,1,'lead_responsible_changed',1,'Synthetic change');
repairAssert($builder::send($pdo,$mail,$mail['body'],$transport),'Synthetic tenant delivery failed');
repairAssert($transport->last->fromEmail==='own-sender@example.test' && $transport->last->bcc==='own-archive@example.test','Notification used another tenant envelope');
repairAssert($transport->last->replyTo===$mail['to'],'Notification lost the existing personal reply-to rule');
repairAssert($transport->last->tenantId===$w && App\Services\TenantMailTemplateStore::explicitTenant($pdo)===null,'Notification leaked or lost explicit tenant context');
unset($_ENV['TENANT_LEAD_WORKFLOWS']);
echo "Lead notifications: source tenant, recipient scope and membership revocation before delivery passed.\n";
