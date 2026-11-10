<?php
// Guarded disposable MariaDB fixture, in-memory transport; never contacts a mail server.
if (defined('TENANT_OFFER_RELEASE_PACKAGE_TEST') && TENANT_OFFER_RELEASE_PACKAGE_TEST) {
    $unchangedTables = ['offers','offer_documents','offer_approvals','tenant_role_permissions','tenant_role_action_permissions','tenant_user_permission_overrides'];
    $beforePackage = [];
    foreach ($unchangedTables as $table) $beforePackage[$table] = $pdo->query('SELECT * FROM '.$table)->fetchAll();
    $packageRunner = new App\Database\MigrationRunner($pdo, dirname(__DIR__,2).'/_database/staged/tenant-offer-workflow');
    $appliedPackage = $packageRunner->migrate();
    repairAssert(count($appliedPackage)===1, 'Expected exactly one staged migration');
    repairAssert($packageRunner->migrate()===[], 'Tracked migration reran');
    foreach ($beforePackage as $table=>$rows) repairAssert($pdo->query('SELECT * FROM '.$table)->fetchAll()===$rows, 'Package changed existing data: '.$table);
    foreach (['tenant_offer_approval_documents','tenant_offer_deliveries','tenant_offer_customer_links','tenant_offer_customer_link_accesses','tenant_offer_customer_link_deliveries','tenant_offer_internal_deliveries','tenant_offer_approval_notifications','tenant_offer_sent_notifications'] as $table) {
        repairAssert((int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn()===0, 'Package adopted historical data: '.$table);
    }
} else {
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-delivery.sql')) as $sql)$pdo->exec($sql);
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-delivery-reconciliation.sql')) as $sql)$pdo->exec($sql);
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-internal-deliveries.sql')) as $sql)$pdo->exec($sql);
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-approval-notifications.sql')) as $sql)$pdo->exec($sql);
    foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-sent-followups.sql')) as $sql)$pdo->exec($sql);
}
require __DIR__.'/tenant_offer_contact_notification_schema_cases.php';
$pdo->exec("ALTER TABLE wenzel_contacts ADD name VARCHAR(100); UPDATE wenzel_contacts SET name=CONCAT('Review contact ',id),email=CONCAT('review-',id,'@example.invalid')");
$pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(?,?,'offers.delivery.reconcile',3)")->execute([1,$w]);
$pdo->exec('ALTER TABLE offer_documents MODIFY id INT NOT NULL AUTO_INCREMENT,ADD mime_type VARCHAR(100),ADD created_by INT,ADD created_at DATETIME');
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INT PRIMARY KEY,values_json LONGTEXT,smtp_password_encrypted TEXT)');
$settings=App\Tenancy\TenantMailCatalog::defaults();$settings['transport']='php_mail';$settings['from_email']='tenant@example.invalid';$settings['from_name']='Synthetic tenant';
$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(?,?,NULL)')->execute([$w,json_encode($settings)]);
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND action_code='action.offers.pdf.open'");
$root=sys_get_temp_dir().'/tenant-delivery-'.bin2hex(random_bytes(8));mkdir($root,0700);
$binary="%PDF-1.7\nsynthetic immutable workflow fixture\n%%EOF\n";
$pdf=static fn()=>['binary'=>$binary,'content_hash'=>(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1)];
$notificationTransport=new class implements App\Services\MailTransport {public array $messages=[];public bool $fail=false;public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;if($this->fail)throw new RuntimeException('Synthetic notification ambiguity');return true;}};
$salesTransport=new class implements App\Services\MailTransport {public array $messages=[];public bool $fail=false;public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;if($this->fail)throw new RuntimeException('Synthetic sales notification ambiguity');return true;}};
$notifier=new App\Tenancy\TenantOfferApprovalNotification($pdo,$notificationTransport);$flow=new App\Tenancy\TenantOfferApprovalWorkflow($pdo,$root,$pdf,$notifier);
$run=static function(string $action,array $input=[])use($flow,$approval,$w):string{return $flow->execute(1,$w,1,$action,$approval->version(1,$w,1,$action),bin2hex(random_bytes(16)),$input);};
$transport=new class implements App\Services\MailTransport {
 public array $messages=[];public bool $fail=false;
 public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;if($this->fail)throw new RuntimeException('Synthetic transport ambiguity');return true;}
};
try{
 $pdo->exec("UPDATE offers SET status='review',approval_status='rejected',sent_at=NULL WHERE id=1");
 repairAssert($run('request',['approver_contact_ids'=>[11]])==='requested','Operational request failed');
 repairAssert(count($notificationTransport->messages)===1&&$notificationTransport->messages[0]->to==='review-11@example.invalid'&&$notificationTransport->messages[0]->fromEmail==='tenant@example.invalid'&&str_contains($notificationTransport->messages[0]->body,'/system/offers/approval?id=1&tenant='.$w),'Tenant approval request notification mismatch');
 $notificationRow=$pdo->query("SELECT * FROM tenant_offer_approval_notifications WHERE event_type='requested' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);repairAssert($notificationRow['status']==='sent'&&!array_key_exists('body',$notificationRow)&&preg_match('/^[a-f0-9]{64}$/D',$notificationRow['body_sha256']),'Approval request notification proof incomplete');
 $pdo->prepare("UPDATE tenant_offer_approval_notifications SET status='pending',started_at=NULL,completed_at=NULL WHERE id=?")->execute([$notificationRow['id']]);$pendingBefore=count($notificationTransport->messages);$pendingResult=$notifier->dispatchPending(1);repairAssert($pendingResult['sent']===1&&count($notificationTransport->messages)===$pendingBefore+1,'Pending notification worker did not deliver exactly once');repairAssert($notifier->dispatchPending(1)['selected']===0,'Sent notification remained pending');
 $requestDoc=(int)$pdo->query('SELECT document_id FROM tenant_offer_approval_documents WHERE offer_id=1')->fetchColumn();
 repairAssert($requestDoc>0,'Request PDF missing');
 $pdo->exec("UPDATE offers SET title='Changed after request' WHERE id=1");
 try{$run('approve');throw new RuntimeException('Changed business data approved');}catch(App\Tenancy\PermissionConflict){}
 $pdo->exec("UPDATE offers SET status='review',approval_status='rejected' WHERE id=1");
 $pdo->exec("CREATE TABLE user_preferences(user_id INT UNSIGNED NOT NULL,preference_key VARCHAR(190) NOT NULL,preference_value VARCHAR(20) NOT NULL,created_at DATETIME,updated_at DATETIME,PRIMARY KEY(user_id,preference_key));INSERT INTO user_preferences VALUES(1,'notifications.offer_approval_requested','0',NOW(),NOW())");$notificationCount=count($notificationTransport->messages);
 $pdo->exec("INSERT INTO user_preferences VALUES(1,'notifications.offer_mail_copy','0',NOW(),NOW())");
 $run('request',['approver_contact_ids'=>[11]]);
 repairAssert(count($notificationTransport->messages)===$notificationCount&&$pdo->query("SELECT status FROM tenant_offer_approval_notifications WHERE event_type='requested' ORDER BY id DESC LIMIT 1")->fetchColumn()==='skipped','Approval notification preference or pre-send recheck ignored');
 $pdo->exec("CREATE TRIGGER reject_operational_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='rollback archive and approval'");
 $fileCount=static fn()=>iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)));
 $filesBefore=$fileCount();
 $before=(int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn();
 try{$run('approve');throw new RuntimeException('Audit trigger did not fail');}catch(PDOException){}
 repairAssert($fileCount()===$filesBefore,'Rollback left unreferenced archive file');
 repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn()===$before,'Rollback left archive row');
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='approval_pending','Rollback left approval');
 $pdo->exec('DROP TRIGGER reject_operational_audit');
 $grantedBefore=count($notificationTransport->messages);
 repairAssert($run('approve')==='approved','Operational approve failed');
 repairAssert(count($notificationTransport->messages)===$grantedBefore+1&&str_contains($notificationTransport->messages[$grantedBefore]->subject,'Freigabe erteilt'),'Granted notification missing: '.json_encode($pdo->query('SELECT event_type,status,recipient,error_message FROM tenant_offer_approval_notifications ORDER BY id')->fetchAll(),JSON_THROW_ON_ERROR));
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_approval_notifications WHERE event_type='granted' AND status='sent'")->fetchColumn()===1,'Granted notification proof missing');
 $sentNotifier=new App\Tenancy\TenantOfferSentNotification($pdo,$salesTransport);$send=new App\Tenancy\TenantOfferDelivery($pdo,$root,$transport,$sentNotifier);
 $expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$key=bin2hex(random_bytes(16));$mail=['to'=>'customer@example.invalid','subject'=>'Synthetic offer','body'=>'Attached approved PDF','cc_email'=>'cc@example.invalid;cc2@example.invalid','bcc_email'=>'private@example.invalid','reply_to_email'=>'reply@example.invalid'];
 $fails(fn()=>$send->send(1,$g,1,$expected,$key,$mail));
 repairAssert(count($transport->messages)===0,'Foreign tenant contacted transport');
 $disabled=$settings;$disabled['transport']='disabled';
 $pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($disabled),$w]);
 $fails(fn()=>$send->send(1,$w,1,$expected,$key,$mail));
 repairAssert(count($transport->messages)===0&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_deliveries')->fetchColumn()===0,'Disabled tenant mail created a delivery attempt');
 $pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($settings),$w]);
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='sent','Send failed');
 $deliveryId=(int)$pdo->query('SELECT id FROM tenant_offer_deliveries ORDER BY id DESC LIMIT 1')->fetchColumn();repairAssert((int)$pdo->query("SELECT COUNT(*) FROM leads WHERE tenant_id=$w AND offer_id=1 AND source='tenant_offer_delivery' AND source_reference='$w:$deliveryId'")->fetchColumn()===1,'Tenant lead event missing after customer delivery');
 repairAssert(count($salesTransport->messages)===1&&$salesTransport->messages[0]->to==='synthetic@example.invalid'&&$salesTransport->messages[0]->fromEmail==='tenant@example.invalid'&&str_contains($salesTransport->messages[0]->body,'/system/offers/show?id=1&tenant='.$w),'Tenant sales notification mismatch');
 $sentNotice=$pdo->query('SELECT * FROM tenant_offer_sent_notifications ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);repairAssert($sentNotice['status']==='sent'&&!array_key_exists('body',$sentNotice)&&preg_match('/^[a-f0-9]{64}$/D',$sentNotice['body_sha256']),'Sales notification proof incomplete');
 $pdo->prepare("UPDATE tenant_offer_sent_notifications SET status='pending',started_at=NULL,completed_at=NULL WHERE id=?")->execute([$sentNotice['id']]);$salesBefore=count($salesTransport->messages);repairAssert($sentNotifier->dispatchPending(1)['sent']===1&&count($salesTransport->messages)===$salesBefore+1,'Sales notification worker failed');repairAssert($sentNotifier->dispatchPending(1)['selected']===0,'Sent sales notification remained pending');
 $pdo->prepare("UPDATE tenant_offer_sent_notifications SET status='pending',started_at=NULL,completed_at=NULL WHERE id=?")->execute([$sentNotice['id']]);$pdo->exec("DELETE FROM tenant_offer_assignments WHERE tenant_id=$w AND offer_id=1 AND user_id=2");$salesBefore=count($salesTransport->messages);$revoked=$sentNotifier->dispatchPending(1);repairAssert($revoked['skipped']===1&&count($salesTransport->messages)===$salesBefore,'Revoked sales assignment reached transport');$pdo->exec("INSERT INTO tenant_offer_assignments VALUES($w,1,2)");
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='sent'&&count($transport->messages)===1,'Replay resent mail');
 repairAssert($transport->messages[0]->fromEmail==='tenant@example.invalid','Wrong tenant sender');
 repairAssert($transport->messages[0]->cc==='cc@example.invalid, cc2@example.invalid'&&$transport->messages[0]->bcc==='private@example.invalid'&&$transport->messages[0]->replyTo==='reply@example.invalid','Customer envelope lost CC/BCC/reply-to');
 foreach(['cc_email','bcc_email','reply_to_email'] as $field){$changedMail=$mail;$changedMail[$field]='changed@example.invalid';try{$send->send(1,$w,1,$expected,$key,$changedMail);throw new RuntimeException('Changed envelope reused request');}catch(App\Tenancy\PermissionConflict){}}
 repairAssert(count($transport->messages)===1,'Changed envelope caused replay delivery');
 repairAssert($transport->messages[0]->attachments[0]['content']===$binary,'Sent PDF differs from approved snapshot');
 repairAssert($transport->messages[0]->attachments[0]['name']==='ANGEBOT-OWN-CREATOR.pdf','Customer attachment uses database ID instead of offer number');
 $sentDocument=(int)$pdo->query('SELECT document_id FROM tenant_offer_deliveries ORDER BY id LIMIT 1')->fetchColumn();
 $pdo->beginTransaction();
 try{
 repairAssert((new App\Tenancy\TenantOfferArchive($pdo,$root))->forWorkflow(1,$w,1,$sentDocument,'pdf.send')===$transport->messages[0]->attachments[0]['content'],'Sent archive bytes differ from actual attachment');
 }finally{$pdo->rollBack();}
 try{$send->send(1,$w,1,$expected,bin2hex(random_bytes(16)),$mail);throw new RuntimeException('Stale new request resent');}catch(App\Tenancy\PermissionConflict){}
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='sent','Accepted transport not recorded');
 $salesTransport->fail=true;$salesBefore=count($salesTransport->messages);$resendVersion=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
 repairAssert($send->send(1,$w,1,$resendVersion,bin2hex(random_bytes(16)),$mail)==='sent'&&count($transport->messages)===2,'Customer delivery failed when sales notification became ambiguous');repairAssert(count($salesTransport->messages)===$salesBefore+1&&$pdo->query("SELECT status FROM tenant_offer_sent_notifications ORDER BY id DESC LIMIT 1")->fetchColumn()==='uncertain','Ambiguous sales notification was not preserved');repairAssert($sentNotifier->dispatchPending(50)['selected']===0,'Uncertain sales notification was automatically retried');$salesTransport->fail=false;
 $pdo->prepare("INSERT INTO user_preferences VALUES(2,'notifications.offer_sent','0',NOW(),NOW()) ON DUPLICATE KEY UPDATE preference_value='0'")->execute();$salesBefore=count($salesTransport->messages);$resendVersion=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
 repairAssert($send->send(1,$w,1,$resendVersion,bin2hex(random_bytes(16)),$mail)==='sent'&&count($transport->messages)===3,'Explicit resend with fresh form denied');repairAssert(count($salesTransport->messages)===$salesBefore&&$pdo->query("SELECT status FROM tenant_offer_sent_notifications ORDER BY id DESC LIMIT 1")->fetchColumn()==='skipped','Sales notification opt-out ignored');$pdo->prepare("DELETE FROM user_preferences WHERE user_id=2 AND preference_key='notifications.offer_sent'")->execute();
 // Reset this disposable fixture to exercise ambiguous delivery; no production recovery path is bypassed.
 $pdo->exec("DELETE FROM tenant_offer_sent_notifications;DELETE FROM leads WHERE source='tenant_offer_delivery';DELETE FROM tenant_offer_deliveries");$pdo->exec("UPDATE offers SET status='approved',sent_at=NULL WHERE id=1");
 $expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$key=bin2hex(random_bytes(16));$transport->fail=true;
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain','Transport exception not recorded');
 $count=count($transport->messages);
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain'&&count($transport->messages)===$count,'Ambiguous delivery retried');
 try{$send->send(1,$w,1,$expected,bin2hex(random_bytes(16)),$mail);throw new RuntimeException('New key bypassed ambiguous delivery');}catch(App\Tenancy\PermissionConflict){}
 $delivery=(int)$pdo->query('SELECT id FROM tenant_offer_deliveries ORDER BY id DESC LIMIT 1')->fetchColumn();$reconcileKey=bin2hex(random_bytes(16));
 $fails(fn()=>$send->reconcile(1,$g,1,$delivery,'confirmed_failed','Foreign tenant must fail',$reconcileKey));
 $pdo->prepare("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=? AND scope_code='offers.delivery.reconcile'")->execute([$w]);
 $fails(fn()=>$send->reconcile(1,$w,1,$delivery,'confirmed_failed','Permission must fail',$reconcileKey));
 $pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(?,?,'offers.delivery.reconcile',3)")->execute([1,$w]);
 repairAssert($send->reconcile(1,$w,1,$delivery,'confirmed_failed','Extern geprüft: nicht angenommen.',$reconcileKey)==='failed','Failed delivery reconciliation failed');
 repairAssert($send->reconcile(1,$w,1,$delivery,'confirmed_failed','Extern geprüft: nicht angenommen.',$reconcileKey)==='failed','Reconciliation replay changed state');
 try{$send->reconcile(1,$w,1,$delivery,'confirmed_sent','Changed replay',$reconcileKey);throw new RuntimeException('Changed reconciliation replay accepted');}catch(App\Tenancy\PermissionConflict){}
 $transport->fail=false;$count=count($transport->messages);
 repairAssert($send->send(1,$w,1,$expected,bin2hex(random_bytes(16)),$mail)==='sent'&&count($transport->messages)===$count+1,'Confirmed failed attempt did not release fresh send');
 // Accepted message followed by a failed audit commit must never be sent again.
 $pdo->exec("DELETE FROM tenant_offer_sent_notifications;DELETE FROM leads WHERE source='tenant_offer_delivery';DELETE FROM tenant_offer_deliveries");$pdo->exec("UPDATE offers SET status='approved',sent_at=NULL WHERE id=1");$expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$transport->fail=false;
 $pdo->exec("CREATE TRIGGER reject_delivery_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic post-send failure'");
 $key=bin2hex(random_bytes(16));$count=count($transport->messages);
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain','Post-send audit failure lost ambiguous state');
 repairAssert(count($transport->messages)===$count+1,'Accepted message was not attempted exactly once');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM leads WHERE tenant_id=$w AND offer_id=1 AND source='tenant_offer_delivery'")->fetchColumn()===0&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_sent_notifications WHERE tenant_id=$w AND offer_id=1")->fetchColumn()===0,'Failed finalization left follow-up rows');
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain'&&count($transport->messages)===$count+1,'Post-send failure caused resend');
 $delivery=(int)$pdo->query('SELECT id FROM tenant_offer_deliveries ORDER BY id DESC LIMIT 1')->fetchColumn();$reconcileKey=bin2hex(random_bytes(16));$filesBefore=$fileCount();
 try{$send->reconcile(1,$w,1,$delivery,'confirmed_sent','Transportannahme extern belegt.',$reconcileKey);throw new RuntimeException('Reconciliation audit failure did not roll back');}catch(PDOException){}
 repairAssert($pdo->query('SELECT status FROM tenant_offer_deliveries WHERE id='.$delivery)->fetchColumn()==='uncertain','Failed reconciliation changed delivery');
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='approved','Failed reconciliation changed offer');
 repairAssert($fileCount()===$filesBefore,'Failed reconciliation left archive file');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM leads WHERE tenant_id=$w AND offer_id=1 AND source='tenant_offer_delivery'")->fetchColumn()===0&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_sent_notifications WHERE tenant_id=$w AND offer_id=1")->fetchColumn()===0,'Failed reconciliation left follow-up rows');
 $pdo->exec('DROP TRIGGER reject_delivery_audit');
 $archivesBefore=(int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn();
 repairAssert($send->reconcile(1,$w,1,$delivery,'confirmed_sent','Transportannahme extern belegt.',$reconcileKey)==='sent','Confirmed sent reconciliation failed');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM leads WHERE tenant_id=$w AND offer_id=1 AND source='tenant_offer_delivery'")->fetchColumn()===1&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_sent_notifications WHERE tenant_id=$w AND offer_id=1")->fetchColumn()===1,'Confirmed sent reconciliation missed follow-ups');
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='sent','Confirmed sent reconciliation did not close offer');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn()===$archivesBefore+1,'Confirmed sent reconciliation archive missing');
 repairAssert($send->reconcile(1,$w,1,$delivery,'confirmed_sent','Transportannahme extern belegt.',$reconcileKey)==='sent','Confirmed sent reconciliation replay failed');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn()===$archivesBefore+1,'Reconciliation replay duplicated archive');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM leads WHERE tenant_id=$w AND offer_id=1 AND source='tenant_offer_delivery'")->fetchColumn()===1&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_sent_notifications WHERE tenant_id=$w AND offer_id=1")->fetchColumn()===1,'Reconciliation replay duplicated follow-ups');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='pdf.send.reconcile'")->fetchColumn()===2,'Reconciliation audit count mismatch');
 $_ENV['APP_ENV']='local';$pdo->exec("UPDATE users SET email=CASE id WHEN 1 THEN 'sender@example.invalid' WHEN 2 THEN 'colleague@example.invalid' ELSE 'foreign@example.invalid' END");$pdo->exec("INSERT IGNORE INTO tenant_user_roles VALUES(2,$w,1)");$pdo->exec("INSERT IGNORE INTO tenant_offer_assignments VALUES($w,1,2)");
 $internalPdf=static fn(int $actor,int $tenant,int $offer):array=>['binary'=>$binary,'filename'=>'internal-offer.pdf','content_hash'=>(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($tenant,$offer)];$internal=new App\Tenancy\TenantOfferInternalDelivery($pdo,$root,$transport,$internalPdf);
 $recipientIds=array_column($internal->recipients(1,$w,1),'id');repairAssert(in_array(2,$recipientIds,true)&&!in_array(3,$recipientIds,true),'Internal recipients crossed tenant or object boundary');
 $expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$request=bin2hex(random_bytes(16));$bodyMarker='Internal body '.bin2hex(random_bytes(6));$count=count($transport->messages);
 $fails(fn()=>$internal->send(1,$g,1,2,$expected,$request,'Internal review',$bodyMarker));repairAssert(count($transport->messages)===$count,'Foreign tenant reached internal transport');
 $disabled=$settings;$disabled['transport']='disabled';$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($disabled),$w]);$fails(fn()=>$internal->send(1,$w,1,2,$expected,$request,'Internal review',$bodyMarker));repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_internal_deliveries')->fetchColumn()===0,'Disabled tenant mail created internal delivery');$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($settings),$w]);
 repairAssert($internal->send(1,$w,1,2,$expected,$request,'Internal review',$bodyMarker)==='sent','Internal delivery failed');$sent=$transport->messages[$count];repairAssert(count($transport->messages)===$count+1&&$sent->to==='colleague@example.invalid'&&$sent->fromEmail==='tenant@example.invalid'&&$sent->attachments[0]['content']===$binary&&str_contains($sent->body,'/system/offers/show?id=1&tenant='.$w),'Internal delivery envelope, PDF or secure system link mismatch');
 $stored=$pdo->query('SELECT * FROM tenant_offer_internal_deliveries ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);repairAssert(!str_contains(json_encode($stored,JSON_THROW_ON_ERROR),$bodyMarker)&&$stored['document_sha256']===hash('sha256',$binary),'Internal body persisted or PDF hash missing');
 repairAssert($internal->send(1,$w,1,2,$expected,$request,'Internal review',$bodyMarker)==='sent'&&count($transport->messages)===$count+1,'Internal replay resent message');try{$internal->send(1,$w,1,2,$expected,$request,'Changed review',$bodyMarker);throw new RuntimeException('Changed internal replay accepted');}catch(App\Tenancy\PermissionConflict){}
 $transport->fail=true;$uncertainRequest=bin2hex(random_bytes(16));$count=count($transport->messages);repairAssert($internal->send(1,$w,1,2,$expected,$uncertainRequest,'Internal ambiguity','Please review.')==='uncertain','Ambiguous internal delivery not recorded');repairAssert($internal->send(1,$w,1,2,$expected,$uncertainRequest,'Internal ambiguity','Please review.')==='uncertain'&&count($transport->messages)===$count+1,'Ambiguous internal delivery retried');
 try{$internal->send(1,$w,1,2,$expected,bin2hex(random_bytes(16)),'Second internal attempt','Please review.');throw new RuntimeException('Unresolved internal delivery bypassed');}catch(App\Tenancy\PermissionConflict){}
 $internalDelivery=(int)$pdo->query("SELECT id FROM tenant_offer_internal_deliveries WHERE status='uncertain' ORDER BY id DESC LIMIT 1")->fetchColumn();$internalReconcile=bin2hex(random_bytes(16));$fails(fn()=>$internal->reconcile(1,$g,1,$internalDelivery,'confirmed_failed','Foreign tenant must fail',$internalReconcile));
 $pdo->prepare("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND tenant_id=? AND scope_code='offers.delivery.reconcile'")->execute([$w]);$fails(fn()=>$internal->reconcile(1,$w,1,$internalDelivery,'confirmed_failed','Permission must fail',$internalReconcile));$pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(?,?,'offers.delivery.reconcile',3)")->execute([1,$w]);
 repairAssert($internal->reconcile(1,$w,1,$internalDelivery,'confirmed_failed','Extern geprüft: nicht angenommen.',$internalReconcile)==='failed','Internal reconciliation failed');repairAssert($internal->reconcile(1,$w,1,$internalDelivery,'confirmed_failed','Extern geprüft: nicht angenommen.',$internalReconcile)==='failed','Internal reconciliation replay failed');$transport->fail=false;
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='internal.send.delivery'")->fetchColumn()===1&&(int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE action_code='internal.send.reconcile'")->fetchColumn()===1,'Internal delivery audit incomplete');
 require __DIR__.'/tenant_offer_public_link_cases.php';
 echo "Operational approval/delivery: immutable requested and approved bytes, durable approval/sales notifications, tenant lead follow-up, business drift, atomic archive rollback, rights recheck, own sender, accepted customer/internal delivery, replay, ambiguous-send suppression and evidenced reconciliation passed.\n";
 require __DIR__.'/tenant_offer_sysadmin_workflow_cases.php';
require __DIR__.'/tenant_offer_no_approval_cases.php';
 require __DIR__.'/tenant_offer_contact_notification_cases.php';
 require __DIR__.'/tenant_offer_approval_state_cases.php';
 require __DIR__.'/tenant_offer_approval_page_workflow_cases.php';
 require __DIR__.'/tenant_offer_approver_identity_cases.php';
 require __DIR__.'/tenant_offer_legacy_delivery_cases.php';
 require __DIR__.'/tenant_offer_legacy_pending_cases.php';
 if(defined('TENANT_OFFER_PERSONAL_SENDER_TEST'))require __DIR__.'/tenant_offer_personal_sender_cases.php';
}finally{
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($iterator as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
