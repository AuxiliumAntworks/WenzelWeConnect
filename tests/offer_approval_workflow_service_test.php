<?php
declare(strict_types=1);
require __DIR__.'/support/offer_communication_bootstrap.php';
use App\Services\{OfferApprovalActionService, OfferApprovalSchemaService, OfferApprovalService, OfferApprovalDataService, OfferStatusTransitionService};
$pdo=communicationFixture();$events=[];
mailCheck(OfferApprovalService::customerSendAllowed(['status'=>'accepted','approval_status'=>'not_requested']), 'Accepted offer can be resent without an approval round');
mailCheck(!OfferApprovalService::customerSendAllowed(['status'=>'accepted','approval_status'=>'requested']), 'Pending approval still blocks accepted offer');
mailCheck(!OfferApprovalService::customerSendAllowed(['status'=>'accepted','approval_status'=>'rejected']), 'Rejected approval still blocks accepted offer');

$service=new OfferApprovalActionService(
    static function(PDO $db,int $id,string $event,?int $actor)use(&$events):void {mailCheck(!$db->inTransaction(),'Archive runs after commit');$events[]=['archive',$id,$event,$actor];},
    static function(PDO $db,int $id,int $contact,string $note,array $user)use(&$events):array {mailCheck(!$db->inTransaction(),'Request mails run after commit');$events[]=['request',$id,$contact,$note];return ['ok'=>true];},
    static function(PDO $db,int $id,string $note,array $user)use(&$events):array {$events[]=['granted',$id,$note];return ['ok'=>true];}
);
$joerg=['id'=>7,'email'=>'joerg@example.test','wenzel_contact_id'=>11];$ozlem=['id'=>8,'email'=>'ozlem@example.test','wenzel_contact_id'=>12];
$request=static fn(string $mode,array $ids=[11,12])=>$service->execute($pdo,21,'request',['approver_contact_ids'=>$ids,'approval_mode'=>$mode,'approval_note'=>'Bitte prüfen – Österreich'],$joerg,false);
mailSame('approvers',$request('all',[11,13])['outcome'],'Inactive contact cannot be requested');
mailSame([], $events,'Invalid request has no side effects');
mailSame('requested',$request('all',[12,11,11])['outcome'],'Distinct active approvers accepted');
mailSame(2,(int)$pdo->query('SELECT COUNT(*) FROM offer_approvals WHERE offer_id=21')->fetchColumn(),'Duplicate assignment removed');
mailSame('approval_pending',communicationOffer($pdo)['status'],'Request enters waiting status');
mailSame('partial',$service->execute($pdo,21,'approve',[],$joerg,false)['outcome'],'All-mode first approval remains pending');
mailCheck(!OfferApprovalService::customerSendAllowed(communicationOffer($pdo)),'Partial approval cannot send to customer');
mailSame('not_assigned',$service->execute($pdo,21,'approve',[],$joerg,false)['outcome'],'Same approver cannot decide twice');
mailSame('approved',$service->execute($pdo,21,'approve',['approval_note'=>'Freigabe erteilt – Grüße'],$ozlem,false)['outcome'],'All-mode final approval');
mailCheck(OfferApprovalService::customerSendAllowed(communicationOffer($pdo)),'Final approval allows customer delivery');
$count=count($events);
mailSame('already_decided',$service->execute($pdo,21,'approve',[],$ozlem,false)['outcome'],'Repeated final decision ignored');mailSame($count,count($events),'Repeated decision sends no notice and creates no archive');
mailSame('requested',$request('any')['outcome'],'Any-mode request');
mailSame('partial',$service->execute($pdo,21,'reject',[],$joerg,false)['outcome'],'Any-mode rejection leaves other approver pending');
mailSame('approved',$service->execute($pdo,21,'approve',[],$ozlem,false)['outcome'],'Other approver can grant any-mode');
$request('all');
mailSame('rejected',$service->execute($pdo,21,'reject',[],$joerg,false)['outcome'],'All-mode rejection finishes request');
mailSame('review',communicationOffer($pdo)['status'],'Rejected approval returns offer to review');
$request('any');
mailSame('not_assigned',$service->execute($pdo,21,'reject',[],['id'=>99],true)['outcome'],'Superadmin rejection still needs assignment');
mailSame('approved',$service->execute($pdo,21,'approve',[],['id'=>99],true)['outcome'],'Superadmin can grant without assignment');
mailSame(2,(int)$pdo->query("SELECT COUNT(*) FROM offer_approvals WHERE offer_id=21 AND status='not_required'")->fetchColumn(),'Override closes remaining assignments');
// A failed update rolls back the preceding deletion and inserts.
$before=$pdo->query('SELECT * FROM offer_approvals ORDER BY id')->fetchAll();
$pdo->exec("CREATE TRIGGER fail_approval BEFORE UPDATE OF approval_status ON offers BEGIN SELECT RAISE(ABORT,'forced approval failure'); END");
$count=count($events);mailThrows(fn()=>$request('all'),'forced approval failure');
mailSame($before,$pdo->query('SELECT * FROM offer_approvals ORDER BY id')->fetchAll(),'Request rollback preserves prior approvals');mailSame($count,count($events),'Rollback sends no notifications');mailCheck(!$pdo->inTransaction(),'Transaction closed after failure');
$pdo->exec('DROP TRIGGER fail_approval');
// Schema is idempotent and upgrades the legacy single approver without duplicates.
$pdo->exec("UPDATE offers SET approval_status='requested',approval_responsible_contact_id=12 WHERE id=22");
OfferApprovalSchemaService::ensure($pdo);OfferApprovalSchemaService::ensure($pdo);
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM offer_approvals WHERE offer_id=22')->fetchColumn(),'Legacy assignment migrated exactly once');
$transition=new OfferStatusTransitionService(static function():void {throw new RuntimeException('archive unavailable');});
$result=$transition->update($pdo,['offer_id'=>21,'status'=>'draft'],7);
mailSame('', $result['error'],'Unlock status transition succeeds');
mailSame('not_requested',communicationOffer($pdo)['approval_status'],'Unlock invalidates previous approval');
mailSame(0,(int)$pdo->query('SELECT COUNT(*) FROM offer_approvals WHERE offer_id=21')->fetchColumn(),'Unlock removes old decisions');
mailSame(1,(int)$pdo->query('SELECT COUNT(*) FROM offer_approvals WHERE offer_id=22')->fetchColumn(),'Other offer remains unchanged');
echo "offer approval workflow service test passed\n";

// The tenant pilot must reject indirect legacy callers before schema writes or delivery callbacks.
$_ENV['APP_ENV']='local'; $_ENV['TENANT_OFFER_READS']='1';
$beforeEvents=$events;
$beforeApprovalRows=$pdo->query('SELECT * FROM offer_approvals ORDER BY id')->fetchAll();
try {
    $service->execute($pdo,21,'request',['approver_contact_ids'=>[11]],$joerg,true);
    throw new RuntimeException('Unscoped tenant approval was allowed');
} catch (DomainException) {}
mailSame($beforeEvents,$events,'Blocked tenant call must not notify or archive');
mailSame($beforeApprovalRows,$pdo->query('SELECT * FROM offer_approvals ORDER BY id')->fetchAll(),'Blocked tenant call must not mutate approvals');
unset($_ENV['APP_ENV'],$_ENV['TENANT_OFFER_READS']);
echo "legacy approval tenant guard passed\n";
