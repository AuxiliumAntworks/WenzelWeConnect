<?php
// Guarded disposable MariaDB fixture, in-memory transport; never contacts a mail server.
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-delivery.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-delivery-reconciliation.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-internal-deliveries.sql')) as $sql)$pdo->exec($sql);
$pdo->prepare("INSERT INTO tenant_user_permission_overrides(user_id,tenant_id,scope_code,access_level) VALUES(?,?,'offers.delivery.reconcile',3)")->execute([1,$w]);
$pdo->exec('ALTER TABLE offer_documents MODIFY id INT NOT NULL AUTO_INCREMENT,ADD mime_type VARCHAR(100),ADD created_by INT,ADD created_at DATETIME');
$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INT PRIMARY KEY,values_json LONGTEXT,smtp_password_encrypted TEXT)');
$settings=App\Tenancy\TenantMailCatalog::defaults();$settings['transport']='php_mail';$settings['from_email']='tenant@example.invalid';$settings['from_name']='Synthetic tenant';
$pdo->prepare('INSERT INTO tenant_mail_settings VALUES(?,?,NULL)')->execute([$w,json_encode($settings)]);
$pdo->exec("DELETE FROM tenant_user_action_overrides WHERE user_id=1 AND action_code='action.offers.pdf.open'");
$root=sys_get_temp_dir().'/tenant-delivery-'.bin2hex(random_bytes(8));mkdir($root,0700);
$binary="%PDF-1.7\nsynthetic immutable workflow fixture\n%%EOF\n";
$pdf=static fn()=>['binary'=>$binary,'content_hash'=>(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1)];
$flow=new App\Tenancy\TenantOfferApprovalWorkflow($pdo,$root,$pdf);
$run=static function(string $action,array $input=[])use($flow,$approval,$w):string{return $flow->execute(1,$w,1,$action,$approval->version(1,$w,1,$action),bin2hex(random_bytes(16)),$input);};
$transport=new class implements App\Services\MailTransport {
 public array $messages=[];public bool $fail=false;
 public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;if($this->fail)throw new RuntimeException('Synthetic transport ambiguity');return true;}
};
try{
 $pdo->exec("UPDATE offers SET status='review',approval_status='rejected',sent_at=NULL WHERE id=1");
 repairAssert($run('request',['approver_contact_ids'=>[11]])==='requested','Operational request failed');
 $requestDoc=(int)$pdo->query('SELECT document_id FROM tenant_offer_approval_documents WHERE offer_id=1')->fetchColumn();
 repairAssert($requestDoc>0,'Request PDF missing');
 $pdo->exec("UPDATE offers SET title='Changed after request' WHERE id=1");
 try{$run('approve');throw new RuntimeException('Changed business data approved');}catch(App\Tenancy\PermissionConflict){}
 $pdo->exec("UPDATE offers SET status='review',approval_status='rejected' WHERE id=1");
 $run('request',['approver_contact_ids'=>[11]]);
 $pdo->exec("CREATE TRIGGER reject_operational_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='rollback archive and approval'");
 $fileCount=static fn()=>iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)));
 $filesBefore=$fileCount();
 $before=(int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn();
 try{$run('approve');throw new RuntimeException('Audit trigger did not fail');}catch(PDOException){}
 repairAssert($fileCount()===$filesBefore,'Rollback left unreferenced archive file');
 repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn()===$before,'Rollback left archive row');
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='approval_pending','Rollback left approval');
 $pdo->exec('DROP TRIGGER reject_operational_audit');
 repairAssert($run('approve')==='approved','Operational approve failed');
 $send=new App\Tenancy\TenantOfferDelivery($pdo,$root,$transport);
 $expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$key=bin2hex(random_bytes(16));$mail=['to'=>'customer@example.invalid','subject'=>'Synthetic offer','body'=>'Attached approved PDF'];
 $fails(fn()=>$send->send(1,$g,1,$expected,$key,$mail));
 repairAssert(count($transport->messages)===0,'Foreign tenant contacted transport');
 $disabled=$settings;$disabled['transport']='disabled';
 $pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($disabled),$w]);
 $fails(fn()=>$send->send(1,$w,1,$expected,$key,$mail));
 repairAssert(count($transport->messages)===0&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_deliveries')->fetchColumn()===0,'Disabled tenant mail created a delivery attempt');
 $pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($settings),$w]);
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='sent','Send failed');
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='sent'&&count($transport->messages)===1,'Replay resent mail');
 repairAssert($transport->messages[0]->fromEmail==='tenant@example.invalid','Wrong tenant sender');
 repairAssert($transport->messages[0]->attachments[0]['content']===$binary,'Sent PDF differs from approved snapshot');
 try{$send->send(1,$w,1,$expected,bin2hex(random_bytes(16)),$mail);throw new RuntimeException('Stale new request resent');}catch(App\Tenancy\PermissionConflict){}
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='sent','Accepted transport not recorded');
 $resendVersion=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);
 repairAssert($send->send(1,$w,1,$resendVersion,bin2hex(random_bytes(16)),$mail)==='sent'&&count($transport->messages)===2,'Explicit resend with fresh form denied');
 // Reset this disposable fixture to exercise ambiguous delivery; no production recovery path is bypassed.
 $pdo->exec('DELETE FROM tenant_offer_deliveries');$pdo->exec("UPDATE offers SET status='approved',sent_at=NULL WHERE id=1");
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
 $pdo->exec('DELETE FROM tenant_offer_deliveries');$pdo->exec("UPDATE offers SET status='approved',sent_at=NULL WHERE id=1");$expected=(new App\Tenancy\TenantOfferContentSnapshot($pdo))->fingerprint($w,1);$transport->fail=false;
 $pdo->exec("CREATE TRIGGER reject_delivery_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic post-send failure'");
 $key=bin2hex(random_bytes(16));$count=count($transport->messages);
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain','Post-send audit failure lost ambiguous state');
 repairAssert(count($transport->messages)===$count+1,'Accepted message was not attempted exactly once');
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain'&&count($transport->messages)===$count+1,'Post-send failure caused resend');
 $delivery=(int)$pdo->query('SELECT id FROM tenant_offer_deliveries ORDER BY id DESC LIMIT 1')->fetchColumn();$reconcileKey=bin2hex(random_bytes(16));$filesBefore=$fileCount();
 try{$send->reconcile(1,$w,1,$delivery,'confirmed_sent','Transportannahme extern belegt.',$reconcileKey);throw new RuntimeException('Reconciliation audit failure did not roll back');}catch(PDOException){}
 repairAssert($pdo->query('SELECT status FROM tenant_offer_deliveries WHERE id='.$delivery)->fetchColumn()==='uncertain','Failed reconciliation changed delivery');
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='approved','Failed reconciliation changed offer');
 repairAssert($fileCount()===$filesBefore,'Failed reconciliation left archive file');
 $pdo->exec('DROP TRIGGER reject_delivery_audit');
 $archivesBefore=(int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn();
 repairAssert($send->reconcile(1,$w,1,$delivery,'confirmed_sent','Transportannahme extern belegt.',$reconcileKey)==='sent','Confirmed sent reconciliation failed');
 repairAssert($pdo->query('SELECT status FROM offers WHERE id=1')->fetchColumn()==='sent','Confirmed sent reconciliation did not close offer');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn()===$archivesBefore+1,'Confirmed sent reconciliation archive missing');
 repairAssert($send->reconcile(1,$w,1,$delivery,'confirmed_sent','Transportannahme extern belegt.',$reconcileKey)==='sent','Confirmed sent reconciliation replay failed');
 repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=1 AND archive_event='sent'")->fetchColumn()===$archivesBefore+1,'Reconciliation replay duplicated archive');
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
 echo "Operational approval/delivery: immutable requested and approved bytes, business drift, atomic archive rollback, own sender, accepted customer/internal delivery, replay, ambiguous-send suppression and evidenced reconciliation passed.\n";
}finally{
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($iterator as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
