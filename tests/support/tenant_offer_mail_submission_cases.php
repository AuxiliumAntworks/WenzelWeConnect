<?php
$resetDispatch();$secret=str_repeat('h',64);$workspace='http-fixture-workspace';
$pageReader=new App\Tenancy\TenantOfferMailPageData($pdo);
$page=$pageReader->data(1,$w,1,$workspace,$secret);
$posted=$page['mailForm']+['offer_id'=>'1','to_email'=>'http-customer@example.invalid','subject'=>'HTTP edited subject','body'=>'<p>HTTP edited body</p>','sender_mailbox_id'=>'801','cc_email'=>'cc@example.invalid','reply_to_email'=>'reply@example.invalid'];
$submission=new App\Tenancy\TenantOfferMailSubmission($pdo,$dispatchRoot,$dispatch);
$count=$dispatchCount();$url=$submission->submit(1,$w,1,$workspace,$secret,$posted);parse_str(parse_url($url,PHP_URL_QUERY),$query);
repairAssert(str_starts_with($url,'/system/offers/show?')&&$query['mail_sent']==='1'&&$query['pdf_archived']==='1'&&(int)$query['tenant']===$w,'HTTP success flags/target changed');
repairAssert($dispatchCount()===$count+1&&$dispatchTransport->messages[$count]->to==='http-customer@example.invalid','Submission failed to bind existing recipient');
repairAssert($submission->submit(1,$w,1,$workspace,$secret,$posted)===$url&&$dispatchCount()===$count+1,'Replay lost persisted result or sent twice');
$reloaded=$pageReader->data(1,$w,1,$workspace,$secret);repairAssert(count(array_filter($reloaded['logs'],fn($r)=>$r['subject']==='HTTP edited subject'&&$r['status']==='sent'))===1,'Submission missing from form reload');
$f=App\Tenancy\PermissionFormContext::verify($posted['context'],$posted['signature'],$secret,1);
$s=$pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=?');$s->execute([$w,$f['request']]);$delivery=(int)$s->fetchColumn();
$result=new App\Tenancy\TenantOfferMailResult($pdo);$before=$databaseState();repairAssert($result->redirect(1,$w,1,$f['request'])===$url&&$before===$databaseState(),'Result reading changed state');
foreach(['sending','uncertain','failed']as$status){$pdo->prepare('UPDATE tenant_offer_deliveries SET status=? WHERE id=?')->execute([$status,$delivery]);$u=$result->redirect(1,$w,1,$f['request']);parse_str(parse_url($u,PHP_URL_QUERY),$q);
 if($status==='failed')repairAssert(($q['mail_error']??'')==='1'&&!isset($q['mail_sent']),'Failed attempt labeled sent');
 else repairAssert(str_starts_with($u,'/system/offers/send-mail?')&&!isset($q['mail_error'],$q['mail_sent']),'Uncertain attempt shown failed or success');}
$pdo->prepare("UPDATE tenant_offer_deliveries SET status='sent' WHERE id=?")->execute([$delivery]);
$pdo->exec('RENAME TABLE tenant_offer_sales_notice_batches TO fixture_notice_unavailable');
try{$u=$result->redirect(1,$w,1,$f['request']);parse_str(parse_url($u,PHP_URL_QUERY),$q);repairAssert(isset($q['mail_sent'],$q['mail_followup_error'])&&!isset($q['sales_notice_missing']),'Queue outage lost confirmed send or invented missing contact');}
finally{$pdo->exec('RENAME TABLE fixture_notice_unavailable TO tenant_offer_sales_notice_batches');}
foreach([[$g,1],[$w,4]]as[$tenant,$offer]){try{$result->redirect(1,$tenant,$offer,$f['request']);throw new RuntimeException('Foreign result visible');}catch(DomainException|App\Tenancy\PermissionConflict){}}
$forged=$posted;$forged['signature']='bad';$count=$dispatchCount();try{$submission->submit(1,$w,1,$workspace,$secret,$forged);throw new RuntimeException('Unsigned HTTP mail accepted');}catch(DomainException){}
repairAssert($dispatchCount()===$count,'Forged submission reached transport');
$deny('pdf.send');try{$result->redirect(1,$w,1,$f['request']);throw new RuntimeException('Result visible after revocation');}catch(DomainException){}finally{$restore('pdf.send');}
$resetDispatch();
echo "Mail submission: real signed form to composed transport/archive/history, persisted success and follow-up flags, replay, uncertain/failed routing, queue outage and cross-tenant/revoked result access passed.\n";
