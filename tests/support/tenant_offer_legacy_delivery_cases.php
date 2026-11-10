<?php
// Synthetic historical offer; real transactional package/outbox/archive services, no mail server.
(static function() use($pdo,$w,$g,$root,$salesTransport): void {
    $offer=9201;
    $row=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    $row['id']=$offer; $row['offer_number']='LEGACY-TRANSITION'; $row['title']='Historical approved';
    $row['status']='approved'; $row['approval_status']='approved'; $row['hidden_at']=null; $row['sent_at']=null;
    $fields=array_keys($row);
    $pdo->prepare('INSERT INTO offers (`'.implode('`,`',$fields).'`) VALUES ('.implode(',',array_fill(0,count($fields),'?')).')')->execute(array_values($row));
    $pdo->exec("INSERT INTO tenant_offer_creators VALUES($w,$offer,1); INSERT INTO user_roles VALUES(3,90)");
    $snapshots=new App\Tenancy\TenantOfferContentSnapshot($pdo);
    $originalOffer=$pdo->query('SELECT * FROM offers WHERE id='.$offer)->fetch();
    $historical='%PDF-1.7 Historical archive, not proof of current content';
    $writer=new App\Tenancy\TenantOfferArchiveWriter($pdo,$root);
    $pdo->beginTransaction();
    try { $oldDoc=$writer->append(3,$w,$offer,'approved',$historical); $pdo->commit(); $writer->committed(); }
    catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack();$writer->rollback();throw $e; }
    $oldRow=$pdo->query('SELECT * FROM offer_documents WHERE id='.$oldDoc)->fetch();
    $transition=new App\Tenancy\TenantOfferLegacyApprovalTransition($pdo);
    $renderCount=0;
    $render=static function(int $actor,int $tenant,int $id,string $action) use(&$renderCount,$snapshots): array {
        return ['binary'=>'%PDF-1.7 Current historical offer '.(++$renderCount),'content_hash'=>$snapshots->fingerprint($tenant,$id)];
    };
    $packages=new App\Tenancy\TenantOfferCustomerPackage($pdo,$root,$render);
    $transport=new class implements App\Services\MailTransport {
        public array $messages=[];
        public function send(App\Services\MailMessage $message):bool{$this->messages[]=$message;return true;}
    };
    $delivery=new App\Tenancy\TenantOfferDelivery($pdo,$root,$transport,new App\Tenancy\TenantOfferSentNotification($pdo,$salesTransport),packages:$packages);
    $mail=['to'=>'legacy@example.invalid','subject'=>'Synthetic legacy','body'=>'Captured transport only'];
    $deny=static function(callable $call):void {
        try{$call();}catch(DomainException|App\Tenancy\PermissionConflict){return;}
        throw new RuntimeException('Historical delivery expected to fail');
    };
    $send=static fn(string $key,string $expected)=>$delivery->send(1,$w,$offer,$expected,$key,$mail);
    $expected=$snapshots->fingerprint($w,$offer);
    $deny(fn()=>$send(bin2hex(random_bytes(16)),$expected));
    repairAssert(!$transport->messages&&$renderCount===0,'Missing binding silently adopted old approval');
    $preview=$transition->preview(3,$w,$offer);
    $transition->register(3,$w,$offer,$preview['expected'],bin2hex(random_bytes(16)));
    repairAssert($pdo->query('SELECT * FROM offers WHERE id='.$offer)->fetch()===$originalOffer,'Registration changed historical offer');
    $deny(fn()=>$packages->prepare(1,$g,$offer,'pdf.send'));
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");
    $deny(fn()=>$packages->prepare(1,$w,$offer,'pdf.send'));
    $pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $key=bin2hex(random_bytes(16));
    repairAssert($send($key,$expected)==='sent','Historical approved delivery failed');
    repairAssert(count($transport->messages)===1&&$transport->messages[0]->attachments[0]['content']==='%PDF-1.7 Current historical offer 1','Historical delivery reused old archive');
    repairAssert($transport->messages[0]->attachments[0]['name']==='ANGEBOT-LEGACY-TRANSITION.pdf','Historical current-PDF attachment lost offer number');
    repairAssert($send($key,$expected)==='sent'&&count($transport->messages)===1,'Historical delivery replay resent');
    $preparedBefore=(int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=$offer AND archive_event='prepared'")->fetchColumn();
    $fresh=$snapshots->fingerprint($w,$offer);
    repairAssert($send(bin2hex(random_bytes(16)),$fresh)==='sent'&&count($transport->messages)===2,'Historical resend failed');
    repairAssert($transport->messages[1]->attachments[0]['content']!==$transport->messages[0]->attachments[0]['content'],'Historical resend froze previous generated PDF');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=$offer AND archive_event='prepared'")->fetchColumn()===$preparedBefore+1,'Resend did not archive separate prepared package');
    repairAssert($pdo->query('SELECT * FROM offer_documents WHERE id='.$oldDoc)->fetch()===$oldRow,'Historical archive metadata changed');
    $pdo->beginTransaction();try{repairAssert((new App\Tenancy\TenantOfferArchive($pdo,$root))->forWorkflow(1,$w,$offer,$oldDoc,'pdf.open')===$historical,'Historical PDF bytes changed');}finally{$pdo->rollBack();}
    $current=$pdo->query('SELECT * FROM offers WHERE id='.$offer)->fetch();
    foreach($originalOffer as $name=>$value)if(str_starts_with($name,'approval_'))repairAssert($current[$name]===$value,'Historical decision changed: '.$name);
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_offer_workflow_audit WHERE offer_id=$offer AND action_code LIKE 'approval.%'")->fetchColumn()===0,'Transition fabricated new approval');

    $binding=$pdo->query("SELECT * FROM tenant_offer_approval_documents WHERE offer_id=$offer")->fetch();
    $bound=(int)$binding['document_id'];
    $pdo->exec("UPDATE offer_documents SET archive_event='approved' WHERE id=$bound");
    $deny(fn()=>$send(bin2hex(random_bytes(16)),$snapshots->fingerprint($w,$offer)));
    $pdo->exec("UPDATE offer_documents SET archive_event='prepared' WHERE id=$bound");
    $storedSha=$pdo->query('SELECT sha256 FROM offer_documents WHERE id='.$bound)->fetchColumn();
    $pdo->exec("UPDATE offer_documents SET sha256=REPEAT('0',64) WHERE id=$bound");
    $deny(fn()=>$send(bin2hex(random_bytes(16)),$snapshots->fingerprint($w,$offer)));
    $pdo->prepare('UPDATE offer_documents SET sha256=? WHERE id=?')->execute([$storedSha,$bound]);
    $files=static fn():int=>iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)));
    $fileCountBefore=$files();$docCountBefore=(int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn();
    $pdo->exec("CREATE TRIGGER fail_legacy_attempt BEFORE INSERT ON tenant_offer_deliveries FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic legacy pre-send rollback'");
    try{$send(bin2hex(random_bytes(16)),$snapshots->fingerprint($w,$offer));throw new LogicException('Outbox failure ignored');}catch(PDOException){}
    $pdo->exec('DROP TRIGGER fail_legacy_attempt');
    repairAssert($files()===$fileCountBefore&&(int)$pdo->query('SELECT COUNT(*) FROM offer_documents')->fetchColumn()===$docCountBefore,'Failed legacy delivery left prepared archive');
    $currentPdf=static fn(int $a,int $t,int $o,string $action):array=>['binary'=>'%PDF-1.7 Current read '.$snapshots->capture($t,$o)['offer']['title'],'filename'=>'synthetic.pdf','content_hash'=>$snapshots->fingerprint($t,$o)];
    $pdfOutput=new App\Tenancy\TenantOfferPdfOutput($pdo,$root,$currentPdf);
    $docsBefore=(int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=$offer")->fetchColumn();
    repairAssert($pdfOutput->approved(1,$w,$offer)['binary']==='%PDF-1.7 Current read Historical approved','Historical PDF read returned an old archive');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=$offer")->fetchColumn()===$docsBefore,'PDF read wrote archive');
    repairAssert($pdfOutput->approved(3,$w,$offer)['binary']==='%PDF-1.7 Current read Historical approved','Global Sysadmin without membership cannot read historical PDF');
    $pdo->exec("UPDATE offers SET title='Content drift' WHERE id=$offer");
    $deny(fn()=>$send(bin2hex(random_bytes(16)),$snapshots->fingerprint($w,$offer)));
    $deny(fn()=>$pdfOutput->approved(1,$w,$offer));
    $pdo->exec("UPDATE offers SET title='Historical approved' WHERE id=$offer");
    $links=new App\Tenancy\TenantOfferPublicLink($pdo,$root,packages:$packages);
    $link=$links->create(1,$w,$offer,$snapshots->fingerprint($w,$offer),bin2hex(random_bytes(16)),21,14);
    repairAssert(str_starts_with($links->publicGrantAccess($link['id'],hash('sha256',$link['token']),'127.0.0.1:8088','127.0.0.1','Synthetic')['bytes'],'%PDF-1.7 Current historical offer '),'New historical customer link used old archive');
    $deniedPdf=new App\Tenancy\TenantOfferPdfOutput($pdo,$root,static function(int $a,int $t,int $o,string $action)use($pdo,$w,$offer,$currentPdf):array{
        $result=$currentPdf($a,$t,$o,$action);
        $pdo->prepare('DELETE FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code=?')->execute([$w,$offer,'legacy.approval.capture']);
        return $result;
    });
    $deny(fn()=>$deniedPdf->approved(1,$w,$offer));
    // A second approved legacy offer has no historical archive at all.
    $row['id']=9202;$row['offer_number']='LEGACY-NO-ARCHIVE';
    $pdo->prepare('INSERT INTO offers (`'.implode('`,`',$fields).'`) VALUES ('.implode(',',array_fill(0,count($fields),'?')).')')->execute(array_values($row));
    $pdo->exec("INSERT INTO tenant_offer_creators VALUES($w,9202,1)");
    $preview=$transition->preview(3,$w,9202);
    $transition->register(3,$w,9202,$preview['expected'],bin2hex(random_bytes(16)));
    repairAssert($delivery->send(1,$w,9202,$snapshots->fingerprint($w,9202),bin2hex(random_bytes(16)),$mail)==='sent','Approved legacy offer without archive could not send');
    repairAssert(count($transport->messages)===3,'Denied historical operation reached transport');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');
    echo "Historical approved delivery/PDF: explicit registration, fresh current bytes, replay, tenant/account checks, preserved old archives/decisions, binding integrity and render-time revocation passed.\n";
})();
