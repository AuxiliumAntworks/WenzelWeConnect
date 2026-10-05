<?php
// Historical rounds without a requested PDF. All data synthetic, all messages captured in memory.
(static function() use($pdo,$w,$g,$root):void {
    $pdo->exec('INSERT INTO user_roles VALUES(3,90)');
    $base=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();
    $originalContact=(int)$pdo->query('SELECT wenzel_contact_id FROM users WHERE id=1')->fetchColumn();
    $pdo->exec('UPDATE users SET wenzel_contact_id=11 WHERE id=1');
    $transition=new App\Tenancy\TenantOfferLegacyApprovalTransition($pdo);
    $snapshots=new App\Tenancy\TenantOfferContentSnapshot($pdo);
    $create=static function(int $id,string $mode,array $states,bool $capture=true) use($pdo,$w,$base,$transition):void {
        $row=$base;$row['id']=$id;$row['title']='Historical pending '.$id;$row['offer_number']='PENDING-'.$id;
        $row['status']='approval_pending';$row['approval_status']='requested';$row['approval_mode']=$mode;
        $row['approval_requested_at']='2026-09-01 10:00:00';$row['approval_requested_by']=1;
        $row['approval_decided_at']=null;$row['approval_decided_by']=null;$row['sent_at']=null;$row['hidden_at']=null;
        $pdo->prepare('INSERT INTO offers (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
        $pdo->exec("INSERT INTO tenant_offer_creators VALUES($w,$id,1)");
        foreach($states as $contact=>$status){
            $pdo->prepare('INSERT INTO offer_approvals(offer_id,approver_contact_id,status,comment,decided_by_user_id,decided_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$contact,$status,$status==='pending'?null:'Historical decision',$status==='pending'?null:2,$status==='pending'?null:'2026-09-02 10:00:00','2026-09-01 10:00:00','2026-09-02 10:00:00']);
        }
        if($capture){$p=$transition->preview(3,$w,$id);$transition->register(3,$w,$id,$p['expected'],bin2hex(random_bytes(16)));}
    };
    $mail=new class implements App\Services\MailTransport {public array $messages=[];public function send(App\Services\MailMessage $m):bool{$this->messages[]=$m;return true;}};
    $pdfCalls=0;$failPdf=false;$mutatePdf=null;
    $pdf=static function(int $actor,int $tenant,int $offer,string $action)use(&$pdfCalls,&$failPdf,&$mutatePdf,$snapshots):array {
        ++$pdfCalls;
        if($failPdf)throw new RuntimeException('Synthetic renderer failure');
        $result=['binary'=>'%PDF-1.7 Historical final decision '.$offer,'content_hash'=>$snapshots->fingerprint($tenant,$offer)];
        if($mutatePdf!==null)$mutatePdf();
        return $result;
    };
    $flow=new App\Tenancy\TenantOfferApprovalWorkflow($pdo,$root,$pdf,new App\Tenancy\TenantOfferApprovalNotification($pdo,$mail));
    $run=static fn(int $id,string $action,int $actor=1)=>$flow->execute($actor,$w,$id,$action,$snapshots->fingerprint($w,$id),bin2hex(random_bytes(16)),['approval_note'=>'Current actual decision']);
    $deny=static function(callable $f):void{try{$f();}catch(DomainException|App\Tenancy\PermissionConflict){return;}throw new RuntimeException('Pending transition denial expected');};
    // Preserve a captured historical partial round through the legacy email identity.
    $identityBefore=$pdo->query('SELECT email,username FROM users WHERE id=1')->fetch();
    $pdo->exec("UPDATE users SET wenzel_contact_id=NULL,email='review-11@example.invalid',username=NULL WHERE id=1");
    $create(9301,'all',[11=>'pending',12=>'approved']);
    $old=$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=9301 AND approver_contact_id=12')->fetch();
    repairAssert($run(9301,'approve')==='approved'&&$flow->archiveStatus()==='archived','All-mode historical final decision failed');
    repairAssert($pdo->query('SELECT * FROM offer_approvals WHERE offer_id=9301 AND approver_contact_id=12')->fetch()===$old,'Old partial approval was overwritten');
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_approval_documents WHERE offer_id=9301')->fetchColumn()===0,'Historical decision invented requested PDF binding');
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=9301 AND archive_event='approved'")->fetchColumn()===1,'Historical final archive missing');
    repairAssert($transition->allowsCurrentPdf(1,$w,9301,'pdf.open'),'Completed historical round cannot use existing current-PDF transition');
    $decisionRequest=$pdo->query("SELECT request_key FROM tenant_offer_workflow_audit WHERE offer_id=9301 AND action_code='approval.approve'")->fetchColumn();
    $archiver=new App\Tenancy\TenantOfferLegacyApprovalArchive($pdo,$root,$pdf);
    $archiver->capture(1,$w,9301,$snapshots->fingerprint($w,9301),$decisionRequest);
    repairAssert((int)$pdo->query("SELECT COUNT(*) FROM offer_documents WHERE offer_id=9301 AND archive_event='approved'")->fetchColumn()===1,'Archive replay created duplicate');
    $deny(fn()=>$archiver->capture(1,$w,9301,$snapshots->fingerprint($w,9301),bin2hex(random_bytes(16))));

    $pdo->prepare('UPDATE users SET email=?,username=?,wenzel_contact_id=11 WHERE id=1')->execute(array_values($identityBefore));
    $create(9302,'all',[11=>'pending',12=>'pending']);$n=$pdfCalls;$messages=count($mail->messages);
    $readPdf=new App\Tenancy\TenantOfferPdfOutput($pdo,$root,static fn(int $a,int $t,int $o,string $action):array=>['binary'=>'%PDF-1.7 Current pending read','content_hash'=>$snapshots->fingerprint($t,$o),'filename'=>'synthetic.pdf']);
    repairAssert($readPdf->approved(1,$w,9302)['binary']==='%PDF-1.7 Current pending read','Registered pending round cannot open current PDF');
    repairAssert($run(9302,'approve')==='partial'&&$pdfCalls===$n&&count($mail->messages)===$messages,'Partial approval generated PDF or notification');
    $partial=$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=9302 AND approver_contact_id=11')->fetch();
    $step=$pdo->query("SELECT id,after_values FROM tenant_offer_workflow_audit WHERE offer_id=9302 AND action_code='approval.approve'")->fetch();
    $tampered=json_decode($step['after_values'],true);$tampered['legacy_transition']['before']['content_hash']=str_repeat('0',64);
    $pdo->prepare('UPDATE tenant_offer_workflow_audit SET after_values=? WHERE id=?')->execute([json_encode($tampered),$step['id']]);$deny(fn()=>$run(9302,'approve',3));
    $pdo->prepare('UPDATE tenant_offer_workflow_audit SET after_values=? WHERE id=?')->execute([$step['after_values'],$step['id']]);
    repairAssert($run(9302,'approve',3)==='approved','Sysadmin could not complete captured partial round');
    repairAssert($pdo->query('SELECT * FROM offer_approvals WHERE offer_id=9302 AND approver_contact_id=11')->fetch()===$partial,'Sysadmin rewrote existing partial consent');

    $create(9303,'any',[11=>'pending',12=>'pending']);$n=$pdfCalls;
    repairAssert($run(9303,'reject')==='partial'&&$pdfCalls===$n,'Any-mode rejection not partial or required PDF');
    $pdo->exec('UPDATE users SET wenzel_contact_id=12 WHERE id=1');
    repairAssert($run(9303,'approve')==='approved','Any-mode continuation lost previous rejection');
    repairAssert($pdo->query('SELECT status FROM offer_approvals WHERE offer_id=9303 AND approver_contact_id=11')->fetchColumn()==='rejected','Any-mode continuation erased rejection');
    $pdo->exec('UPDATE users SET wenzel_contact_id=11 WHERE id=1');
    $create(9304,'all',[11=>'pending',12=>'approved']);$n=$pdfCalls;$messages=count($mail->messages);
    repairAssert($run(9304,'reject')==='rejected'&&$pdfCalls===$n&&count($mail->messages)===$messages,'Final rejection required PDF or sent grant mail');

    $create(9305,'any',[11=>'pending',12=>'pending']);$failPdf=true;
    repairAssert($run(9305,'approve')==='approved'&&$flow->archiveStatus()==='failed','PDF failure rolled back historical final approval');
    repairAssert($pdo->query('SELECT approval_status FROM offers WHERE id=9305')->fetchColumn()==='approved'&&(int)$pdo->query('SELECT COUNT(*) FROM offer_documents WHERE offer_id=9305')->fetchColumn()===0,'Failed historical archive changed decision or left document');
    $failPdf=false;
    $create(9306,'all',[11=>'pending',12=>'approved']);
    $mutatePdf=static fn()=>$pdo->exec("UPDATE offers SET title='Concurrent change after decision' WHERE id=9306");
    repairAssert($run(9306,'approve')==='approved'&&$flow->archiveStatus()==='failed','Post-decision drift changed decision result');$mutatePdf=null;
    repairAssert((int)$pdo->query('SELECT COUNT(*) FROM offer_documents WHERE offer_id=9306')->fetchColumn()===0,'Post-decision drift archived wrong content');

    $create(9307,'all',[11=>'pending',12=>'approved'],false);$deny(fn()=>$run(9307,'approve'));
    $create(9308,'all',[11=>'pending',12=>'approved']);
    $pdo->exec("UPDATE offers SET title='Changed after capture' WHERE id=9308");$deny(fn()=>$run(9308,'approve'));
    $create(9309,'all',[11=>'pending',12=>'approved']);
    $pdo->exec("UPDATE offer_approvals SET comment='Changed historical vote' WHERE offer_id=9309 AND approver_contact_id=12");$deny(fn()=>$run(9309,'approve'));
    $create(9310,'all',[11=>'pending',12=>'approved']);
    $pdo->exec("INSERT INTO tenant_offer_approval_documents(tenant_id,offer_id,document_id,business_hash,requested_by) VALUES($w,9310,1,REPEAT('0',64),1)");$deny(fn()=>$run(9310,'approve'));
    $create(9311,'all',[11=>'pending',12=>'approved']);
    $flow->execute(1,$w,9311,'request',$snapshots->fingerprint($w,9311),bin2hex(random_bytes(16)),['approver_contact_ids'=>[11],'approval_mode'=>'all']);
    $pdo->exec('DELETE FROM tenant_offer_approval_documents WHERE offer_id=9311');
    $deny(fn()=>$run(9311,'approve'));
    $create(9312,'all',[11=>'pending',12=>'approved']);$original=$snapshots->capture($w,9312);$n=$pdfCalls;$messages=count($mail->messages);
    $pdo->exec("CREATE TRIGGER reject_pending_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic pending audit failure'");
    try{$run(9312,'approve');throw new LogicException('Audit failure ignored');}catch(PDOException){}
    $pdo->exec('DROP TRIGGER reject_pending_audit');
    repairAssert($snapshots->capture($w,9312)===$original&&$pdfCalls===$n&&count($mail->messages)===$messages,'Audit failure left decision or side effects');
    $pdo->exec("UPDATE users SET status='locked' WHERE id=1");$deny(fn()=>$run(9312,'approve'));$pdo->exec("UPDATE users SET status='active' WHERE id=1");
    $deny(fn()=>$flow->execute(1,$g,9312,'approve',$snapshots->fingerprint($w,9312),bin2hex(random_bytes(16)),[]));
    $key=bin2hex(random_bytes(16));$expected=$snapshots->fingerprint($w,9312);
    repairAssert($flow->execute(1,$w,9312,'approve',$expected,$key,[])==='approved','Fresh historical final approval failed');$n=$pdfCalls;
    $deny(fn()=>$flow->execute(1,$w,9312,'approve',$expected,$key,[]));repairAssert($pdfCalls===$n,'Replay retriggered archive');
    $create(9313,'all',[11=>'pending',12=>'approved']);
    $files=static fn():int=>iterator_count(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS)));$filesBefore=$files();
    $pdo->exec("CREATE TRIGGER reject_pending_archive_audit BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW BEGIN IF NEW.action_code='legacy.approval.archive' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic archive audit failure'; END IF; END");
    repairAssert($run(9313,'approve')==='approved'&&$flow->archiveStatus()==='failed','Archive audit failure undid historical approval');
    $pdo->exec('DROP TRIGGER reject_pending_archive_audit');
    repairAssert($files()===$filesBefore&&(int)$pdo->query('SELECT COUNT(*) FROM offer_documents WHERE offer_id=9313')->fetchColumn()===0,'Archive audit failure left file or row');
    $create(9314,'all',[11=>'pending',12=>'approved']);
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');$deny(fn()=>$run(9314,'approve',3));$pdo->exec('INSERT INTO user_roles VALUES(3,90)');
    repairAssert($run(9314,'reject',3)==='rejected','Live global Sysadmin cannot reject captured historical round');
    // Completed historical round remains usable for the actual customer-delivery path.
    $packages=new App\Tenancy\TenantOfferCustomerPackage($pdo,$root,$pdf);
    $salesMail=new class implements App\Services\MailTransport {public function send(App\Services\MailMessage $m):bool{return true;}};
    $delivery=new App\Tenancy\TenantOfferDelivery($pdo,$root,$salesMail,new App\Tenancy\TenantOfferSentNotification($pdo,$salesMail),packages:$packages);
    repairAssert($delivery->send(1,$w,9305,$snapshots->fingerprint($w,9305),bin2hex(random_bytes(16)),['to'=>'historical@example.invalid','subject'=>'Synthetic continued round','body'=>'In-memory delivery only'])==='sent','Archived-error historical final decision cannot use customer delivery');
    $pdo->exec('DELETE FROM user_roles WHERE user_id=3 AND role_id=90');
    $pdo->prepare('UPDATE users SET wenzel_contact_id=? WHERE id=1')->execute([$originalContact]);
    echo "Historical pending rounds: old partial decisions preserved, all/any continuation, Sysadmin, no PDF for partial/reject, post-commit archive failure, drift, missing/corrupt/new-round binding denial, atomic audit rollback, tenant/account checks and replay passed.\n";
})();
