<?php
if(!$pdo->query("SHOW TABLES LIKE 'tenant_mail_settings'")->fetchColumn())$pdo->exec('CREATE TABLE tenant_mail_settings(tenant_id INT UNSIGNED PRIMARY KEY,values_json LONGTEXT NOT NULL,smtp_password_encrypted TEXT NULL)');
$mailSettings=App\Tenancy\TenantMailCatalog::defaults();$mailSettings['transport']='php_mail';$mailSettings['from_email']='tender-tenant@example.invalid';$mailSettings['from_name']='Synthetic tender tenant';
$pdo->prepare('INSERT INTO tenant_mail_settings(tenant_id,values_json,smtp_password_encrypted) VALUES(?,?,NULL)')->execute([$w,json_encode($mailSettings,JSON_THROW_ON_ERROR)]);
$transport=new class implements App\Services\MailTransport {public array $messages=[];public bool $fail=false;public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;if($this->fail)throw new RuntimeException('Synthetic ambiguous mail transport');return true;}};
$delivery=new App\Tenancy\TenantTenderDelivery($pdo,$root,$transport);
$createApprovedTender=static function(string $suffix)use($service,$docs,$approval,$data,$w):array{
 $input=$data;$input['title']='Synthetic delivery '.$suffix;
 $id=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$input);$version=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$id));
 $docs->store(1,$w,$id,$version,bin2hex(random_bytes(16)),$suffix.'.txt','final','Approved delivery '.$suffix);
 $round=$approval->request(1,$w,$id,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'any',[1]);
 repairAssert($approval->decide(1,$w,$id,$round,$approval->version(1,$w,$id),bin2hex(random_bytes(16)),'approved','')==='approved','Delivery approval failed');
 return [$id,$round];
};
[$deliveryTender,$deliveryRound]=$createApprovedTender('sent');
repairAssert(!$delivery->allowed(1,$w,$deliveryTender)&&!$delivery->allowed(1,$w,$deliveryTender,'tenders.delivery.reconcile'),'Delivery permissions automatically granted');
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.delivery',3)");repairAssert($delivery->allowed(1,$w,$deliveryTender),'Explicit delivery permission ineffective');
$deliveryExpected=$approval->version(1,$w,$deliveryTender);$deliveryKey=bin2hex(random_bytes(16));
$blocked(fn()=>$delivery->send(1,$g,$deliveryTender,$deliveryRound,$deliveryExpected,$deliveryKey,1,'Synthetic tender','Approved package',[]),'Delivery crossed tenant');
$blocked(fn()=>$delivery->send(1,$w,$deliveryTender,$deliveryRound,$deliveryExpected,bin2hex(random_bytes(16)),2,'Synthetic tender','Approved package',[]),'Foreign company contact accepted');
$blocked(fn()=>$delivery->send(1,$w,$deliveryTender,$deliveryRound,$deliveryExpected,bin2hex(random_bytes(16)),3,'Synthetic tender','Approved package',[]),'Inactive recipient accepted');
$disabled=$mailSettings;$disabled['transport']='disabled';$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($disabled,JSON_THROW_ON_ERROR),$w]);
$blocked(fn()=>$delivery->send(1,$w,$deliveryTender,$deliveryRound,$deliveryExpected,$deliveryKey,1,'Synthetic tender','Approved package',[]),'Disabled tenant mail accepted');repairAssert(count($transport->messages)===0&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_deliveries')->fetchColumn()===0,'Disabled tenant mail created attempt');
$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($mailSettings,JSON_THROW_ON_ERROR),$w]);
$pdo->exec("CREATE TRIGGER reject_tender_delivery BEFORE INSERT ON tenant_tender_deliveries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic delivery failure'");
try{$delivery->send(1,$w,$deliveryTender,$deliveryRound,$deliveryExpected,$deliveryKey,1,'Synthetic tender','Approved package',[]);throw new RuntimeException('Delivery attempt rollback ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_tender_delivery');repairAssert(count($transport->messages)===0&&(int)$pdo->query('SELECT COUNT(*) FROM tenant_tender_deliveries')->fetchColumn()===0,'Failed attempt contacted transport or persisted');
repairAssert($delivery->send(1,$w,$deliveryTender,$deliveryRound,$deliveryExpected,$deliveryKey,1,'Synthetic tender','Approved package',[])==='sent','Confirmed tender delivery failed');
repairAssert($delivery->send(1,$w,$deliveryTender,$deliveryRound,$deliveryExpected,$deliveryKey,1,'Synthetic tender','Approved package',[])==='sent'&&count($transport->messages)===1,'Delivery replay resent message');
$blocked(fn()=>$delivery->send(1,$w,$deliveryTender,$deliveryRound,$deliveryExpected,$deliveryKey,1,'Changed subject','Approved package',[]),'Changed delivery replay accepted');
$sentRecord=(new App\Tenancy\TenantTenderSubmission($pdo,$root))->current(1,$w,$deliveryTender);repairAssert($sentRecord&&$sentRecord['channel']==='email'&&$sentRecord['destination']==='person@example.invalid'&&str_contains($sentRecord['external_reference'],'E-Mail-Versand'),'Confirmed transport did not create submission proof');
repairAssert($service->find(1,$w,$deliveryTender)['status_code']==='submitted'&&$transport->messages[0]->fromEmail==='tender-tenant@example.invalid'&&$transport->messages[0]->attachments===[],'Delivery sender, package or status invalid');
$deliveryHistory=$delivery->history(1,$w,$deliveryTender);repairAssert(count($deliveryHistory)===1&&$deliveryHistory[0]['status']==='sent'&&(int)$deliveryHistory[0]['submission_id']===(int)$sentRecord['id'],'Delivery history incomplete');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.delivery',0)");repairAssert(!$delivery->allowed(1,$w,$deliveryTender)&&count($delivery->history(1,$w,$deliveryTender))===1,'Delivery history required send right');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.delivery'");
[$uncertainTender,$uncertainRound]=$createApprovedTender('uncertain');$uncertainExpected=$approval->version(1,$w,$uncertainTender);$uncertainKey=bin2hex(random_bytes(16));$transport->fail=true;$before=count($transport->messages);
repairAssert($delivery->send(1,$w,$uncertainTender,$uncertainRound,$uncertainExpected,$uncertainKey,1,'Uncertain tender','Approved package',[])==='uncertain','Ambiguous transport not retained');
repairAssert($delivery->send(1,$w,$uncertainTender,$uncertainRound,$uncertainExpected,$uncertainKey,1,'Uncertain tender','Approved package',[])==='uncertain'&&count($transport->messages)===$before+1,'Ambiguous replay resent message');
$blocked(fn()=>$delivery->send(1,$w,$uncertainTender,$uncertainRound,$uncertainExpected,bin2hex(random_bytes(16)),1,'Uncertain tender','Approved package',[]),'New request bypassed unresolved delivery');
$uncertainId=(int)$pdo->query('SELECT id FROM tenant_tender_deliveries WHERE tender_id='.$uncertainTender)->fetchColumn();repairAssert($service->find(1,$w,$uncertainTender)['status_code']==='approval'&&(new App\Tenancy\TenantTenderSubmission($pdo,$root))->current(1,$w,$uncertainTender)===null,'Ambiguous delivery created submission');
$blocked(fn()=>$delivery->reconcile(1,$w,$uncertainTender,$uncertainId,'confirmed_sent','Checked customer receipt',bin2hex(random_bytes(16))),'Reconciliation permission automatically granted');
$pdo->exec("INSERT INTO tenant_role_permissions VALUES($w,1,'tenders.delivery.reconcile',3)");repairAssert($delivery->allowed(1,$w,$uncertainTender,'tenders.delivery.reconcile'),'Explicit reconciliation permission ineffective');
try{$delivery->reconcile(1,$w,$uncertainTender,$uncertainId,'confirmed_sent','',bin2hex(random_bytes(16)));throw new RuntimeException('Empty reconciliation reason accepted');}catch(InvalidArgumentException){}
$reconcileKey=bin2hex(random_bytes(16));$pdo->exec("CREATE TRIGGER reject_reconciled_submission BEFORE INSERT ON tenant_tender_submissions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic reconciliation rollback'");
try{$delivery->reconcile(1,$w,$uncertainTender,$uncertainId,'confirmed_sent','Checked customer receipt',$reconcileKey);throw new RuntimeException('Reconciliation rollback ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_reconciled_submission');repairAssert($delivery->history(1,$w,$uncertainTender)[0]['status']==='uncertain'&&$service->find(1,$w,$uncertainTender)['status_code']==='approval','Failed reconciliation changed state');
repairAssert($delivery->reconcile(1,$w,$uncertainTender,$uncertainId,'confirmed_sent','Checked customer receipt',$reconcileKey)==='sent','Confirmed-sent reconciliation failed');
repairAssert($delivery->reconcile(1,$w,$uncertainTender,$uncertainId,'confirmed_sent','Checked customer receipt',$reconcileKey)==='sent','Reconciliation replay failed');
$blocked(fn()=>$delivery->reconcile(1,$w,$uncertainTender,$uncertainId,'confirmed_failed','Different resolution',$reconcileKey),'Changed reconciliation replay accepted');
repairAssert($service->find(1,$w,$uncertainTender)['status_code']==='submitted'&&(new App\Tenancy\TenantTenderSubmission($pdo,$root))->current(1,$w,$uncertainTender)!==null,'Confirmed-sent reconciliation lacks submission');
[$failedTender,$failedRound]=$createApprovedTender('failed');$failedExpected=$approval->version(1,$w,$failedTender);$failedKey=bin2hex(random_bytes(16));
repairAssert($delivery->send(1,$w,$failedTender,$failedRound,$failedExpected,$failedKey,1,'Failed tender','Approved package',[])==='uncertain','Second ambiguity missing');$failedId=(int)$pdo->query('SELECT id FROM tenant_tender_deliveries WHERE tender_id='.$failedTender)->fetchColumn();
repairAssert($delivery->reconcile(1,$w,$failedTender,$failedId,'confirmed_failed','Mail server log confirms rejection',bin2hex(random_bytes(16)))==='failed'&&$service->find(1,$w,$failedTender)['status_code']==='approval','Confirmed-failed reconciliation changed tender');
$transport->fail=false;repairAssert($delivery->send(1,$w,$failedTender,$failedRound,$approval->version(1,$w,$failedTender),bin2hex(random_bytes(16)),1,'Replacement tender','Approved package',[])==='sent','Fresh send after confirmed failure blocked');
$pdo->exec("INSERT INTO tenant_user_permission_overrides VALUES(1,$w,'tenders.documents',0)");$blocked(fn()=>$delivery->history(1,$w,$deliveryTender),'Delivery history ignored revoked document access');$pdo->exec("DELETE FROM tenant_user_permission_overrides WHERE user_id=1 AND scope_code='tenders.documents'");
echo "Tender mail delivery: message without attachments, tenant sender/contact, durable attempt, automatic submission, replay, ambiguity block, explicit sent/failed reconciliation and fresh retry passed.\n";
require __DIR__.'/tenant_tender_graph_delivery_cases.php';

[$messageTender,$messageRound]=$createApprovedTender('message');
$messageBody=json_encode(['blocks'=>[['type'=>'paragraph','data'=>['text'=>'<b>{tender.title}</b> / {contact.email} / {customer.name} / {documents.count}']]]],JSON_THROW_ON_ERROR);
$before=count($transport->messages);
repairAssert($delivery->send(1,$w,$messageTender,$messageRound,$approval->version(1,$w,$messageTender),bin2hex(random_bytes(16)),1,'{{tender.title}}',$messageBody,[])==='sent','Editor message failed');
$message=$transport->messages[$before];
repairAssert(str_contains($message->body,'max-width:760px;width:100%;background:#ffffff')&&substr_count($message->body,'<h1 ')===1&&str_contains($message->body,'Wenzel Logistics'),'Customer transport did not receive the shared standard mail design');
repairAssert($message->html&&str_contains($message->body,'<b>Synthetic delivery message</b>')&&str_contains($message->body,'person@example.invalid')&&!str_contains($message->body,'"blocks"')&&!str_contains($message->body,'{contact.'),'Editor formatting/variables not delivered');
repairAssert($message->subject==='Synthetic delivery message'&&$delivery->history(1,$w,$messageTender)[0]['subject']===$message->subject,'Resolved subject missing in history');
echo "Tender submission editor delivery and resolved history passed.\n";
require __DIR__.'/tenant_tender_delivery_preview_cases.php';
