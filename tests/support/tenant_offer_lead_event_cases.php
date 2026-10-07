<?php
require_once __DIR__.'/OfferLeadEventReference.php';
use App\Tenancy\{TenantOfferLeadEvent,TenantOfferLeadFollowUp,TenantOfferDelivery,TenantOfferSentLead,TenantOfferSentNotification,TenantOfferMailResult};
$originalMode=$_ENV['TENANT_LEAD_WORKFLOWS']??null;$originalNumber=$pdo->query('SELECT offer_number FROM offers WHERE id=1')->fetchColumn();
$compareFields=['tenant_id','customer_id','customer_contact_id','offer_id','responsible_user_id','created_by','updated_by','lead_type_code','status_code','subject','location','is_teams_meeting','description','result_text','start_at','end_at','follow_up_at','completed_at','source','metadata_json'];
$readLead=static function(int $id)use($pdo):array{$s=$pdo->prepare('SELECT * FROM leads WHERE id=?');$s->execute([$id]);return $s->fetch(PDO::FETCH_ASSOC);};
$makeAttempt=static function(int $tenant,int $offer,string $subject)use($pdo):int{
 $doc=(int)$pdo->query('SELECT id FROM offer_documents WHERE offer_id=1 ORDER BY id DESC LIMIT 1')->fetchColumn();
 $pdo->prepare("INSERT INTO tenant_offer_deliveries(tenant_id,offer_id,actor_id,request_key,payload_hash,document_id,status,recipient,subject,completed_at) VALUES(?,?,1,?,?,?,'sent','event@example.invalid',?,NOW())")->execute([$tenant,$offer,bin2hex(random_bytes(16)),str_repeat('e',64),$doc,$subject]);return (int)$pdo->lastInsertId();
};
$record=static function(int $tenant,int $offer,int $delivery,int $actor=1)use($pdo):int{$pdo->beginTransaction();try{$id=TenantOfferLeadEvent::record($pdo,$actor,$tenant,$offer,$delivery);$pdo->commit();return $id;}catch(Throwable $e){$pdo->rollBack();throw $e;}};
$pdo->exec('SET timestamp=1791288000');$comparisons=0;
try{
 $_ENV['TENANT_LEAD_WORKFLOWS']='0';
 foreach(['AN26-00166','']as$number)foreach(['Tatsächlicher Kundenbetreff','Grüße & Angebot <Nord>','']as$subject){
  $pdo->prepare('UPDATE offers SET offer_number=? WHERE id=1')->execute([$number]);$offer=$pdo->query('SELECT * FROM offers WHERE id=1')->fetch(PDO::FETCH_ASSOC);
  App\Services\OfferLeadEventReference::create($pdo,$offer,['id'=>1],'event@example.invalid',$subject,'pdf',[]);
  $reference=$pdo->query("SELECT * FROM leads WHERE source='offer_mail' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
  $attempt=$makeAttempt($w,1,$subject);$id=$record($w,1,$attempt);$actual=$readLead($id);
  foreach($compareFields as$field)repairAssert($actual[$field]===$reference[$field],'Lead server reference mismatch: '.$field);
  $before=$databaseState();repairAssert($record($w,1,$attempt)===$id&&$before===$databaseState(),'Repeated event changed data');$comparisons++;
 }
 repairAssert(App\Services\OfferLeadReferenceHooks::$calls===array_merge(...array_fill(0,6,['activity','calendar'])),'Reference follow-up order changed');
 // Existing pilot events retain their original source/text and are not duplicated or converted.
 $attempt=$makeAttempt($w,1,'Historical pilot event');$pdo->beginTransaction();$oldId=(new TenantOfferSentLead($pdo))->record(1,$w,1,$attempt);$pdo->commit();$old=$readLead($oldId);
 repairAssert($record($w,1,$attempt)===$oldId&&$readLead($oldId)===$old,'Historical event was rewritten');
 // No foreign offer_mail can enter an unscoped legacy calendar worker.
 $foreign=$makeAttempt($g,4,'Foreign event');$before=$databaseState();try{$record($g,4,$foreign);throw new RuntimeException('Foreign event entered legacy mode');}catch(DomainException){}repairAssert($before===$databaseState(),'Foreign guard wrote event');
 $_ENV['TENANT_LEAD_WORKFLOWS']='1';$foreignId=$record($g,4,$foreign);repairAssert((int)$readLead($foreignId)['tenant_id']===$g,'Foreign event lost explicit tenant');
 foreach([[$w,4,$foreign,1],[$g,4,$foreign,2]]as$args){$before=$databaseState();try{$record(...$args);throw new RuntimeException('Foreign event context accepted');}catch(DomainException){}repairAssert($before===$databaseState(),'Wrong actor/tenant wrote event');}
}finally{
 $pdo->exec('SET timestamp=0');$pdo->prepare('UPDATE offers SET offer_number=? WHERE id=1')->execute([$originalNumber]);
 if($originalMode===null)unset($_ENV['TENANT_LEAD_WORKFLOWS']);else $_ENV['TENANT_LEAD_WORKFLOWS']=$originalMode;
}
$calls=[];$activityFails=false;$calendarFails=false;
$follow=new TenantOfferLeadFollowUp($pdo,
 static function(PDO $db,int $lead,int $actor)use(&$calls,&$activityFails,$other):array{repairAssert(!$db->inTransaction()&&(int)$other->query('SELECT COUNT(*) FROM leads WHERE id='.(int)$lead)->fetchColumn()===1,'Activity before committed lead');$calls[]=['activity',$lead,$actor];if($activityFails)throw new RuntimeException('Synthetic activity failure');return [];},
 static function(PDO $db,int $lead,int $actor)use(&$calls,&$calendarFails):bool{repairAssert(!$db->inTransaction(),'Calendar within transaction');$calls[]=['calendar',$lead,$actor];return !$calendarFails;});
$eventDelivery=new TenantOfferDelivery($pdo,$dispatchRoot,$dispatchTransport,new TenantOfferSentNotification($pdo,$followTransport),packages:$dispatchPackage,leadFollowUp:$follow);
$input=['to'=>'original@example.invalid','subject'=>'Exact original customer subject','body'=>'<p>Unchanged PDF</p>'];
foreach(['ok','activity','calendar']as$mode){
 $resetDispatch();$activityFails=$mode==='activity';$calendarFails=$mode==='calendar';$key=bin2hex(random_bytes(16));$expected=$version();$count=count($calls);
 repairAssert($eventDelivery->sendComposed(1,$w,1,$expected,$key,$input)==='sent','Lead adapter failure undid delivery');
 $s=$pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE tenant_id=? AND request_key=?');$s->execute([$w,$key]);$attempt=(int)$s->fetchColumn();
 $s=$pdo->prepare("SELECT id FROM leads WHERE source='offer_mail' AND source_reference=?");$s->execute([TenantOfferLeadEvent::reference($w,$attempt)]);$lead=(int)$s->fetchColumn();
 repairAssert(array_slice($calls,$count)===[['activity',$lead,1],['calendar',$lead,1]],'Follow-up order/lead/actor changed');
 repairAssert($readLead($lead)['subject']===$input['subject'],'Actual customer subject lost');
 $states=TenantOfferLeadFollowUp::results($pdo,$w,1,$attempt);repairAssert($states['activity']===($activityFails?'failed':'processed')&&$states['calendar']===($calendarFails?'failed':'processed'),'Follow-up result inaccurate');
 $url=(new TenantOfferMailResult($pdo))->redirect(1,$w,1,$key);parse_str(parse_url($url,PHP_URL_QUERY),$query);if($mode!=='ok')repairAssert(isset($query['mail_followup_error'],$query['mail_sent'],$query['pdf_archived']),'Follow-up failure hidden or primary/archive result lost');
 $before=$databaseState();$transportCount=$dispatchCount();$eventDelivery->sendComposed(1,$w,1,$expected,$key,$input);$follow->run(1,$w,1,$attempt,$lead);
 repairAssert(count($calls)===$count+2&&$before===$databaseState()&&$dispatchCount()===$transportCount,'Replay repeated lead/follow-up/mail');
 $follow->run(1,$g,1,$attempt,$lead);$follow->run(2,$w,1,$attempt,$lead);repairAssert($before===$databaseState()&&count($calls)===$count+2,'Foreign actor/tenant caused effects');
}
$activityFails=false;$calendarFails=false;
// A callback result-write outage leaves the prior claim and cannot trigger a second external attempt.
$resetDispatch();$key=bin2hex(random_bytes(16));$eventDelivery->sendComposed(1,$w,1,$version(),$key,$input);
$s=$pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE request_key=?');$s->execute([$key]);$attempt=(int)$s->fetchColumn();$s=$pdo->prepare("SELECT id FROM leads WHERE source_reference=?");$s->execute([TenantOfferLeadEvent::reference($w,$attempt)]);$lead=(int)$s->fetchColumn();
$pdo->prepare("DELETE FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=1 AND action_code IN ('pdf.send.lead.activity','pdf.send.lead.calendar') AND after_values LIKE ?")->execute([$w,'%"delivery_id":'.$attempt.',%']);
$lostCalls=0;$lost=new TenantOfferLeadFollowUp($pdo,static function()use($pdo,&$lostCalls):array{$lostCalls++;$pdo->exec("CREATE TRIGGER reject_lead_result BEFORE UPDATE ON tenant_offer_workflow_audit FOR EACH ROW BEGIN IF NEW.action_code LIKE 'pdf.send.lead.%' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic result outage'; END IF; END");return [];},static function()use(&$lostCalls):bool{$lostCalls++;return true;});
try{$lost->run(1,$w,1,$attempt,$lead);}finally{$pdo->exec('DROP TRIGGER IF EXISTS reject_lead_result');}
$lost->run(1,$w,1,$attempt,$lead);repairAssert($lostCalls===2&&TenantOfferLeadFollowUp::results($pdo,$w,1,$attempt)===['activity'=>'processing','calendar'=>'processing'],'Lost callback result was retried');
// Live sender rights apply to the new external follow-up boundary, including global Sysadmin.
$permissionCalls=[];$permissionFollow=new TenantOfferLeadFollowUp($pdo,static function()use(&$permissionCalls):array{$permissionCalls[]='activity';return [];},static function()use(&$permissionCalls):bool{$permissionCalls[]='calendar';return true;});
$freshFollow=static function()use($makeAttempt,$record,$w,$permissionFollow):void{$d=$makeAttempt($w,1,'Access boundary');$l=$record($w,1,$d);$permissionFollow->run(1,$w,1,$d,$l);};
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");try{$freshFollow();repairAssert($permissionCalls===[],'Locked account reached callback');}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");}
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");$deny('pdf.send');
try{
 $freshFollow();repairAssert($permissionCalls===['activity','calendar'],'Sysadmin required grant or membership');
 $pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$freshFollow();repairAssert(count($permissionCalls)===2,'Withdrawn Sysadmin role reached callbacks');
}finally{$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");$restore('pdf.send');}
// Revocation between the two adapters must stop the second adapter.
$d=$makeAttempt($w,1,'Mid-followup revoke');$l=$record($w,1,$d);$revokedCalls=[];
$revoked=new TenantOfferLeadFollowUp($pdo,static function()use($pdo,&$revokedCalls):array{$revokedCalls[]='activity';$pdo->exec("UPDATE users SET status='locked' WHERE id=1");return [];},static function()use(&$revokedCalls):bool{$revokedCalls[]='calendar';return true;});
try{$revoked->run(1,$w,1,$d,$l);repairAssert($revokedCalls===['activity'],'Revocation between adapters ignored');}finally{$pdo->exec("UPDATE users SET status='active' WHERE id=1");}
$resetDispatch();
echo "Offer lead event: $comparisons exact live-reference cases; historical preservation, tenant/actor and inactive-foreign guards, actual composed event, committed activity/calendar ordering, failures, replay, and lost-result no-retry passed.\n";
