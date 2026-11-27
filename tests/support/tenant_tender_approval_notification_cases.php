<?php
// Nutzerauftrag 27.11.2026: Freigabeanforderung einer Ausschreibung benachrichtigt alle Prüfer.
// Synthetic local data only; transports are in-memory test doubles.
$notificationTable=static fn():bool=>(bool)$pdo->query("SHOW TABLES LIKE 'tenant_tender_approval_notifications'")->fetchColumn();
repairAssert(!$notificationTable(),'Notification table must not exist before the migration case');
$notifyTender=static function(string $suffix)use($service,$docs,$data,$w):int{
 $input=$data;$input['title']='Synthetic approval mail '.$suffix;
 $id=$service->save(1,$w,0,1,'',bin2hex(random_bytes(16)),$input);$version=App\Tenancy\TenantTenderWorkspace::version($service->find(1,$w,$id));
 $docs->store(1,$w,$id,$version,bin2hex(random_bytes(16)),$suffix.'.txt','final','Approval mail '.$suffix);
 return $id;
};
// Code uploaded before the migration: approval keeps working without a plan.
$early=$notifyTender('before-migration');
$earlyRound=$approval->request(1,$w,$early,$approval->version(1,$w,$early),bin2hex(random_bytes(16)),'any',[1,2]);
repairAssert($approval->current(1,$w,$early)['status']==='pending','Approval without notification table failed');
repairAssert((new App\Tenancy\TenantTenderApprovalNotification($pdo,$root,$transport))->dispatchRound($w,$early,$earlyRound)===[],'Dispatch without table must be a no-op');
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/565_tenant_tender_approval_notifications.sql')) as $sql)$pdo->exec($sql);
foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/565_tenant_tender_approval_notifications.sql')) as $sql)$pdo->exec($sql);
repairAssert($notificationTable(),'Migration 565 not repeatable');
App\Core\DatabaseSchema::forget($pdo);
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_tender_approval_notifications WHERE approval_id=$earlyRound")->fetchColumn()===0,'Existing round must not be notified retroactively');

$entryDomainAdded=!$pdo->query("SHOW COLUMNS FROM app_tenants LIKE 'entry_domain'")->fetchColumn();
if($entryDomainAdded)$pdo->exec("ALTER TABLE app_tenants ADD entry_domain VARCHAR(253) NULL");
$previousDomain=$pdo->query("SELECT entry_domain FROM app_tenants WHERE id=$w")->fetchColumn();
$previousUsers=$pdo->query("SELECT id,name,email FROM users WHERE id IN (1,2,3)")->fetchAll(PDO::FETCH_ASSOC);
$previousMembership=$pdo->query("SELECT status FROM user_tenant_memberships WHERE user_id=3 AND tenant_id=$w")->fetchColumn();
$pdo->exec("UPDATE app_tenants SET entry_domain='weconnect-approval.example.invalid' WHERE id=$w");
$pdo->exec("UPDATE users SET name=CONCAT('Prüfer ',id),email=CONCAT('reviewer',id,'@example.invalid') WHERE id IN (1,2)");
$pdo->exec("UPDATE users SET email='' WHERE id=3");
$mailCount=count($transport->messages);$transport->fail=false;
$notifier=new App\Tenancy\TenantTenderApprovalNotification($pdo,$root,$transport);
$mailTender=$notifyTender('all-reviewers');
$roundKey=bin2hex(random_bytes(16));
$roundExpected=$approval->version(1,$w,$mailTender);
$mailRound=$approval->request(1,$w,$mailTender,$roundExpected,$roundKey,'all',[2,1]);
$planned=$pdo->query("SELECT recipient_user_id,status,recipient,subject,body FROM tenant_tender_approval_notifications WHERE approval_id=$mailRound ORDER BY recipient_user_id")->fetchAll(PDO::FETCH_ASSOC);
repairAssert(array_column($planned,'recipient_user_id')===[1,2]&&array_unique(array_column($planned,'status'))===['pending'],'Every reviewer needs one pending notification');
repairAssert($planned[0]['subject']==='Freigabe erforderlich: Ausschreibung Synthetic approval mail all-reviewers','Default subject not applied');
repairAssert(str_contains($planned[0]['body'],'Hallo Prüfer 1')&&str_contains($planned[0]['body'],'X von X – alle ausgewählten Prüfer')&&str_contains($planned[0]['body'],'Angefordert von: Prüfer 1'),'Default body variables not resolved');
repairAssert(str_contains($planned[0]['body'],'>Freigabe prüfen</a>')&&str_contains($planned[0]['body'],'/system/tenders/show?tenant='.$w.'&amp;id='.$mailTender.'&amp;step=6'),'Approval link must be a button to step 6');
repairAssert(!preg_match('/\{(?:tender|approval|customer|mandant)\.[a-z_.]+\}/',$planned[1]['body']),'Unresolved variable in body');
// Replay of the same form must neither duplicate the round nor the plan.
repairAssert($approval->request(1,$w,$mailTender,$roundExpected,$roundKey,'all',[2,1])===$mailRound,'Replay changed round');
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_tender_approval_notifications WHERE approval_id=$mailRound")->fetchColumn()===2,'Replay duplicated notifications');
$result=$notifier->dispatchRound($w,$mailTender,$mailRound);
repairAssert(array_values($result)===['sent','sent']&&count($transport->messages)===$mailCount+2,'Both reviewers must receive a mail');
$sent=array_slice($transport->messages,-2);
repairAssert($sent[0]->to==='reviewer1@example.invalid'&&$sent[1]->to==='reviewer2@example.invalid'&&$sent[0]->fromEmail==='tender-tenant@example.invalid'&&$sent[0]->html,'Mail must use the tenant system sender and HTML');
repairAssert($notifier->dispatchRound($w,$mailTender,$mailRound)===[]&&count($transport->messages)===$mailCount+2,'Second dispatch resent mail');
$status=$notifier->forRound($w,$mailTender,$mailRound);
repairAssert($status[1]['status']==='sent'&&$status[2]['label']==='Gesendet'&&$status[1]['completed_at']!==null,'Status per reviewer missing');
// Cross-tenant reads stay empty.
repairAssert($notifier->forRound($g,$mailTender,$mailRound)===[],'Foreign tenant sees notification status');

// Tenant template (production state 27.11.2026: binding active, keys absent in all sets → default).
$templateTablesCreated=!(bool)$pdo->query("SHOW TABLES LIKE 'tenant_mail_templates'")->fetchColumn();
if($templateTablesCreated){
 foreach(App\Database\MigrationRunner::splitStatements(file_get_contents(dirname(__DIR__,2).'/_database/migrations/373_tenant_mail_templates.sql')) as $sql)$pdo->exec($sql);
 $pdo->exec("INSERT INTO mail_template_binding(id,legacy_tenant_id,is_active) VALUES(1,$w,1)");
 $pdo->exec("INSERT INTO tenant_mail_templates(tenant_id,values_json) VALUES(0,'{}'),($w,'{}'),($g,'{}')");
 App\Core\DatabaseSchema::forget($pdo);
}
$baseTender=$notifyTender('base-default');
$baseRound=$approval->request(1,$w,$baseTender,$approval->version(1,$w,$baseTender),bin2hex(random_bytes(16)),'any',[2]);
$row=$pdo->query("SELECT status,subject,body FROM tenant_tender_approval_notifications WHERE approval_id=$baseRound")->fetch(PDO::FETCH_ASSOC);
repairAssert($row['status']==='pending'&&$row['subject']==='Freigabe erforderlich: Ausschreibung Synthetic approval mail base-default'&&str_contains($row['body'],'1 von X – eine Zustimmung genügt'),'Active template store without keys must use the default');
$own=['tender_approval_request_subject'=>'Bitte prüfen: {tender.title} ({customer.name})','tender_approval_request_body'=>json_encode(['time'=>1,'blocks'=>[['type'=>'paragraph','data'=>['text'=>'Liebe/r {approval.recipient.name}, Regel {approval.rule}.']],['type'=>'paragraph','data'=>['text'=>'{approval.url}']]],'version'=>'2.31.0'],JSON_THROW_ON_ERROR)];
$pdo->prepare('UPDATE tenant_mail_templates SET values_json=?,revision=revision+1 WHERE tenant_id=?')->execute([json_encode($own,JSON_THROW_ON_ERROR),$w]);
$ownTender=$notifyTender('own-template');
$ownRound=$approval->request(1,$w,$ownTender,$approval->version(1,$w,$ownTender),bin2hex(random_bytes(16)),'any',[2]);
$row=$pdo->query("SELECT status,subject,body FROM tenant_tender_approval_notifications WHERE approval_id=$ownRound")->fetch(PDO::FETCH_ASSOC);
repairAssert($row['status']==='pending'&&str_starts_with($row['subject'],'Bitte prüfen: Synthetic approval mail own-template')&&str_contains($row['body'],'Liebe/r Prüfer 2, Regel 1 von X')&&str_contains($row['body'],'>Freigabe prüfen</a>'),'Tenant template not applied: '.$row['status'].' '.$row['subject']);
// Base set (Grundwerte) is inherited by a tenant without own value.
$pdo->prepare('UPDATE tenant_mail_templates SET values_json=? WHERE tenant_id=?')->execute(['{}',$w]);
$pdo->prepare('UPDATE tenant_mail_templates SET values_json=? WHERE tenant_id=0')->execute([json_encode(['tender_approval_request_subject'=>'Grundwert: {tender.title}'],JSON_THROW_ON_ERROR)]);
$inheritTender=$notifyTender('inherit-base');
$inheritRound=$approval->request(1,$w,$inheritTender,$approval->version(1,$w,$inheritTender),bin2hex(random_bytes(16)),'any',[2]);
repairAssert($pdo->query("SELECT subject FROM tenant_tender_approval_notifications WHERE approval_id=$inheritRound")->fetchColumn()==='Grundwert: Synthetic approval mail inherit-base','Base template not inherited');
if($templateTablesCreated){$pdo->exec('DROP TABLE tenant_mail_template_audit');$pdo->exec('DROP TABLE mail_template_binding');$pdo->exec('DROP TABLE tenant_mail_templates');App\Core\DatabaseSchema::forget($pdo);}
foreach([$baseTender=>$baseRound,$ownTender=>$ownRound,$inheritTender=>$inheritRound] as $t=>$r)$notifier->dispatchRound($w,$t,$r);

// Reviewer without e-mail is skipped at planning time, the round itself still works.
$pdo->exec("INSERT IGNORE INTO user_tenant_memberships(user_id,tenant_id,status) VALUES(3,$w,'active')");
$noMailTender=$notifyTender('no-mail');
if($approval->decisionAllowed(3,$w,$noMailTender)){
 $noMailRound=$approval->request(1,$w,$noMailTender,$approval->version(1,$w,$noMailTender),bin2hex(random_bytes(16)),'any',[1,3]);
 $s=$notifier->forRound($w,$noMailTender,$noMailRound);
 repairAssert($s[3]['status']==='skipped'&&$s[1]['status']==='pending','Invalid address not skipped');
}

// Decided before dispatch: no mail for a closed round.
$closedTender=$notifyTender('closed-before-dispatch');
$closedRound=$approval->request(1,$w,$closedTender,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'any',[1]);
repairAssert($approval->decide(1,$w,$closedTender,$closedRound,$approval->version(1,$w,$closedTender),bin2hex(random_bytes(16)),'approved','')==='approved','Closing approval failed');
$before=count($transport->messages);
repairAssert(array_values($notifier->dispatchRound($w,$closedTender,$closedRound))===['skipped']&&count($transport->messages)===$before,'Closed round still notified');

// Personal opt-out (existing preference „Ausschreibungen: Freigabeanforderungen“).
$createdPreferences=!(bool)$pdo->query("SHOW TABLES LIKE 'user_preferences'")->fetchColumn();
if($createdPreferences)$pdo->exec('CREATE TABLE user_preferences(user_id INT UNSIGNED NOT NULL,preference_key VARCHAR(120) NOT NULL,preference_value VARCHAR(255) NOT NULL,created_at DATETIME NULL,updated_at DATETIME NULL,PRIMARY KEY(user_id,preference_key))');
App\Core\DatabaseSchema::forget($pdo);
$optTender=$notifyTender('opt-out');
$optRound=$approval->request(1,$w,$optTender,$approval->version(1,$w,$optTender),bin2hex(random_bytes(16)),'any',[2]);
$pdo->exec("INSERT INTO user_preferences(user_id,preference_key,preference_value) VALUES(2,'notifications.tender_approval','0')");
repairAssert(array_values($notifier->dispatchRound($w,$optTender,$optRound))===['skipped']&&str_contains($notifier->forRound($w,$optTender,$optRound)[2]['reason'],'deaktiviert'),'Opt-out ignored');
$pdo->exec("DELETE FROM user_preferences WHERE user_id=2 AND preference_key='notifications.tender_approval'");
if($createdPreferences){$pdo->exec('DROP TABLE user_preferences');App\Core\DatabaseSchema::forget($pdo);}

// Ambiguous transport: never resent, shown as unclear.
$transport->fail=true;$failTender=$notifyTender('ambiguous');
$failRound=$approval->request(1,$w,$failTender,$approval->version(1,$w,$failTender),bin2hex(random_bytes(16)),'any',[1]);
repairAssert(array_values($notifier->dispatchRound($w,$failTender,$failRound))===['uncertain'],'Ambiguous transport not marked');
$transport->fail=false;$before=count($transport->messages);
repairAssert($notifier->dispatchRound($w,$failTender,$failRound)===[]&&count($transport->messages)===$before,'Uncertain mail resent');
repairAssert($notifier->forRound($w,$failTender,$failRound)[1]['label']==='Versand unklar','Uncertain label missing');

// Disabled tenant transport: failure is recorded, approval stays pending.
$disabled=App\Tenancy\TenantMailCatalog::defaults();$disabled['transport']='disabled';
$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($disabled,JSON_THROW_ON_ERROR),$w]);
$offTender=$notifyTender('transport-disabled');
$offRound=$approval->request(1,$w,$offTender,$approval->version(1,$w,$offTender),bin2hex(random_bytes(16)),'any',[1]);
repairAssert(array_values($notifier->dispatchRound($w,$offTender,$offRound))===['failed']&&$approval->current(1,$w,$offTender)['status']==='pending','Disabled transport must fail without touching the round');
$pdo->prepare('UPDATE tenant_mail_settings SET values_json=? WHERE tenant_id=?')->execute([json_encode($mailSettings,JSON_THROW_ON_ERROR),$w]);

// Failing plan insert rolls back the whole round (atomic).
$atomicTender=$notifyTender('atomic');
$pdo->exec("CREATE TRIGGER reject_approval_notification BEFORE INSERT ON tenant_tender_approval_notifications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic notification failure'");
try{$approval->request(1,$w,$atomicTender,$approval->version(1,$w,$atomicTender),bin2hex(random_bytes(16)),'any',[1]);throw new RuntimeException('Notification write failure ignored');}catch(PDOException){}
$pdo->exec('DROP TRIGGER reject_approval_notification');
repairAssert($approval->current(1,$w,$atomicTender)===null,'Failed notification plan left a partial round');

// View: column only for rounds with notifications, label and reason per reviewer.
$labels=['stopped'=>'Teilnahme beendet','pending'=>'Freigabe ausstehend','approved'=>'Freigegeben','prepared'=>'Keine Freigabe nötig – bestätigt','rejected'=>'Abgelehnt','not_required'=>'Nicht mehr erforderlich','withdrawn'=>'Zur Bearbeitung geöffnet'];
$renderApproval=static function(array $round,array $notifications)use($labels):string{
 $row=['status_code'=>'approval'];$resultRecord=null;$submission=null;$forms=[];$plainApproval=true;
 ob_start();try{require dirname(__DIR__,2).'/app/Views/tenancy/tender-workflow-approval.php';}finally{$html=(string)ob_get_clean();}
 return $html;
};
$round=$approval->current(1,$w,$failTender);
$html=$renderApproval($round,$notifier->forRound($w,$failTender,$failRound));
repairAssert(str_contains($html,'<th scope="col">Benachrichtigung</th>')&&str_contains($html,'data-label="Benachrichtigung" data-approval-notification="uncertain">Versand unklar – Synthetic ambiguous mail transport'),'Notification column missing');
$html=$renderApproval($approval->current(1,$w,$early),$notifier->forRound($w,$early,$earlyRound));
repairAssert(!str_contains($html,'Benachrichtigung'),'Historic round must keep the previous table');
// Close every synthetic round of this case via the regular decision path (inbox cases expect none open).
foreach($pdo->query("SELECT a.id,a.tender_id,d.user_id FROM tenant_tender_approvals a JOIN tenant_tender_approval_decisions d ON d.approval_id=a.id JOIN tenders t ON t.id=a.tender_id WHERE a.status='pending' AND d.status='pending' AND t.title LIKE 'Synthetic approval mail %' ORDER BY a.id,d.user_id")->fetchAll(PDO::FETCH_ASSOC) as $open){
 if($pdo->query('SELECT status FROM tenant_tender_approvals WHERE id='.(int)$open['id'])->fetchColumn()!=='pending')continue;
 $approval->decide((int)$open['user_id'],$w,(int)$open['tender_id'],(int)$open['id'],$approval->version((int)$open['user_id'],$w,(int)$open['tender_id']),bin2hex(random_bytes(16)),'rejected','Synthetic cleanup');
}
repairAssert((int)$pdo->query("SELECT COUNT(*) FROM tenant_tender_approvals a JOIN tenders t ON t.id=a.tender_id WHERE a.status='pending' AND t.title LIKE 'Synthetic approval mail %'")->fetchColumn()===0,'Synthetic rounds left open');
// Restore the shared fixture for the following cases.
if($entryDomainAdded)$pdo->exec('ALTER TABLE app_tenants DROP COLUMN entry_domain');else $pdo->prepare('UPDATE app_tenants SET entry_domain=? WHERE id=?')->execute([$previousDomain===false?null:$previousDomain,$w]);
foreach($previousUsers as $u)$pdo->prepare('UPDATE users SET name=?,email=? WHERE id=?')->execute([$u['name'],$u['email'],$u['id']]);
if($previousMembership===false)$pdo->exec("DELETE FROM user_tenant_memberships WHERE user_id=3 AND tenant_id=$w");
App\Core\DatabaseSchema::forget($pdo);
echo "Tender approval notifications: migration before/after upload, all reviewers, tenant system sender, template defaults, button link, replay, no resend, closed round, opt-out, ambiguous/disabled transport, atomic plan, tenant isolation and status column passed.\n";
