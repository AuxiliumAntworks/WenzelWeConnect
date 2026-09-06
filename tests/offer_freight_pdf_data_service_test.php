<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\OfferFreightPdfDataService as Data;

freightPdfSeed();
$pdo = $contactPdo;
foreach ([[10,120,1,100.25],[10,220,2,200.25],[11,320,3,300.25]] as [$offerId,$blockId,$matrixId,$price]) {
    orderingAssertSame($matrixId,Data::customerMatrixId($pdo,$offerId,$blockId,50),'Matrix selection crossed offer/block boundaries.');
    $rows = Data::rowsForBlock([freightPdfLine(['net_price'=>999])],freightPdfBlock($blockId,$offerId),['freight_tariff_set_id'=>50],$offerId);
    orderingAssertSame([$price],array_column($rows,'net_price'),'Snapshot did not precede legacy freight rows.');
    orderingAssertSame([$blockId],array_column($rows,'block_instance_id'),'Snapshot rows lost block ownership.');
    orderingAssertSame([$offerId],array_column($rows,'offer_id'),'Snapshot rows lost offer ownership.');
}
orderingAssertSame(0,Data::customerMatrixId($pdo,11,120,50),'A foreign offer matrix was selected.');
orderingAssertSame([],Data::rowsForBlock([],['id'=>0],[],10),'Invalid block acquired freight rows.');
orderingAssertSame([],Data::customerMatrixRows($pdo,0,120,50),'Invalid offer acquired a snapshot.');

freightPdfMatrix(4,10,null,60,['updated_at'=>'2026-09-06 13:00:00']);
freightPdfMatrix(5,10,0,60,['updated_at'=>'2026-09-06 14:00:00']);
orderingAssertSame(5,Data::customerMatrixId($pdo,10,450,60),'Unlinked historical matrix fallback lost recency ordering.');
orderingAssertSame(1,Data::customerMatrixId($pdo,10,120,60),'Legacy matrix displaced an explicit block assignment.');

// Exercise stored-row fallbacks without any materialized cells.
$pdo->beginTransaction();
try {
    $pdo->exec('DELETE FROM offer_freight_matrix_cells');
    $linked = freightPdfLine(['net_price'=>15]);
    $otherBlock = freightPdfLine(['block_instance_id'=>220,'net_price'=>25]);
    $global = freightPdfLine(['block_instance_id'=>0,'net_price'=>35]);
    $otherSet = freightPdfLine(['block_instance_id'=>null,'tariff_set_id'=>99,'net_price'=>45]);
    $block = freightPdfBlock();
    $rows = Data::rowsForBlock([$otherBlock,$global,$linked,$otherSet],$block,['freight_tariff_set_id'=>50],10);
    orderingAssertSame([15],array_column($rows,'net_price'),'Explicit freight lines lost precedence.');
    orderingAssertSame(['Snapshot 1'],array_column($rows,'customer_matrix_row_label'),'Snapshot row label was not applied to legacy lines.');
    $rows = Data::rowsForBlock([$otherBlock,$global,$otherSet],$block,['freight_tariff_set_id'=>50],10);
    orderingAssertSame([35],array_column($rows,'net_price'),'Same-matrix fallback included another matrix or block.');
    orderingAssertSame([120],array_column($rows,'block_instance_id'),'Historical row was not assigned to the requested PDF block.');
    $rows = Data::rowsForBlock([$otherBlock,$global,$otherSet],$block,[],10);
    orderingAssertSame([35,45],array_column($rows,'net_price'),'Parentless historical final fallback changed.');
    orderingAssertSame([],Data::rowsForBlock([$otherBlock],$block,[],10),'Another block supplied fallback prices.');
    orderingAssertSame([],Data::anyRowsForOffer(['freight'=>[$global]],[$block,freightPdfBlock(220)],10),'Ambiguous diagnostic fallback selected one of several blocks.');
    orderingAssertSame([35],array_column(Data::anyRowsForOffer(['freight'=>[$global]],[$block],10),'net_price'),'Single-block diagnostic fallback disappeared.');
    contactRoleAssert(Data::hasAnyCandidate(['freight'=>[$global]],[$block]) && !Data::hasAnyCandidate(['freight'=>[$global]],[$block,freightPdfBlock(220)]),'Native fallback eligibility changed.');
} finally { $pdo->rollBack(); }

// Labels from another system matrix must never overwrite this matrix.
$foreign = freightPdfLine(['tariff_set_id'=>99,'row_label'=>'Own row','zone_name'=>'Own zone']);
$labels = Data::applySystemMatrixLabels($pdo,[$foreign]);
orderingAssertSame('Own row',$labels[0]['row_label'],'Foreign system row label leaked into the offer.');
orderingAssertSame('Own zone',$labels[0]['zone_name'],'Foreign system zone label leaked into the offer.');

// Resolve historical zone numbers/names to PLZ ranges, retaining row and zone order.
$lines = [
    freightPdfLine(['zone_id'=>0,'zone_name'=>'','zone_number'=>1,'row_label'=>'WP · FP','price_row_id'=>703,'row_sort_order'=>3,'pallet_count'=>0]),
    freightPdfLine(['zone_id'=>0,'zone_name'=>'Nord & Süd','zone_number'=>0,'price_row_id'=>702,'row_label'=>'2 PAL','row_sort_order'=>2,'pallet_count'=>2]),
    freightPdfLine(),
    freightPdfLine(['block_instance_id'=>220,'net_price'=>999]),
];
$group = Data::matrixGroups($lines,120)['set_50'];
orderingAssertSame([701,702,703],array_keys($group['rows']),'Matrix row sorting changed.');
orderingAssertSame(['1','2','WP'],array_column($group['rows'],'label'),'Legacy row labels or WP cleanup changed.');
foreach ($group['zones'] as $zone) { orderingAssertSame('80-85',$zone['plz'],'Historical zone lookup lost its PLZ range.'); }
orderingAssertSame('Lademeter',Data::firstColumnLabel(['tariff_basis'=>'LDM']),'LDM column label changed.');
orderingAssertSame('Gewicht',Data::firstColumnLabel(['tariff_basis'=>'KG']),'Weight column label changed.');
orderingAssertSame('Sendung',Data::firstColumnLabel(['tariff_basis'=>'SHIPMENT']),'Shipment column label changed.');
orderingAssertSame('EU',Data::firstColumnLabel(['pallet_code'=>'EUP']),'Loading-unit short label was not resolved.');
orderingAssertSame('1,20',Data::cleanRowLabel('1.20 LDM',null,'LDM'),'LDM label formatting changed.');
orderingAssertSame('1,20',Data::cleanRowLabel('',120,'LDM'),'Historical LDM quantity fallback changed.');
orderingAssertSame('VP',Data::rowMode('WP · VP'),'Row-mode precedence changed.');
echo "offer freight PDF data service test passed\n";
