<?php
declare(strict_types=1);
require_once __DIR__.'/offer_pdf_generation_bootstrap.php';

// Only shared global formatting/PLZ/block-storage helpers remain in the front
// controller. All extracted freight selection and rendering use real classes.
(static function(): void {
    $source = (string)file_get_contents(__DIR__.'/../../public/index.php');
    foreach (['format_price_number','wenzel_offer_block_data_get_all','wenzel_ensure_freight_pallet_short_label_column',
        'wenzel_freight_pallet_height_label','wenzel_freight_pallet_dimensions_label','wenzel_freight_stackable_label',
        'wenzel_freight_basis_weight_label','wenzel_freight_basis_meta_from_block_data',
        'offer_normalize_plz_range_label','offer_zone_plz_labels','offer_plz_label_pdf_lines','offer_plz_label_pdf_text','offer_plz_label_pdf_html'] as $name) {
        if (function_exists($name)) { continue; }
        if (!preg_match('/^function '.preg_quote($name,'/').'\([^\n]*\n.*?^}\n/ms',$source,$match)) {
            throw new RuntimeException('Shared freight dependency missing: '.$name);
        }
        eval('use App\\Core\\Database; '.$match[0]);
    }
})();

// MySQL compatibility DDL is the boundary: the isolated SQLite schema is
// installed below, while every snapshot/catalog/label data query runs intact.
function wenzel_freight_offer_matrix_tables_ensure(PDO $pdo): void {
    foreach (['offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells'] as $table) {
        if (!db_table_exists($pdo,$table)) { throw new RuntimeException('Missing fixture table: '.$table); }
    }
}

$contactPdo->exec('CREATE TABLE offer_freight_matrices (id INTEGER PRIMARY KEY,offer_id INTEGER,block_instance_id INTEGER,source_tariff_set_id INTEGER,zone_model_id INTEGER,name TEXT,origin_label TEXT,destination_label TEXT,price_basis TEXT,load_unit_code TEXT,load_unit_name TEXT,height_cm TEXT,weight_from_kg TEXT,weight_to_kg TEXT,stackable TEXT,valid_from TEXT,valid_to TEXT,currency TEXT,updated_at TEXT)');
$contactPdo->exec('CREATE TABLE offer_freight_matrix_rows (id INTEGER PRIMARY KEY,offer_matrix_id INTEGER,source_price_row_id INTEGER,row_label TEXT,pallet_count INTEGER,sort_order INTEGER)');
$contactPdo->exec('CREATE TABLE offer_freight_matrix_cells (id INTEGER PRIMARY KEY,offer_matrix_id INTEGER,offer_matrix_row_id INTEGER,source_zone_id INTEGER,source_offer_line_id INTEGER,zone_no INTEGER,zone_label TEXT,price REAL,currency TEXT)');
$contactPdo->exec('CREATE TABLE freight_tariff_sets (id INTEGER PRIMARY KEY,zone_model_id INTEGER,max_weight_from_kg TEXT,max_weight_to_kg TEXT,max_weight_kg TEXT,pallet_length_cm TEXT,pallet_width_cm TEXT)');
$contactPdo->exec('CREATE TABLE freight_tariff_price_rows (id INTEGER PRIMARY KEY,tariff_set_id INTEGER,row_label TEXT,pallet_count INTEGER,sort_order INTEGER,price REAL)');
$contactPdo->exec('CREATE TABLE freight_tariff_zones (id INTEGER PRIMARY KEY,tariff_set_id INTEGER,zone_name TEXT,zone_number INTEGER,description TEXT,sort_order INTEGER)');
$contactPdo->exec('CREATE TABLE freight_tariff_zone_plz_ranges (zone_id INTEGER,country_code TEXT,plz_from TEXT,plz_to TEXT,label TEXT,sort_order INTEGER)');
$contactPdo->exec('CREATE TABLE freight_zone_models (id INTEGER PRIMARY KEY,name TEXT)');
$contactPdo->exec('CREATE TABLE freight_pallet_types (code TEXT PRIMARY KEY,name TEXT,short_label TEXT,length_cm TEXT,width_cm TEXT)');
$contactPdo->exec("INSERT INTO freight_pallet_types VALUES ('EUP','Global pallet','EU','999','999')");
$contactPdo->exec("INSERT INTO freight_tariff_sets VALUES (50,5,'9000','9999','9999','999','999')");
$contactPdo->exec("INSERT INTO freight_zone_models VALUES (5,'Österreich & Süd')");

function freightPdfInsert(string $table, array $data): void {
    $stmt = App\Core\Database::pdo()->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($data)).') VALUES ('.implode(',',array_fill(0,count($data),'?')).')');
    $stmt->execute(array_values($data));
}

function freightPdfMatrix(int $id, int $offerId, ?int $blockId, int $setId = 50, array $extra = []): void {
    freightPdfInsert('offer_freight_matrices',$extra + [
        'id'=>$id,'offer_id'=>$offerId,'block_instance_id'=>$blockId,'source_tariff_set_id'=>$setId,
        'zone_model_id'=>5,'name'=>'Angebotsmatrix '.$id,'origin_label'=>'AT','destination_label'=>'Österreich',
        'price_basis'=>'PAL','load_unit_code'=>'EUP','load_unit_name'=>'Europalette Angebot',
        'height_cm'=>'180','weight_from_kg'=>'0','weight_to_kg'=>'800','stackable'=>'ja',
        'valid_from'=>'2026-09-01','valid_to'=>'2026-09-30','currency'=>'EUR','updated_at'=>'2026-09-06 12:00:00',
    ]);
}

function freightPdfCell(int $matrixId, int $rowId, int $zoneNo, float $price, int $sourceZoneId = 0, string $label = '', string $currency = 'EUR'): void {
    freightPdfInsert('offer_freight_matrix_cells',[
        'offer_matrix_id'=>$matrixId,'offer_matrix_row_id'=>$rowId,'source_zone_id'=>$sourceZoneId,
        'source_offer_line_id'=>0,'zone_no'=>$zoneNo,'zone_label'=>$label ?: 'Zone '.$zoneNo,'price'=>$price,'currency'=>$currency,
    ]);
}

function freightPdfLine(array $extra = []): array {
    return $extra + ['offer_id'=>10,'block_instance_id'=>120,'tariff_set_id'=>50,'price_row_id'=>701,
        'zone_id'=>801,'zone_number'=>1,'zone_name'=>'Nord','zone_sort_order'=>1,'row_sort_order'=>1,
        'row_label'=>'1 PAL · FP','pallet_count'=>1,'tariff_basis'=>'PAL','pallet_type_code'=>'EUP',
        'pallet_type_name'=>'Europalette','net_price'=>1457.65,'currency'=>'EUR'];
}

function freightPdfBlock(int $id = 120, int $offerId = 10, array $data = [], array $extra = []): array {
    return pdfDocumentTestBlock('freight.table','Fracht Österreich','freight_table',$data + ['freight_tariff_set_id'=>50],$extra + [
        'id'=>$id,'offer_id'=>$offerId,'display_number'=>'1','content'=>'',
    ]);
}

function freightPdfSeed(): void {
    foreach ([[1,10,120],[2,10,220],[3,11,320]] as [$matrix,$offer,$block]) {
        freightPdfMatrix($matrix,$offer,$block);
        freightPdfInsert('offer_freight_matrix_rows',['id'=>$matrix*100,'offer_matrix_id'=>$matrix,'source_price_row_id'=>701,'row_label'=>'Snapshot '.$matrix,'pallet_count'=>1,'sort_order'=>1]);
        freightPdfCell($matrix,$matrix*100,1,$matrix*100+0.25,801);
    }
    freightPdfInsert('freight_tariff_price_rows',['id'=>701,'tariff_set_id'=>50,'row_label'=>'1 EUP','pallet_count'=>1,'sort_order'=>1,'price'=>9999]);
    freightPdfInsert('freight_tariff_zones',['id'=>801,'tariff_set_id'=>50,'zone_name'=>'Nord & Süd','zone_number'=>1,'description'=>'Österreich','sort_order'=>1]);
    freightPdfInsert('freight_tariff_zone_plz_ranges',['zone_id'=>801,'country_code'=>'AT','plz_from'=>'80','plz_to'=>'85','label'=>'PLZ 80-85','sort_order'=>1]);
    logisticsTestBlock(120,'freight.table',['freight_matrix_assistant_length_cm'=>'120','freight_matrix_assistant_width_cm'=>'80'],0,10);
    logisticsTestBlock(220,'freight.table',['freight_matrix_basis_pallet_length_cm'=>'110','freight_matrix_basis_pallet_width_cm'=>'75'],0,10);
    logisticsTestBlock(320,'freight.table',['freight_matrix_basis_pallet_length_cm'=>'90','freight_matrix_basis_pallet_width_cm'=>'60'],0,11);
}

function freightPdfGrid(int $zoneCount, int $rowCount, int $blockId = 120, int $setId = 50): array {
    $lines = [];
    for ($r=1; $r<=$rowCount; $r++) {
        for ($z=1; $z<=$zoneCount; $z++) {
            $lines[] = freightPdfLine(['block_instance_id'=>$blockId,'tariff_set_id'=>$setId,
                'zone_id'=>8000+$z,'zone_number'=>$z,'zone_name'=>'Zone '.$z,'zone_sort_order'=>$z,
                'price_row_id'=>7000+$r,'row_sort_order'=>$r,'pallet_count'=>$r,
                'customer_matrix_row_label'=>sprintf('Zeile %03d',$r),'net_price'=>1457.65]);
        }
    }
    return $lines;
}
