<?php
// The surrounding fixture owns a disposable database and captures all mail in memory.
$pdo->exec("INSERT INTO wenzel_contacts(id,name,email,is_active) VALUES(51,'Shared review','shared-review@example.invalid',1),(52,'Same mailbox','SHARED-REVIEW@example.invalid',1),(53,'No account','no-account@example.invalid',1),(54,'Foreign contact','foreign-review@example.invalid',1)");
$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,51),($w,52),($w,53),($g,54)");
$notificationTransport->fail=false;
$resetContactRound=static function()use($pdo):void {
 $pdo->exec("UPDATE offers SET status='review',approval_status='rejected',sent_at=NULL WHERE id=1");
};
// Positive end-to-end path: approved selection, immutable request PDF, outbox and fake delivery.
$resetContactRound();$beforeMail=count($notificationTransport->messages);
repairAssert($run('request',['approver_contact_ids'=>[51,52,53]])==='requested','Contacts without accounts could not request approval');
repairAssert(count($notificationTransport->messages)===$beforeMail+2,'Shared email was duplicated or no-account contact omitted');
$lastMails=array_slice($notificationTransport->messages,$beforeMail);
repairAssert(array_column($lastMails,'to')===['shared-review@example.invalid','no-account@example.invalid'],'Wrong contact recipient addresses');
$populatedOutbox=$pdo->query('SELECT * FROM tenant_offer_approval_notifications ORDER BY id')->fetchAll();
foreach(App\Database\MigrationRunner::splitStatements($contactMigration) as $sql)$pdo->exec($sql);
repairAssert($pdo->query('SELECT * FROM tenant_offer_approval_notifications ORDER BY id')->fetchAll()===$populatedOutbox,'Repeated migration changed existing contact mail evidence');
$history=$notifier->history($w,1);repairAssert($history[0]['recipient_name']==='No account'&&$history[1]['recipient_name']==='Shared review','Contact history lost names');
$noAccountCount=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE wenzel_contact_id IN(51,52,53)")->fetchColumn();
repairAssert($noAccountCount===0,'Request created user accounts');
$fails(fn()=>$flow->execute(2,$w,1,'approve',$approval->version(2,$w,1,'approve'),bin2hex(random_bytes(16)),[]));
// Prepare a round but leave delivery pending, so every mutable condition can be rechecked.
$queueContact=static function(array $ids=[53])use($resetContactRound,$approval,$pdo,$notifier,$w):string {
 $resetContactRound();$key=bin2hex(random_bytes(16));
 $approval->execute(1,$w,1,'request',$approval->version(1,$w,1,'request'),$key,['approver_contact_ids'=>$ids]);
 $pdo->beginTransaction();$notifier->plan(1,$w,1,'request','requested',$key);$notifier->plan(1,$w,1,'request','requested',$key);$pdo->commit();
 return $key;
};
$statusOf=static function(string $key)use($pdo):array{$q=$pdo->prepare('SELECT * FROM tenant_offer_approval_notifications WHERE workflow_request_key=? ORDER BY id');$q->execute([$key]);return $q->fetchAll();};
$key=$queueContact();repairAssert(count($statusOf($key))===1,'Repeated planning duplicated contact notice');
$beforeMail=count($notificationTransport->messages);
repairAssert($notifier->dispatchRequest($w,1,$key)==='sent'&&$notifier->dispatchRequest($w,1,$key)==='sent'&&count($notificationTransport->messages)===$beforeMail+1,'Contact dispatch replay resent mail');
repairAssert($statusOf($key)[0]['recipient_user_id']===null&&$statusOf($key)[0]['recipient_contact_id']===53,'Contact mail incorrectly bound to a user');
// No account/membership/decision permission required to receive an explicitly selected contact mail.
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(2,$w,'offers','action.offers.approval.approve',0),(2,$w,'offers','action.offers.approval.reject',0)");
$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=2 AND tenant_id=$w");
$key=$queueContact([12]);$beforeMail=count($notificationTransport->messages);
repairAssert($notifier->dispatchRequest($w,1,$key)==='sent'&&$notificationTransport->messages[$beforeMail]->to==='review-12@example.invalid','Contact email substituted by user email or filtered by recipient rights/membership');
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=2 AND tenant_id=$w; DELETE FROM tenant_user_action_overrides WHERE user_id=2 AND action_code IN('action.offers.approval.approve','action.offers.approval.reject')");
// Existing notification preferences and account activity are still honored.
$pdo->exec("INSERT INTO user_preferences VALUES(2,'notifications.offer_approval_requested','0',NOW(),NOW())");
$key=$queueContact([12]);repairAssert($notifier->dispatchRequest($w,1,$key)==='skipped','Contact opt-out ignored');
$pdo->exec("UPDATE user_preferences SET preference_value='1' WHERE user_id=2 AND preference_key='notifications.offer_approval_requested'");
foreach(['locked','disabled'] as $accountStatus){
 $key=$queueContact([12]);$pdo->prepare('UPDATE users SET status=? WHERE id=2')->execute([$accountStatus]);
 repairAssert($notifier->dispatchRequest($w,1,$key)==='skipped','Inactive linked account received mail');$pdo->exec("UPDATE users SET status='active' WHERE id=2");
}
$key=$queueContact();$pdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id=53');repairAssert($notifier->dispatchRequest($w,1,$key)==='skipped','Inactive contact received mail');$pdo->exec('UPDATE wenzel_contacts SET is_active=1 WHERE id=53');
$key=$queueContact();$pdo->exec("DELETE FROM tenant_internal_contacts WHERE tenant_id=$w AND contact_id=53");repairAssert($notifier->dispatchRequest($w,1,$key)==='skipped','Revoked tenant contact received mail');$pdo->exec("INSERT INTO tenant_internal_contacts VALUES($w,53)");
$key=$queueContact();$beforeMail=count($notificationTransport->messages);repairAssert($notifier->dispatchRequest($g,1,$key)==='none'&&count($notificationTransport->messages)===$beforeMail,'Foreign tenant dispatched contact mail');repairAssert($notifier->dispatchRequest($w,1,$key)==='sent','Wrong-tenant lookup changed real notice');
$resetContactRound();$fails(fn()=>$approval->execute(1,$w,1,'request',$approval->version(1,$w,1,'request'),bin2hex(random_bytes(16)),['approver_contact_ids'=>[54]]));
// Mailbox drift is not an instruction to redirect an already planned notification.
$key=$queueContact();$pdo->exec("UPDATE wenzel_contacts SET email='changed@example.invalid' WHERE id=53");repairAssert($notifier->dispatchRequest($w,1,$key)==='failed','Mailbox change silently redirected queued mail');$pdo->exec("UPDATE wenzel_contacts SET email='no-account@example.invalid' WHERE id=53");
$pdo->exec("UPDATE wenzel_contacts SET email='invalid' WHERE id=53");$key=$queueContact();repairAssert($notifier->dispatchRequest($w,1,$key)==='skipped','Invalid email reached transport');$pdo->exec("UPDATE wenzel_contacts SET email='no-account@example.invalid' WHERE id=53");
// Identical new round cannot revive a stale old message; decided rounds cannot send later.
$oldKey=$queueContact();$newKey=$queueContact();repairAssert($notifier->dispatchRequest($w,1,$oldKey)==='skipped','New approval round revived stale notice');repairAssert($notifier->dispatchRequest($w,1,$newKey)==='sent','Current round failed');
$key=$queueContact();$pdo->exec("UPDATE offers SET approval_status='approved' WHERE id=1");repairAssert($notifier->dispatchRequest($w,1,$key)==='skipped','Closed round sent request');
$key=$queueContact();$notificationTransport->fail=true;$beforeMail=count($notificationTransport->messages);repairAssert($notifier->dispatchRequest($w,1,$key)==='uncertain','Ambiguous transport not recorded');repairAssert($notifier->dispatchRequest($w,1,$key)==='uncertain'&&$notifier->dispatchPending()['selected']===0&&count($notificationTransport->messages)===$beforeMail+1,'Uncertain contact delivery retried');$notificationTransport->fail=false;
// The outbox joins the caller transaction, with no send before a successful workflow commit.
$resetContactRound();$pdo->exec("CREATE TRIGGER reject_contact_request BEFORE INSERT ON tenant_offer_workflow_audit FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic request rollback'");
$beforeRollback=[$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(),$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll(),(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_approval_notifications')->fetchColumn(),$fileCount(),count($notificationTransport->messages)];
try{$run('request',['approver_contact_ids'=>[53]]);throw new RuntimeException('Request audit failure ignored');}catch(PDOException){}
$afterRollback=[$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(),$pdo->query('SELECT * FROM offer_approvals WHERE offer_id=1 ORDER BY id')->fetchAll(),(int)$pdo->query('SELECT COUNT(*) FROM tenant_offer_approval_notifications')->fetchColumn(),$fileCount(),count($notificationTransport->messages)];
repairAssert($beforeRollback===$afterRollback,'Failed request left contact mail, approval or PDF behind');$pdo->exec('DROP TRIGGER reject_contact_request');
// Historical user-target request remains a user-target request after the additive migration.
$key=$queueContact([12]);$pdo->prepare('DELETE FROM tenant_offer_approval_notifications WHERE workflow_request_key=?')->execute([$key]);
$oldOffer=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch();$oldUser=$pdo->query('SELECT * FROM users WHERE id=2')->fetch();
$oldCustomer=$pdo->query('SELECT name FROM customers WHERE id='.(int)$oldOffer['customer_id'])->fetchColumn();
$oldUrl=str_replace('/system/offers/show?','/system/offers/approval?',App\Tenancy\TenantOfferUrl::internal($pdo,1));
$oldBody="Hallo ".$oldUser['name'].",\n\nfür das Angebot ".$oldOffer['offer_number']." ist Ihre Freigabe erforderlich.\n\nKunde: ".$oldCustomer."\nAngebot: ".$oldOffer['title']."\nFreigaberegel: X von X – alle ausgewählten Prüfer\n\nNachricht:\n—\n\nFreigabe prüfen:\n".$oldUrl;
$pdo->prepare("INSERT INTO tenant_offer_approval_notifications(tenant_id,offer_id,actor_id,recipient_user_id,workflow_request_key,event_type,status,recipient,subject,body_sha256) VALUES(?,1,1,2,?,'requested','pending',?,?,?)")->execute([$w,$key,$oldUser['email'],'Freigabe erforderlich: Angebot '.$oldOffer['offer_number'],hash('sha256',$oldBody)]);
$beforeMail=count($notificationTransport->messages);repairAssert($notifier->dispatchRequest($w,1,$key)==='sent'&&$notificationTransport->messages[$beforeMail]->to===$oldUser['email'],'Legacy pending user mail changed recipient or content');
// Corrupt mixed/empty targets must fail before reaching the transport.
foreach(['recipient_user_id=NULL','recipient_contact_id=12,approval_entry_id=1'] as $invalidTarget){
 $pdo->prepare("UPDATE tenant_offer_approval_notifications SET status='pending',recipient_user_id=2,recipient_contact_id=NULL,approval_entry_id=NULL WHERE workflow_request_key=?")->execute([$key]);
 $pdo->prepare('UPDATE tenant_offer_approval_notifications SET '.$invalidTarget.' WHERE workflow_request_key=?')->execute([$key]);$beforeMail=count($notificationTransport->messages);
 repairAssert($notifier->dispatchRequest($w,1,$key)==='failed'&&count($notificationTransport->messages)===$beforeMail,'Malformed target reached transport');
}
echo "Contact notifications: no-account/shared contacts, deduplication, original mailbox, rights separation, preferences, live revocation, round binding, replay, drift, uncertain delivery and atomic rollback passed.\n";
