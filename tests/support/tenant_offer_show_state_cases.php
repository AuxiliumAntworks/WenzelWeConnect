<?php
require __DIR__.'/OfferStatusShowStateReference.php';
require __DIR__.'/OfferRejectionShowStateReference.php';
require __DIR__.'/OfferApprovalShowStateReference.php';
require __DIR__.'/OfferEditLockShowReference.php';
$pdo->exec('CREATE TABLE IF NOT EXISTS offer_statuses(status_key VARCHAR(100) PRIMARY KEY,label VARCHAR(190),sort_order INT,is_active INT,is_final INT,reminder_customer_enabled INT,reminder_sales_enabled INT,created_at DATETIME,updated_at DATETIME)');
$addOverviewColumns('offer_statuses',['label'=>'VARCHAR(190)','sort_order'=>'INT','is_final'=>'INT','reminder_customer_enabled'=>'INT','reminder_sales_enabled'=>'INT','created_at'=>'DATETIME','updated_at'=>'DATETIME']);
$pdo->exec('DELETE FROM offer_statuses');App\Services\OfferStatusSchemaService::seed($pdo);
App\Services\OfferRejectionSchemaService::ensure($pdo);
$pdo->exec('DELETE FROM offer_rejection_reasons');
$pdo->exec("INSERT INTO offer_rejection_reasons(id,label,sort_order,is_active,created_at,updated_at) VALUES(12000,'Preis',20,1,NOW(),NOW()),(12001,'Frist',10,1,NOW(),NOW()),(12002,'Alt',5,0,NOW(),NOW())");
$pdo->exec('DELETE FROM offer_approvals WHERE offer_id=9940');
$pdo->exec("INSERT INTO offer_approvals(offer_id,approver_contact_id,status,decided_by_user_id,comment,decided_at,created_at,updated_at) VALUES(9940,9950,'approved',1,'Historisch',NOW(),NOW(),NOW()),(9940,9955,'rejected',2,'Inaktiv bleibt sichtbar',NOW(),NOW(),NOW()),(9940,999999,'pending',NULL,'Kontakt inzwischen gelöscht',NULL,NOW(),NOW())");
$pdo->exec("INSERT INTO tenant_user_action_overrides VALUES(1,$w,'offers','action.offers.approval.view',1) ON DUPLICATE KEY UPDATE is_allowed=1");
$stateReader=new App\Tenancy\TenantOfferShowState($pdo);
$displayState=static function()use($pdo):string{$tables=$pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);$out=['tables'=>$tables];foreach(['offers','offer_statuses','offer_rejection_reasons','offer_approvals','offer_approval_log','tenant_offer_workflow_audit']as$t)if(in_array($t,$tables,true))$out[$t]=$pdo->query('SELECT * FROM '.$t.' ORDER BY 1')->fetchAll(PDO::FETCH_ASSOC);return serialize($out);};
$readState=static function(int $actor=1,?int $tenant=null,int $offer=9940)use($pdo,$w,$stateReader,$displayState):array{
 $before=$displayState();$pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$pdo->beginTransaction();
 OfferOverviewTestPdo::$forbidWrites=true;OfferOverviewTestPdo::$writeAttempts=0;
 $GLOBALS['validation_forbid_global_pdo']=true;$GLOBALS['validation_global_pdo_calls']=0;
 try{return $stateReader->data($actor,$tenant??$w,$offer);}
 finally{
  $GLOBALS['validation_forbid_global_pdo']=false;OfferOverviewTestPdo::$forbidWrites=false;
  repairAssert($pdo->inTransaction(),'Display reader committed transaction');$pdo->rollBack();
  repairAssert(OfferOverviewTestPdo::$writeAttempts===0,'Display reader attempted maintenance');
  repairAssert($GLOBALS['validation_global_pdo_calls']===0,'Display reader used global PDO');
  repairAssert($displayState()===$before,'Display reader mutated history or catalog');
 }
};
$statusCases=0;
foreach(['draft','In Prüfung','Gesendet','alt_sonderstatus','rejected','']as$status){
 $pdo->prepare('UPDATE offers SET status=? WHERE id=9940')->execute([$status]);
 $options=App\Services\OfferStatusShowStateReference::options($pdo);
 $selection=App\Services\OfferStatusShowStateReference::selection($options,$status);
 $expected=['offerStatusOptions'=>$selection['options'],'currentStatusKey'=>$selection['key'],'currentStatusLabel'=>$selection['label'],'offerRejectionReasons'=>App\Services\OfferRejectionShowStateReference::options($pdo),'canViewOfferApprovals'=>true,'approvalRows'=>App\Services\OfferApprovalShowStateReference::rows($pdo,9940)];
 $row=$pdo->query('SELECT * FROM offers WHERE id=9940')->fetch(PDO::FETCH_ASSOC);
 $expected += ['offerBlocksLocked'=>App\Services\OfferEditLockShowReference::isLocked($row),'offerEditLockReason'=>App\Services\OfferEditLockShowReference::reason($row)];
 $actual=$readState();repairAssert($actual===$expected,'Status/rejection/approval contract changed: '.$status);$statusCases++;
 $page=$overview->data(1,$w,9940);repairAssert(array_intersect_key($page,$expected)===$expected,'Overview state not integrated');
}
repairAssert(count($actual['approvalRows'])===3&&array_column($actual['offerRejectionReasons'],'id')===[12001,12000],'Historic approval or active rejection ordering changed');
// A renamed/inactive current state and review normalization match the existing selection helper.
$pdo->exec("UPDATE offer_statuses SET label='Lokaler Prüftext',is_active=1 WHERE status_key='review'");
$pdo->exec("UPDATE offers SET status='review' WHERE id=9940");repairAssert($readState()['currentStatusLabel']==='In Prüfung','Review normalization changed');
$pdo->exec("UPDATE offer_statuses SET is_active=0 WHERE status_key='sent'");
$pdo->exec("UPDATE offers SET status='sent' WHERE id=9940");repairAssert(array_key_first($readState()['offerStatusOptions'])==='sent','Inactive current status missing');
// An empty status table projects the same keys/labels the old call would seed, without writes.
$statusRows=$pdo->query('SELECT * FROM offer_statuses')->fetchAll(PDO::FETCH_ASSOC);
$pdo->exec('DELETE FROM offer_statuses');$empty=$readState();
$seeded=App\Services\OfferStatusShowStateReference::selection(App\Services\OfferStatusShowStateReference::options($pdo),'sent');
repairAssert($empty['offerStatusOptions']===$seeded['options'],'Empty catalog defaults differ from legacy seed');
$pdo->exec('UPDATE offer_statuses SET is_active=0');
repairAssert($readState()['offerStatusOptions']===App\Services\OfferStatusShowStateReference::selection(App\Services\OfferStatusShowStateReference::options($pdo),'sent')['options'],'All inactive fallback changed');
$pdo->exec('DELETE FROM offer_statuses');
foreach($statusRows as$row)$pdo->prepare('INSERT INTO offer_statuses (`'.implode('`,`',array_keys($row)).'`) VALUES('.implode(',',array_fill(0,count($row),'?')).')')->execute(array_values($row));
// No invented IDs or auto-created rejection choices when the catalog has no active rows.
$pdo->exec('UPDATE offer_rejection_reasons SET is_active=0');repairAssert($readState()['offerRejectionReasons']===[],'Invented rejection IDs');
$pdo->exec('UPDATE offer_rejection_reasons SET is_active=1 WHERE id IN(12000,12001)');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.approval.view'");
$denied=$readState();repairAssert(!$denied['canViewOfferApprovals']&&$denied['approvalRows']===[]&&$denied['offerStatusOptions']!==[],'Approval denial lost other state or leaked rows');
$pdo->exec("UPDATE tenant_user_action_overrides SET is_allowed=1 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.approval.view'");
foreach([9943,9944]as$id)$fails(fn()=>$readState(1,$w,$id));$fails(fn()=>$readState(1,$g,9940));
try{$stateReader->data(1,$w,9940);throw new RuntimeException('No transaction accepted');}catch(LogicException){}
$_ENV['TENANT_OFFER_READS']='0';try{$fails(fn()=>$readState());}finally{$_ENV['TENANT_OFFER_READS']='1';}
// Every delivery marker and the unlock timestamp retain their operational meaning.
$addOverviewColumns('offers',['delivered_at'=>'DATETIME','downloaded_at'=>'DATETIME','customer_response_at'=>'DATETIME','sent_edit_unlocked_at'=>'DATETIME']);
$lockCases=0;
$assertLock=static function(string $case)use($pdo,$readState,$overview,$w,&$lockCases):array{
 $row=$pdo->query('SELECT * FROM offers WHERE id=9940')->fetch(PDO::FETCH_ASSOC);
 $expected=['offerBlocksLocked'=>App\Services\OfferEditLockShowReference::isLocked($row),'offerEditLockReason'=>App\Services\OfferEditLockShowReference::reason($row)];
 $actual=$readState();repairAssert(array_intersect_key($actual,$expected)===$expected,'Lock display differs from server: '.$case);
 repairAssert(array_intersect_key($overview->data(1,$w,9940),$expected)===$expected,'Overview lock not integrated: '.$case);
 $lockCases++;return $expected;
};
$clearLock=static function()use($pdo):void{$pdo->exec("UPDATE offers SET status='draft',approval_status='not_requested',sent_at=NULL,delivered_at=NULL,downloaded_at=NULL,customer_response_at=NULL,sent_edit_unlocked_at=NULL WHERE id=9940");};
foreach(['draft','calculation','review','approved','sent','accepted','rejected','expired','cancelled','archived','Gesendet','alt_sonderstatus','']as$status){
 $clearLock();$pdo->prepare('UPDATE offers SET status=? WHERE id=9940')->execute([$status]);$assertLock('status '.$status);
}
foreach(['sent_at','delivered_at','downloaded_at','customer_response_at']as$marker){
 foreach([null,'2026-10-12 09:59:59','2026-10-12 10:00:00','2026-10-12 10:00:01']as$unlock){
  $clearLock();$pdo->prepare("UPDATE offers SET $marker='2026-10-12 10:00:00',sent_edit_unlocked_at=? WHERE id=9940")->execute([$unlock]);
  $result=$assertLock($marker.' / '.($unlock??'none'));
  repairAssert($result['offerBlocksLocked']===($unlock===null||$unlock<'2026-10-12 10:00:00'),'Unlock boundary not exercised');
 }
}
$clearLock();$pdo->exec("UPDATE offers SET sent_at='2026-10-12 09:00:00',downloaded_at='2026-10-12 11:00:00',sent_edit_unlocked_at='2026-10-12 10:00:00' WHERE id=9940");
repairAssert($assertLock('newer delivery after unlock')['offerBlocksLocked'],'New delivery did not re-lock');
$clearLock();$pdo->exec("UPDATE offers SET status='sent',sent_at='2026-10-12 09:00:00',sent_edit_unlocked_at='2026-10-12 10:00:00' WHERE id=9940");
repairAssert($assertLock('status still locks after delivery unlock')['offerBlocksLocked'],'Status lock incorrectly bypassed');
foreach(['requested','approved']as$approval){$clearLock();$pdo->prepare('UPDATE offers SET approval_status=? WHERE id=9940')->execute([$approval]);repairAssert(!$assertLock('existing display with approval '.$approval)['offerBlocksLocked'],'Display silently tightened approval behavior');}
$clearLock();
// Concurrent labels, saved status, approval and access changes belong wholly to the next snapshot.
$before=$readState();OfferOverviewTestPdo::$beforeHeader=static function()use($other,$w):void{
 $other->beginTransaction();try{
  $other->exec("UPDATE offers SET status='archived' WHERE id=9940");
  $other->exec("UPDATE offer_rejection_reasons SET label='Neue Bezeichnung' WHERE id=12000");
  $other->exec("UPDATE offer_approvals SET comment='Neue Entscheidung' WHERE offer_id=9940");
  $other->exec("UPDATE tenant_user_action_overrides SET is_allowed=0 WHERE user_id=1 AND tenant_id=$w AND action_code='action.offers.approval.view'");
  $other->commit();
 }catch(Throwable $e){$other->rollBack();throw $e;}
};
$during=$overview->data(1,$w,9940);repairAssert(array_intersect_key($during,$before)===$before,'Mixed status/approval/rejection/rights snapshot');
repairAssert(!$during['offerBlocksLocked']&&$during['offerEditLockReason']==='', 'Lock display mixed concurrent status');
$after=$readState();repairAssert($after['offerBlocksLocked']&&$after['offerEditLockReason']==='Status „Archiviert“','Next snapshot missed lock change');repairAssert($after['currentStatusKey']==='archived'&&$after['approvalRows']===[]&&$after['offerRejectionReasons'][1]['label']==='Neue Bezeichnung','Next state snapshot stale');
$pdo->exec('INSERT IGNORE INTO user_roles VALUES(1,90)');$pdo->exec("UPDATE user_tenant_memberships SET status='disabled' WHERE user_id=1 AND tenant_id=$w");
repairAssert(count($readState()['approvalRows'])===3,'Sysadmin denied by missing membership or individual denial');
$pdo->exec("UPDATE users SET status='locked' WHERE id=1");$fails(fn()=>$readState());
$pdo->exec("UPDATE users SET status='active' WHERE id=1");$pdo->exec('DELETE FROM user_roles WHERE user_id=1 AND role_id=90');$fails(fn()=>$readState());
$pdo->exec("UPDATE user_tenant_memberships SET status='active' WHERE user_id=1 AND tenant_id=$w");
echo "Offer state display: $statusCases exact server status/rejection/approval references; historical approvers, inactive/custom/current/default status, separate approval right, read-only/no maintenance, overview snapshot concurrency, tenant/account/feature/Sysadmin boundaries passed.\n";

echo "Offer lock display: $lockCases exact operational status/delivery/unlock comparisons; identical overview projection, retained approval semantics, no write/unlock and concurrent lock refresh passed.\n";
