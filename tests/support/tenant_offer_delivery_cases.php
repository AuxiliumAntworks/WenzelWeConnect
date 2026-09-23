<?php
// Guarded disposable MariaDB fixture, in-memory transport; never contacts a mail server.
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/tools/local-test/tenant-offer-delivery.sql')) as $sql)$pdo->exec($sql);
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
 // Accepted message followed by a failed audit commit must never be sent again.
 $pdo->exec('DELETE FROM tenant_offer_deliveries');$transport->fail=false;
 $pdo->exec("CREATE TRIGGER reject_delivery_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic post-send failure'");
 $key=bin2hex(random_bytes(16));$count=count($transport->messages);
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain','Post-send audit failure lost ambiguous state');
 repairAssert(count($transport->messages)===$count+1,'Accepted message was not attempted exactly once');
 repairAssert($send->send(1,$w,1,$expected,$key,$mail)==='uncertain'&&count($transport->messages)===$count+1,'Post-send failure caused resend');
 $pdo->exec('DROP TRIGGER reject_delivery_audit');
 echo "Operational approval/delivery: immutable requested and approved bytes, business drift, atomic archive rollback, own sender, accepted delivery, replay and ambiguous-send suppression passed.\n";
}finally{
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
 foreach($iterator as $file){if($file->isDir())rmdir($file->getPathname());else unlink($file->getPathname());}rmdir($root);
}
