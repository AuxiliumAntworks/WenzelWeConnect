<?php
declare(strict_types=1);
require __DIR__.'/support/offer_status_bootstrap.php';
use App\Services\OfferRejectionService as Reasons;
use App\Services\OfferRejectionSchemaService as Schema;

$pdo = statusFixture();
$rows = Reasons::options($pdo);
trashSame(['Zu teuer','Zu spät abgegeben','Keine Rückmeldung des Kunden'], array_column($rows, 'label'), 'Initial reasons preserve umlauts and order');
$ddl = array_values(array_filter($pdo->queries, fn($sql)=>str_starts_with($sql,'ALTER TABLE')));
trashSame(5, count($ddl), 'Existing offer rejection fields created');
trashSame('ALTER TABLE offers ADD COLUMN rejection_reason_label VARCHAR(190) NULL AFTER rejection_reason_id', $ddl[1], 'MySQL type and ordering');
$create = array_values(array_filter($pdo->queries, fn($sql)=>str_starts_with($sql,'CREATE TABLE IF NOT EXISTS')))[0];
trashSame(true, str_contains($create,'KEY idx_offer_rejection_reasons_active_sort (is_active, sort_order)') && str_contains($create,'utf8mb4_unicode_ci'), 'Original MySQL index and encoding');
$pdo->exec("UPDATE offers SET rejection_reason_id=1,rejection_reason_label='Zu teuer',rejection_note='Größe & Süd' WHERE id=12");
$offerBefore = trashOffer($pdo,12);
Reasons::save($pdo, ['rejection_reason_id'=>[1,2,0,999,0], 'rejection_reason_label'=>[' Preis & Prüfung ','Zu spät abgegeben','Neue Rückfrage','Unbekannt',' '], 'rejection_reason_sort'=>[-1,20,5,100], 'rejection_reason_active'=>[1=>1,2=>1]]);
trashSame(['Neue Rückfrage','Zu spät abgegeben','Keine Rückmeldung des Kunden'], array_column(Reasons::options($pdo), 'label'), 'Inactive excluded; active sort preserved');
trashSame('Preis & Prüfung', Reasons::options($pdo,false)[0]['label'], 'Inactive editable through full catalog');
trashSame([], Reasons::activeReason($pdo,1), 'Inactive ID rejected for new selection');
trashSame(['id'=>2,'label'=>'Zu spät abgegeben'], Reasons::activeReason($pdo,2), 'Active choice snapshot');
trashSame([], Reasons::activeReason($pdo,999), 'Missing choice');
trashSame($offerBefore, trashOffer($pdo,12), 'Catalog changes preserve historical offer reason ID/label/note');
$before = Reasons::options($pdo,false); $queries=$pdo->queries; Schema::ensure($pdo);
trashSame($queries,$pdo->queries,'One schema attempt per connection');
$second = statusFixture(); trashSame(3,count(Reasons::options($second)),'Second connection initializes independently');
$pdo->failure='SELECT id,label,sort_order,is_active'; trashSame([],Reasons::options($pdo),'Read failure returns empty choices');
$pdo->failure='UPDATE offer_rejection_reasons'; trashThrows(fn()=>Reasons::save($pdo,['rejection_reason_id'=>[1],'rejection_reason_label'=>['Änderung']]),'Test database failure');
$pdo->failure='';trashSame($before,Reasons::options($pdo,false),'Failed write does not change reasons');

$partial=statusFixture();$partial->failure='ALTER TABLE offers ADD COLUMN rejection_reason_label';Schema::ensure($partial);$partial->failure='';
$columns=$partial->query("SELECT name FROM pragma_table_info('offers')")->fetchAll(PDO::FETCH_COLUMN);
trashSame(true,in_array('rejection_reason_id',$columns,true),'Earlier DDL retained after failure');
trashSame(false,in_array('rejection_note',$columns,true),'Existing single-try DDL sequence stops on failure');
$queries=$partial->queries;Schema::ensure($partial);trashSame($queries,$partial->queries,'Failed first attempt is not retried on same connection');
$missing=new OfferStatusTestPdo();trashSame([],Reasons::options($missing),'No offers table follows existing caught DDL failure');

// An execute-time error retains the previous non-transactional behavior: earlier
// catalog rows stay saved, the failing row is rejected and the error propagates.
$pdo=statusFixture();Schema::ensure($pdo);
$pdo->exec("CREATE TRIGGER reject_reason BEFORE INSERT ON offer_rejection_reasons WHEN NEW.label='FAIL' BEGIN SELECT RAISE(ABORT,'reason-write-failed'); END");
try { Reasons::save($pdo,['rejection_reason_label'=>['Erste Änderung','FAIL'],'rejection_reason_active'=>[0=>1,1=>1]]); throw new RuntimeException('Expected trigger error'); }
catch(PDOException $e) { trashSame(true,str_contains($e->getMessage(),'reason-write-failed'),'Execute error propagated'); }
trashSame(true,in_array('Erste Änderung',array_column(Reasons::options($pdo),'label'),true),'Earlier writes keep original transaction semantics');
trashSame([],App\Core\Audit::$events,'Catalog does not invent new audit events');
echo "offer rejection catalog test passed\n";
