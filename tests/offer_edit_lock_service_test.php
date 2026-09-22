<?php
declare(strict_types=1);
require __DIR__.'/support/offer_status_bootstrap.php';
use App\Services\OfferEditLockService as Lock;
use App\Services\OfferEditSchemaService as Schema;
use App\Services\OfferEditGuard;
use App\Views\OfferEditLockRenderer as Renderer;
use App\Http\OfferEditAccess as Access;

function current_user_id(): int { throw new RuntimeException('Domain must receive actor'); }
function db_column_exists(string $table,string $column): bool { throw new RuntimeException('Domain must receive PDO'); }
function page_start(string $title,string $subtitle=''): void { echo '<h1>'.e($title).'</h1><p>'.e($subtitle).'</p>'; }
function page_end(): void { echo '<footer></footer>'; }

foreach(['draft','calculation','review'] as $status) {
    $offer=['status'=>$status];trashSame(false,Lock::isLocked($offer),'Editable status with no delivery');
    $offer['sent_at']='2026-09-01 12:00:00';trashSame(true,Lock::isSentLocked($offer),'Delivery locks editable status');
    foreach(['2026-09-01 11:59:59'=>true,'2026-09-01 12:00:00'=>false,'2026-09-01 12:00:01'=>false] as $unlock=>$locked) {
        $offer['sent_edit_unlocked_at']=$unlock;trashSame($locked,Lock::isLocked($offer),'Unlock compared with delivery timestamp');
    }
    $offer['downloaded_at']='2026-09-02 12:00:00';trashSame(true,Lock::isLocked($offer),'Later customer event invalidates prior unlock');
    trashSame('2026-09-02 12:00:00',Lock::deliveryTimestamp($offer),'Latest customer event wins');
}
foreach(['accepted','sent','rejected','approved','unknown'] as $status) {
    trashSame(true,Lock::isLocked(['status'=>$status,'sent_edit_unlocked_at'=>'2099-01-01 00:00:00']),'Unlock never bypasses status lock');
}
trashSame(false,Lock::hasDelivery(['status'=>'draft','sent_at'=>'0000-00-00 00:00:00']),'Zero date is absent');
trashSame(true,Lock::isSentUnlocked(['status'=>'sent','sent_edit_unlocked_at'=>'2026-09-01 12:00:00']),'Historical sent status without delivery timestamp');
trashSame(false,Lock::isSentUnlocked(['status'=>'sent']),'Historical sent status requires unlock');
trashSame('Status „Angenommen“',Lock::reason(['status'=>'angenommen']),'Status reason uses alias');
trashSame('bereits an den Kunden übermittelt',Lock::reason(['status'=>'draft','sent_at'=>'2026-09-01 12:00:00']),'Delivery reason');

$pdo=statusFixture(true,false);Schema::ensure($pdo);
$ddl=array_values(array_filter($pdo->queries,fn($sql)=>str_starts_with($sql,'ALTER TABLE')));
trashSame(['ALTER TABLE offers ADD COLUMN sent_edit_unlocked_at DATETIME NULL AFTER updated_at','ALTER TABLE offers ADD COLUMN sent_edit_unlocked_by INT NULL AFTER sent_edit_unlocked_at'],$ddl,'Unchanged edit schema DDL');
$pdo->exec("UPDATE offers SET sent_at='2026-09-01 12:00:00' WHERE id=11");
$before=trashOffer($pdo,12);Lock::unlock($pdo,11,7);$offer=trashOffer($pdo);
trashSame(['2026-09-06 12:34:56',7,'2026-09-06 12:34:56'],[$offer['sent_edit_unlocked_at'],$offer['sent_edit_unlocked_by'],$offer['updated_at']],'Explicit actor and unlock stamps');
trashSame(false,Lock::blockIsLocked($pdo,11),'Unlocked editable offer');
trashSame($before,trashOffer($pdo,12),'Unrelated accepted offer preserved');
trashSame([['event'=>'offer.sent_edit_unlocked','userId'=>7,'entity'=>'offer','id'=>'11','data'=>['until_next_customer_send'=>true]]],App\Core\Audit::$events,'Exact existing unlock audit');
$pdo->now='2026-09-07 12:34:56';Lock::unlock($pdo,11,9);
trashSame(2,count(App\Core\Audit::$events),'Repeated explicit unlock retains existing repeat audit behavior');
trashSame(9,trashOffer($pdo)['sent_edit_unlocked_by'],'Repeated explicit unlock refreshes actor');
$pdo->exec("UPDATE offers SET delivered_at='2026-09-08 12:34:56' WHERE id=11");
trashSame(true,Lock::blockIsLocked($pdo,11),'New delivery locks again');
$guard=new OfferEditGuard();trashSame('sent_locked',$guard->evaluate($pdo,11,trashOffer($pdo),'POST')['state'],'Guard blocks delivered draft POST');
trashSame('status_locked',$guard->evaluate($pdo,12,trashOffer($pdo,12),'GET')['state'],'Guard blocks accepted GET');
$stale=['status'=>'draft'];trashSame('sent_locked',$guard->evaluate($pdo,11,$stale,'GET')['state'],'GET guard reloads row');
trashSame('open',$guard->evaluate($pdo,0,[],'GET')['state'],'New offer open');
$before=trashOffer($pdo);$events=App\Core\Audit::$events;$pdo->failure='UPDATE offers SET';Lock::unlock($pdo,11,7);$pdo->failure='';
trashSame($before,trashOffer($pdo),'Caught unlock write failure preserves row');trashSame($events,App\Core\Audit::$events,'No successful audit for failed update');
$pdo->failure='SELECT * FROM offers';trashSame(false,Lock::blockIsLocked($pdo,11),'Read failure retains existing false fallback');trashSame([],Lock::warningOffer($pdo,11),'Warning read failure retains empty data fallback');$pdo->failure='';
$queries=$pdo->queries;Lock::unlock($pdo,0,7);trashSame($queries,$pdo->queries,'Invalid zero ID performs no work');
trashSame(false,Lock::blockIsLocked($pdo,999),'Missing offer fallback');
$partial=statusFixture(true,false);$partial->failure='ALTER TABLE offers ADD COLUMN sent_edit_unlocked_by';Schema::ensure($partial);$partial->failure='';Schema::ensure($partial);
trashSame(true,Schema::hasColumn($partial,'sent_edit_unlocked_by'),'Edit schema retries failed columns');

$draft=['status'=>'draft','sent_at'=>'2026-09-01 12:00:00'];
$html=Renderer::warning(11,$draft,'/system/offers/block-edit?id=4&offer_id=11&filter=S%C3%BCd');
trashSame(true,str_contains($html,'Trotzdem bearbeiten') && str_contains($html,'filter=S%C3%BCd&amp;confirm_sent_block_edit=1'),'Override link preserves current query and escaping');
trashSame(false,str_contains(Renderer::warning(11,['status'=>'accepted'],'/x'),'Trotzdem bearbeiten'),'No override action for status lock');
trashSame(false,str_contains(Renderer::warning(11,$draft,'/x',false),'<a '),'Read-only warning has no actions');
trashSame(true,str_contains(Renderer::warning(11,[],'/x'),'gesperrter Status'),'Missing row warning');
trashSame(true,str_contains(Renderer::page(11,$draft,'/x'),'Zurück zum Angebot'),'Blocked page retains back link');
trashSame('/system/offers/edit?id=11&q=S%C3%BCd',Access::withoutConfirmation('/system/offers/edit?id=11&confirm_sent_edit=1&q=S%C3%BCd&confirm_sent_block_edit=1'),'Both confirmation flags removed');
trashSame('/system/offers',Access::withoutConfirmation(''),'Empty URI fallback');
trashSame(true,Access::confirmed([],['confirm_sent_edit'=>'1']),'POST compatibility flag');
trashSame(false,Access::confirmed(['confirm_sent_block_edit'=>'0'],['confirm_sent_edit'=>'1']),'Original flag precedence');
trashSame(false,Access::confirmed(['confirm_sent_edit'=>'true'],[]),'Only literal one confirms');
echo "offer edit lock service test passed\n";
