<?php
declare(strict_types=1);
require __DIR__.'/support/offer_foundation_bootstrap.php';

use App\Services\OfferCloneService;

$p = foundationFixture();
$p->exec('CREATE TABLE offer_freight_tariff_lines (id INTEGER PRIMARY KEY,offer_id INTEGER,block_instance_id INTEGER,tariff_set_id INTEGER,net_price DECIMAL(12,2),created_by INTEGER)');
$p->exec('CREATE TABLE offer_freight_matrices (id INTEGER PRIMARY KEY,offer_id INTEGER,block_instance_id INTEGER,source_tariff_set_id INTEGER,name TEXT,is_customized INTEGER,created_by INTEGER)');
$p->exec('CREATE TABLE offer_freight_matrix_rows (id INTEGER PRIMARY KEY,offer_matrix_id INTEGER,source_price_row_id INTEGER,row_label TEXT,sort_order INTEGER)');
$p->exec('CREATE TABLE offer_freight_matrix_cells (id INTEGER PRIMARY KEY,offer_matrix_id INTEGER,offer_matrix_row_id INTEGER,source_offer_line_id INTEGER,source_zone_id INTEGER,zone_no INTEGER,price DECIMAL(12,2),currency TEXT)');
$p->exec('CREATE TABLE offer_freight_price_adjustments (id INTEGER PRIMARY KEY,offer_id INTEGER,block_instance_id INTEGER,offer_matrix_id INTEGER,tariff_set_id INTEGER,percent_value DECIMAL(10,4),amount_value DECIMAL(12,2),zone_numbers TEXT,note TEXT)');
// No live tariff catalog: only the saved offer prices may be used.
$p->exec("INSERT INTO offer_freight_tariff_lines VALUES (51,11,1,900,123.45,9)");
$p->exec("INSERT INTO offer_freight_matrices VALUES (61,11,1,900,'Österreich individuell',1,9),(62,11,2,NULL,'Eigene Matrix',1,9)");
$p->exec("INSERT INTO offer_freight_matrix_rows VALUES (71,61,901,'ab 11 EUP',10),(72,62,NULL,'Sondermaß',20)");
$p->exec("INSERT INTO offer_freight_matrix_cells VALUES (81,61,71,51,902,1,123.45,'EUR'),(82,61,71,NULL,903,2,0,'EUR'),(83,62,72,NULL,NULL,1,54.32,'EUR')");
$p->exec("INSERT INTO offer_freight_price_adjustments VALUES (91,11,1,61,900,5.5,2.5,'[1,2]','Vereinbart'),(92,11,NULL,NULL,900,3,NULL,'[1]','Gesamt')");
$p->exec('ALTER TABLE offer_freight_matrices ADD COLUMN parcel_country_layout TEXT');
$p->exec("UPDATE offer_freight_matrices SET parcel_country_layout='{\"version\":1,\"columns\":{\"8\":{\"kind\":\"collection\",\"weight_to_kg\":31.5}}}' WHERE id=61");

$loadingUnitSnapshot=[['code'=>'EUP','name'=>'Europalette','short_label'=>'EUP'],['code'=>'IBC','name'=>'IBC Container','short_label'=>'IBC']];
$blockData=json_decode($p->query('SELECT data_json FROM offer_block_instances WHERE id=1')->fetchColumn()?:'{}',true);
$blockData[App\Services\OfferFreightLoadingUnits::DATA]=$loadingUnitSnapshot;
$p->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=1')->execute([json_encode($blockData)]);
$tables = ['offers','offer_block_instances','offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells','offer_freight_price_adjustments'];
$snapshot = static function() use ($p, $tables): array {
    $result = [];
    foreach ($tables as $table) { $result[$table] = $p->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll(); }
    return $result;
};
$original = $snapshot();
$source = 11;
foreach (['version','version','duplicate'] as $mode) {
    $id = OfferCloneService::create($p, $source, 7, $mode);
    $blocks = $p->query('SELECT id FROM offer_block_instances WHERE offer_id='.$id.' ORDER BY sort_order,id')->fetchAll(PDO::FETCH_COLUMN);
    $matrices = $p->query('SELECT * FROM offer_freight_matrices WHERE offer_id='.$id.' ORDER BY id')->fetchAll();
    trashSame(2, count($matrices), 'Every matrix, including disabled block, copied');
    trashSame($blocks, array_column($matrices, 'block_instance_id'), 'Matrices belong to new blocks');
    trashSame(['Österreich individuell','Eigene Matrix'], array_column($matrices, 'name'), 'Saved names preserved');
    trashSame([900,null], array_column($matrices, 'source_tariff_set_id'), 'Catalog references preserved');
    trashSame([1,1], array_column($matrices, 'is_customized'), 'Customization preserved');
    trashSame([7,7], array_column($matrices, 'created_by'), 'Copy actor recorded');
    $matrixIds = implode(',', array_column($matrices, 'id'));
    $cells = $p->query('SELECT * FROM offer_freight_matrix_cells WHERE offer_matrix_id IN ('.$matrixIds.') ORDER BY id')->fetchAll();
    trashSame([123.45,0,54.32], array_column($cells, 'price'), 'Saved prices including zero preserved');
    $rows = $p->query('SELECT * FROM offer_freight_matrix_rows WHERE offer_matrix_id IN ('.$matrixIds.') ORDER BY id')->fetchAll();
    trashSame(['ab 11 EUP','Sondermaß'],array_column($rows,'row_label'),'Quantity prefix survives versions and copies');
    trashSame([$rows[0]['id'],$rows[0]['id'],$rows[1]['id']], array_column($cells, 'offer_matrix_row_id'), 'Cell row references remapped');
    $line = $p->query('SELECT * FROM offer_freight_tariff_lines WHERE offer_id='.$id)->fetch();
    trashSame([$line['id'],null,null], array_column($cells, 'source_offer_line_id'), 'Source line references remapped');
    trashSame($blocks[0], $line['block_instance_id'], 'Line block remapped');
    $copied=json_decode($p->query('SELECT data_json FROM offer_block_instances WHERE id='.(int)$blocks[0])->fetchColumn(),true);
    trashSame($loadingUnitSnapshot,$copied[App\Services\OfferFreightLoadingUnits::DATA],'Loading-unit snapshots survive copies and versions');
    $adjustments = $p->query('SELECT * FROM offer_freight_price_adjustments WHERE offer_id='.$id.' ORDER BY id')->fetchAll();
    trashSame([$matrices[0]['id'],null], array_column($adjustments, 'offer_matrix_id'), 'Matrix and offer-wide adjustments copied');
    trashSame([$blocks[0],null], array_column($adjustments, 'block_instance_id'), 'Adjustment blocks remapped');
    trashSame([5.5,2.5,'[1,2]','Vereinbart'], array_map(fn($key) => $adjustments[0][$key], ['percent_value','amount_value','zone_numbers','note']), 'Adjustment values preserved');
    trashSame($original['offer_freight_matrices'][0]['parcel_country_layout'], $p->query('SELECT parcel_country_layout FROM offer_freight_matrices WHERE offer_id='.(int)$id.' ORDER BY id LIMIT 1')->fetchColumn(), 'Parcel column metadata copied');
    $source = $id;
}
foreach (array_slice($tables, 2) as $table) {
    foreach ($original[$table] as $row) {
        trashSame($row, $p->query('SELECT * FROM '.$table.' WHERE id='.$row['id'])->fetch(), 'Source freight data untouched');
    }
}
$p->exec('UPDATE offer_freight_matrix_cells SET price=999 WHERE offer_matrix_id='.$matrices[0]['id']);
trashSame(123.45, $p->query('SELECT price FROM offer_freight_matrix_cells WHERE id=81')->fetchColumn(), 'Editing copy preserves original prices');
foreach ([false,true] as $outer) {
    $before = $snapshot();
    if ($outer) { $p->beginTransaction(); }
    $p->failure = 'INSERT INTO offer_freight_matrix_cells';
    trashThrows(fn() => OfferCloneService::create($p, 11, 7), 'Test database failure');
    $p->failure = '';
    trashSame($outer, $p->inTransaction(), 'Transaction ownership preserved');
    if ($outer) { $p->rollBack(); }
    trashSame($before, $snapshot(), 'Failed matrix copy rolls back entire new version');
}
$p->exec('UPDATE offer_freight_matrix_cells SET source_offer_line_id=999 WHERE id=81');
$before = $snapshot();
trashThrows(fn() => OfferCloneService::create($p, 11, 7), 'Frachtmatrix verweist auf Daten außerhalb des Ursprungsangebots.');
trashSame($before, $snapshot(), 'Invalid reference rolls back without cross-offer links');
echo "offer freight clone service test passed\n";
