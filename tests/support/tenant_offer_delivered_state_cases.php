<?php
require_once __DIR__.'/OfferDeliveryStatusReference.php';
use App\Tenancy\{TenantOfferContentSnapshot,PermissionConflict};
use App\Services\{OfferDeliveryStatusService,OfferDeliveryStatusReference,TenantMailTemplateStore};
$pdo->exec('ALTER TABLE offers ADD COLUMN IF NOT EXISTS delivered_at DATETIME NULL');
foreach(['sales','customer']as$type)foreach(['days'=>'INT','due_at'=>'DATETIME','sent_at'=>'DATETIME','last_error'=>'TEXT']as$suffix=>$sql)$pdo->exec("ALTER TABLE offers ADD COLUMN IF NOT EXISTS {$type}_reminder_{$suffix} $sql NULL");
$fields=['status','sent_at','delivered_at','updated_at','updated_by','sales_reminder_days','sales_reminder_due_at','sales_reminder_sent_at','sales_reminder_last_error','customer_reminder_days','customer_reminder_due_at','customer_reminder_sent_at','customer_reminder_last_error'];
$readState=static fn(int $id=1):array=>$pdo->query('SELECT '.implode(',',$fields).' FROM offers WHERE id='.(int)$id)->fetch(PDO::FETCH_ASSOC);
$setState=static function(array $row)use($pdo):void{$pdo->prepare('UPDATE offers SET '.implode(',',array_map(static fn($k)=>$k.'=?',array_keys($row))).' WHERE id=1')->execute(array_values($row));};
$oldState=$readState();$oldConfig=$pdo->query('SELECT * FROM tenant_mail_configuration ORDER BY tenant_id')->fetchAll(PDO::FETCH_ASSOC);$oldBinding=$pdo->query('SELECT * FROM tenant_mail_configuration_binding')->fetchAll(PDO::FETCH_ASSOC);
$config=static function(int $tenant,array $v)use($pdo):void{$pdo->prepare('INSERT INTO tenant_mail_configuration(tenant_id,values_json) VALUES(?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)')->execute([$tenant,json_encode($v,JSON_THROW_ON_ERROR)]);};
$settings=['offer_sales_reminder_enabled'=>'1','offer_sales_reminder_default_days'=>'3','offer_customer_reminder_enabled'=>'1','offer_customer_reminder_default_days'=>'5'];
$compared=0;$pdo->exec('SET timestamp=1791288000');
try{
 $pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=1');
 $config($g,array_replace($settings,['offer_sales_reminder_default_days'=>'88','offer_customer_reminder_default_days'=>'99']));
 foreach(['draft','sent','accepted','downloaded']as$status)foreach([[null,null],['2026-09-02 10:00:00',null],[null,'2026-09-01 09:00:00'],['2026-09-02 10:00:00','2026-09-01 09:00:00']]as[$sent,$delivered])foreach(['enabled','disabled','zero']as$mode){
  $v=$settings;if($mode==='disabled')$v=array_replace($v,['offer_sales_reminder_enabled'=>'0','offer_customer_reminder_enabled'=>'0']);if($mode==='zero')$v=array_replace($v,['offer_sales_reminder_default_days'=>'0','offer_customer_reminder_default_days'=>'0']);$config($w,$v);
  $initial=['status'=>$status,'sent_at'=>$sent,'delivered_at'=>$delivered,'updated_at'=>'2026-08-01 12:00:00','updated_by'=>2,'sales_reminder_days'=>123,'sales_reminder_due_at'=>'2026-09-09 12:00:00','sales_reminder_sent_at'=>'2026-09-08 12:00:00','sales_reminder_last_error'=>'old sales error','customer_reminder_days'=>456,'customer_reminder_due_at'=>'2026-09-09 12:00:00','customer_reminder_sent_at'=>'2026-09-08 12:00:00','customer_reminder_last_error'=>'old customer error'];
  $setState($initial);TenantMailTemplateStore::within($pdo,$w,fn()=>OfferDeliveryStatusReference::markDelivered($pdo,1,1));$expected=$readState();
  $setState($initial);TenantMailTemplateStore::within($pdo,$g,fn()=>OfferDeliveryStatusService::markDelivered($pdo,1,1,$w));
  repairAssert($readState()===$expected,'Status/date/reminder reference mismatch '.$status.'/'.$mode.'/'.json_encode([$sent,$delivered]));$compared++;
 }
 $before=$pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll();OfferDeliveryStatusService::markDelivered($pdo,1,1,$g);repairAssert($pdo->query('SELECT * FROM offers ORDER BY id')->fetchAll()===$before,'Wrong tenant updated offer/reminders');
 foreach([0,-1]as$bad){try{OfferDeliveryStatusService::markDelivered($pdo,1,1,$bad);throw new RuntimeException('Invalid tenant accepted');}catch(InvalidArgumentException){}}
 $config($w,$settings);$setState($oldState);
 // The existing three-argument API remains identical, including a schema without delivered_at.
 $pdo->exec('ALTER TABLE offers DROP COLUMN delivered_at');$legacyRead=static fn():array=>$pdo->query('SELECT status,sent_at,updated_at,updated_by,sales_reminder_due_at,customer_reminder_due_at FROM offers WHERE id=1')->fetch();
 $pdo->exec("UPDATE offers SET status='accepted',sent_at='2026-09-01 09:00:00' WHERE id=1");OfferDeliveryStatusReference::markDelivered($pdo,1,2);$expected=$legacyRead();
 $pdo->exec("UPDATE offers SET status='accepted',sent_at='2026-09-01 09:00:00' WHERE id=1");OfferDeliveryStatusService::markDelivered($pdo,1,2);repairAssert($legacyRead()===$expected,'Legacy no-delivered-column call changed');
 $pdo->exec('ALTER TABLE offers ADD delivered_at DATETIME NULL');
 // Before settings activation only the known original owner may use original configuration.
 $pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=0');$before=$readState();
 try{OfferDeliveryStatusService::markDelivered($pdo,1,1,$g);throw new RuntimeException('Foreign inactive settings fell back to global');}catch(DomainException){}
 repairAssert($readState()===$before,'Foreign inactive settings wrote status');
 $setState($oldState);OfferDeliveryStatusReference::markDelivered($pdo,1,1);$expected=$readState();$setState($oldState);OfferDeliveryStatusService::markDelivered($pdo,1,1,$w);repairAssert($readState()===$expected,'Original owner lost legacy defaults');
 $pdo->exec('UPDATE tenant_mail_configuration_binding SET is_active=1');$config($w,$settings);
}finally{$pdo->exec('SET timestamp=0');$setState($oldState);}
// Real composed send, new send with an old delivery date, and manual confirmation all use the same scoped service.
try{
 $resetDispatch();$setState(array_replace($readState(),['sent_at'=>'2026-09-02 10:00:00','delivered_at'=>'2026-09-01 09:00:00']));
 $mail=['to'=>'reminder-customer@example.invalid','subject'=>'First reminder-bound mail','body'=>'<p>Existing content</p>'];$key=bin2hex(random_bytes(16));$expected=$version();
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$mail)==='sent','Composed send failed after status integration');
 $after=$readState();repairAssert($after['sent_at']==='2026-09-02 10:00:00'&&$after['delivered_at']==='2026-09-01 09:00:00'&&$after['sales_reminder_due_at']==='2026-09-04 09:00:00'&&$after['customer_reminder_due_at']==='2026-09-06 09:00:00','Composed send lost first date or explicit reminder settings');
 $pdo->exec("UPDATE offers SET sales_reminder_sent_at='2026-10-01 09:00:00',customer_reminder_sent_at='2026-10-01 09:00:00' WHERE id=1");$before=$readState();$count=$dispatchCount();
 repairAssert($dispatch->sendComposed(1,$w,1,$expected,$key,$mail)==='sent'&&$readState()===$before&&$dispatchCount()===$count,'Replay rescheduled reminder or resent');
 repairAssert($dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$mail)==='sent','New repeated send rejected unchanged PDF after reminders');
 $bound=$pdo->query('SELECT * FROM tenant_offer_approval_documents WHERE tenant_id='.(int)$w.' AND offer_id=1')->fetch(PDO::FETCH_ASSOC);
 $snapshot=(new TenantOfferContentSnapshot($pdo))->capture($w,1);
 repairAssert(!hash_equals($bound['business_hash'],App\Tenancy\TenantOfferApprovalWorkflow::businessHash($snapshot)),'Fixture must exercise changed bookkeeping');
 $matches=static fn(array $snapshot,int $tenant=0,int $offer=1):bool=>App\Tenancy\TenantOfferDeliveredState::matches($pdo,$tenant?:$w,$offer,$snapshot,$bound['business_hash']);
 repairAssert($matches($snapshot)&&!$matches($snapshot,$g)&&!$matches($snapshot,$w,2),'Binding proof crossed tenant/offer');
 foreach(['title','customer_id','owner_user_id']as$field){$changed=$snapshot;$changed['offer'][$field]='CHANGED';repairAssert(!$matches($changed),'Business change accepted: '.$field);}
 $changed=$snapshot;$changed['offer_items'][]=['unit_price'=>'99999'];repairAssert(!$matches($changed),'Changed calculation accepted');
 $pdo->beginTransaction();try{$pdo->exec("DELETE FROM tenant_offer_workflow_audit WHERE action_code='pdf.send.state_binding'");repairAssert(!$matches($snapshot),'Missing proof accepted');}finally{$pdo->rollBack();}
 $pdo->beginTransaction();try{$pdo->exec("UPDATE tenant_offer_workflow_audit SET after_values='invalid' WHERE action_code='pdf.send.state_binding'");repairAssert(!$matches($snapshot),'Malformed proof accepted');}finally{$pdo->rollBack();}
 $oldTitle=$snapshot['offer']['title'];$count=$dispatchCount();$pdo->exec("UPDATE offers SET title='CHANGED after delivery' WHERE id=1");
 try{$dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$mail);throw new RuntimeException('Edited offer reused old PDF');}catch(PermissionConflict){}finally{$pdo->prepare('UPDATE offers SET title=? WHERE id=1')->execute([$oldTitle]);}
 repairAssert($dispatchCount()===$count,'Business change reached transport');
 $pdo->exec("UPDATE offers SET status='accepted',approval_status='approved' WHERE id=1");
 repairAssert($dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$mail)==='sent'&&$readState()['status']==='accepted','Accepted offer lost status on composed resend');
 repairAssert($pdo->query('SELECT * FROM tenant_offer_approval_documents WHERE tenant_id='.(int)$w.' AND offer_id=1')->fetch(PDO::FETCH_ASSOC)===$bound,'Historical binding was rewritten');
 // A confirmed transport concurrent with a business edit must not bless the edited content.
 $resetDispatch();$count=$dispatchCount();$beforeTitle=$pdo->query('SELECT title FROM offers WHERE id=1')->fetchColumn();
 $dispatchTransport->during=static function()use($other):void{$other->exec("UPDATE offers SET title='Concurrent content after transport' WHERE id=1");};
 try{repairAssert($dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$mail)==='sent','Confirmed concurrent send lost result');}finally{$dispatchTransport->during=null;}
 $concurrent=(new TenantOfferContentSnapshot($pdo))->capture($w,1);$concurrentHash=$pdo->query('SELECT business_hash FROM tenant_offer_approval_documents WHERE tenant_id='.(int)$w.' AND offer_id=1')->fetchColumn();
 repairAssert(!App\Tenancy\TenantOfferDeliveredState::matches($pdo,$w,1,$concurrent,$concurrentHash),'Delivery legitimized concurrent business edit');
 $pdo->prepare('UPDATE offers SET title=? WHERE id=1')->execute([$beforeTitle]);
 repairAssert(App\Tenancy\TenantOfferDeliveredState::matches($pdo,$w,1,(new TenantOfferContentSnapshot($pdo))->capture($w,1),$concurrentHash),'Verified original PDF binding lost after concurrent edit restored');
 // Confirm a genuinely uncertain attempt using its stored PDF, not a reconstructed offer.
 $resetDispatch();$pdo->exec('UPDATE offers SET sent_at=NULL,delivered_at=NULL,sales_reminder_due_at=NULL,customer_reminder_due_at=NULL WHERE id=1');$dispatchTransport->fail=true;$key=bin2hex(random_bytes(16));
 try{repairAssert($dispatch->sendComposed(1,$w,1,$version(),$key,$mail)==='uncertain','Expected uncertain synthetic transport');}finally{$dispatchTransport->fail=false;}
 $s=$pdo->prepare('SELECT id FROM tenant_offer_deliveries WHERE request_key=?');$s->execute([$key]);$id=(int)$s->fetchColumn();repairAssert($readState()['sent_at']===null&&$readState()['sales_reminder_due_at']===null,'Uncertain delivery scheduled reminder');
 repairAssert($dispatch->reconcile(1,$w,1,$id,'confirmed_sent','Synthetic confirmed transport',bin2hex(random_bytes(16)))==='sent','Confirmed contact delivery failed');
 $after=$readState();repairAssert($after['sent_at']!==null&&$after['delivered_at']!==null&&(int)$pdo->query('SELECT DATEDIFF(sales_reminder_due_at,delivered_at) FROM offers WHERE id=1')->fetchColumn()===3&&(int)$pdo->query('SELECT DATEDIFF(customer_reminder_due_at,delivered_at) FROM offers WHERE id=1')->fetchColumn()===5,'Reconciled delivery missed reminders');
 repairAssert($dispatch->sendComposed(1,$w,1,$version(),bin2hex(random_bytes(16)),$mail)==='sent','New send after reconciliation lost PDF binding');
}finally{
 $dispatchTransport->fail=false;$dispatchTransport->during=null;$pdo->exec('DELETE FROM tenant_mail_configuration');foreach($oldConfig as$row)$pdo->prepare('INSERT INTO tenant_mail_configuration('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
 $pdo->exec('DELETE FROM tenant_mail_configuration_binding');foreach($oldBinding as$row)$pdo->prepare('INSERT INTO tenant_mail_configuration_binding('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
 $setState($oldState);$resetDispatch();
}
echo "Delivered state: $compared exact server-reference cases; original dates/accepted state, explicit tenant settings, disabled/zero days, old API/schema, wrong tenant/inactive foreign settings, composed delivery/replay/new resend, accepted status, unchanged historical binding, missing/malformed/foreign proof and business-change denial, confirmed reconciliation and subsequent send passed.\n";
