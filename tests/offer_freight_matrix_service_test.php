<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_matrix_bootstrap.php';

use App\Services\OfferFreightMatrixService as Matrix;
use App\Services\OfferFreightPdfDataService as PdfData;

matrixStorageSeed();
$pdo = $contactPdo;
$GLOBALS['pdfGenerationActor'] = 999;
orderingAssertSame(0,Matrix::materialize($pdo,0,50,120,77),'An invalid offer acquired freight lines.');
orderingAssertSame(0,Matrix::materialize($pdo,10,999,120,77,true),'An unknown tariff changed the offer.');
foreach ([[10,120,77],[10,220,78],[11,320,79],[10,0,80]] as [$offer,$block,$actor]) {
    orderingAssertSame(4,Matrix::materialize($pdo,$offer,50,$block,$actor),'Materialization lost a tariff cell.');
    orderingAssertSame(4,Matrix::lineCount($pdo,$offer,50,$block),'Offer/block line count changed.');
}
$before = matrixStorageState($pdo);
orderingAssertSame(0,Matrix::materialize($pdo,10,50,120,77),'Repeated materialization duplicated the offer matrix.');
orderingAssertSame($before,matrixStorageState($pdo),'Repeated materialization changed stored data.');
$lines = $pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id=120 ORDER BY sort_order')->fetchAll();
orderingAssertSame([0.0,-5.25,100.25,200.25],array_column($lines,'net_price'),'Cell prices, zero or negative prices changed.');
// The historical sort call without a block ID sorts all lines of that offer/tariff.
orderingAssertSame([10,40,70,100],array_column($lines,'sort_order'),'Historical offer-wide line sorting changed.');
orderingAssertSame([77],array_values(array_unique(array_column($lines,'created_by'))),'Materialization read the ambient actor.');
$basis = App\Services\OfferBlockInstanceService::data($pdo,120);
orderingAssertSame('125,5',$basis['freight_matrix_basis_pallet_length_cm'],'Stored offer length was overwritten.');
orderingAssertSame('85',$basis['freight_matrix_basis_pallet_width_cm'],'Assistant width fallback was lost.');
orderingAssertSame('Grüße',$basis['other'],'Unrelated block data was lost.');

$ids = [];
foreach ([[10,120,77],[10,220,78],[11,320,79],[10,0,80]] as [$offer,$block,$actor]) {
    $id = Matrix::syncSnapshot($pdo,$offer,50,$block,$actor);
    contactRoleAssert($id>0,'Snapshot creation failed.'); $ids[$block] = $id;
}
orderingAssertSame(4,count(array_unique($ids)),'Snapshots crossed offer/block boundaries.');
$matrix = $pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.$ids[120])->fetch();
orderingAssertSame(77,$matrix['created_by'],'Snapshot creation used the ambient actor.');
orderingAssertSame(1,(int)$matrix['tenant_id'],'Snapshot creation omitted the offer tenant.');
orderingAssertSame(180.25,(float)$matrix['height_cm'],'Snapshot decimal height changed.');
$otherSnapshots = $pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE offer_matrix_id<>'.$ids[120].' ORDER BY id')->fetchAll();
$pdo->exec("UPDATE offer_freight_tariff_lines SET net_price=123.45,from_text='Angebotszeile Größe' WHERE block_instance_id=120 AND price_row_id=701");
orderingAssertSame($ids[120],Matrix::syncSnapshot($pdo,10,50,120,88),'Updating an existing snapshot failed or created a duplicate.');
$matrix = $pdo->query('SELECT * FROM offer_freight_matrices WHERE id='.$ids[120])->fetch();
orderingAssertSame(88,$matrix['updated_by'],'Snapshot update lost the explicit actor.');
orderingAssertSame(77,$matrix['created_by'],'Snapshot update overwrote its author.');
orderingAssertSame(4,(int)$pdo->query('SELECT COUNT(*) FROM offer_freight_matrix_cells WHERE offer_matrix_id='.$ids[120])->fetchColumn(),'Repeated snapshot sync duplicated cells.');
orderingAssertSame($otherSnapshots,$pdo->query('SELECT * FROM offer_freight_matrix_cells WHERE offer_matrix_id<>'.$ids[120].' ORDER BY id')->fetchAll(),'Snapshot sync changed another offer/block.');
$pdo->exec('UPDATE freight_tariff_prices SET net_price=99999');
$rows = PdfData::customerMatrixRows($pdo,10,120,50);
orderingAssertSame([-5.25,0.0,123.45,123.45],(static function($r) { $p=array_map('floatval',array_column($r,'net_price')); sort($p); return $p; })($rows),'A later live tariff change replaced saved offer prices.');

$untouched = $pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll();
orderingAssertSame(1,Matrix::materialize($pdo,10,51,120,89,true),'Replacing the selected block failed.');
orderingAssertSame(0,Matrix::lineCount($pdo,10,50,120),'Replacement retained the previous tariff lines of the selected block.');
orderingAssertSame($untouched,$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NULL OR block_instance_id<>120 ORDER BY id')->fetchAll(),'Replacement changed another block, offer or historical unlinked lines.');
$withBlocks = $pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NOT NULL ORDER BY id')->fetchAll();
orderingAssertSame(1,Matrix::materialize($pdo,10,51,0,90,true),'Replacing historical unlinked lines failed.');
orderingAssertSame($withBlocks,$pdo->query('SELECT * FROM offer_freight_tariff_lines WHERE block_instance_id IS NOT NULL ORDER BY id')->fetchAll(),'Historical replacement changed explicit block lines.');

// Caller-owned transactions remain under caller control and can undo writes.
$before = matrixStorageState($pdo);
$pdo->beginTransaction();
Matrix::materialize($pdo,10,50,120,91,true);
Matrix::syncSnapshot($pdo,10,50,120,91);
contactRoleAssert($pdo->inTransaction(),'Matrix storage committed the caller transaction.');
$pdo->rollBack();
orderingAssertSame($before,matrixStorageState($pdo),'Caller rollback did not restore the previous matrix and block data.');
echo "offer freight matrix service test passed\n";
