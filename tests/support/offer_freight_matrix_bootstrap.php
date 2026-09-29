<?php
declare(strict_types=1);
require_once __DIR__.'/offer_freight_pdf_bootstrap.php';

$contactPdo->query('ALTER TABLE offers ADD COLUMN tenant_id INTEGER');
$contactPdo->exec('UPDATE offers SET tenant_id=1');

// Matrix writes use the real OfferBlockInstanceService for stored JSON values.
foreach ([
    'freight_tariff_sets'=>['name TEXT','country_code TEXT','country_scope TEXT','pallet_type_code TEXT','pallet_type_name TEXT','loading_equipment_code TEXT','loading_equipment_name TEXT','pallet_height_cm TEXT','stackable TEXT','is_stackable TEXT','tariff_basis TEXT','currency TEXT','valid_from TEXT','valid_to TEXT','description TEXT','is_active INTEGER','origin_label TEXT'],
    'freight_tariff_price_rows'=>['weight_from_kg REAL','weight_to_kg REAL','info_text TEXT'],
    'freight_zone_models'=>['sender_location_label TEXT'],
] as $table=>$columns) {
    foreach ($columns as $column) { $contactPdo->query('ALTER TABLE '.$table.' ADD COLUMN '.$column); }
}
$contactPdo->exec('CREATE TABLE freight_tariff_prices (id INTEGER PRIMARY KEY,tariff_set_id INTEGER,price_row_id INTEGER,zone_id INTEGER,net_price REAL,currency TEXT,created_at TEXT,updated_at TEXT)');
$contactPdo->exec('CREATE TABLE offer_freight_tariff_lines (id INTEGER PRIMARY KEY AUTOINCREMENT,offer_id INTEGER,block_instance_id INTEGER,tariff_set_id INTEGER,zone_id INTEGER,price_row_id INTEGER,pallet_count INTEGER,route_label TEXT,from_text TEXT,to_text TEXT,net_price REAL,quantity REAL,net_total REAL,note TEXT,sort_order INTEGER,created_by INTEGER,updated_by INTEGER,created_at TEXT,updated_at TEXT)');

function matrixStorageSeed(): void {
    $pdo = App\Core\Database::pdo();
    $pdo->exec("UPDATE freight_tariff_sets SET name='Tarif Österreich', country_code='AT',country_scope='Süd',pallet_type_code='EUP',pallet_type_name='Europalette',tariff_basis='PAL',pallet_height_cm='180,25',max_weight_from_kg='0',max_weight_to_kg='800',stackable='ja',is_active=1,currency='EUR',valid_from='2026-09-01',valid_to='2026-09-30',description='Grüße & Größe' WHERE id=50");
    $pdo->exec("UPDATE freight_zone_models SET sender_location_label='Graz' WHERE id=5");
    freightPdfInsert('freight_tariff_sets',['id'=>51,'name'=>'Zweiter Tarif','country_code'=>'DE','is_active'=>1,'tariff_basis'=>'KG']);
    foreach ([[701,50,1,'1 EUP',20],[702,50,2,'2 EUP',10],[711,51,1,'100 KG',10]] as [$id,$set,$pallets,$label,$sort]) {
        freightPdfInsert('freight_tariff_price_rows',['id'=>$id,'tariff_set_id'=>$set,'pallet_count'=>$pallets,'row_label'=>$label,'sort_order'=>$sort,'info_text'=>'Hinweis Größe']);
    }
    foreach ([[801,50,1,'Nord'],[802,50,2,'Süd'],[811,51,1,'Deutschland']] as [$id,$set,$number,$label]) {
        freightPdfInsert('freight_tariff_zones',['id'=>$id,'tariff_set_id'=>$set,'zone_number'=>$number,'zone_name'=>$label,'sort_order'=>$number]);
    }
    foreach ([[901,50,701,801,100.25],[902,50,701,802,200.25],[903,50,702,801,0],[904,50,702,802,-5.25],[911,51,711,811,300]] as [$id,$set,$row,$zone,$price]) {
        freightPdfInsert('freight_tariff_prices',['id'=>$id,'tariff_set_id'=>$set,'price_row_id'=>$row,'zone_id'=>$zone,'net_price'=>$price,'currency'=>'EUR']);
    }
    logisticsTestBlock(120,'freight.table',['freight_matrix_basis_pallet_length_cm'=>'125,5','freight_matrix_assistant_length_cm'=>'999','freight_matrix_assistant_width_cm'=>'85','other'=>'Grüße'],0,10);
    logisticsTestBlock(220,'freight.table',['freight_matrix_basis_pallet_length_cm'=>'110','freight_matrix_basis_pallet_width_cm'=>'75'],0,10);
    logisticsTestBlock(320,'freight.table',['freight_matrix_basis_pallet_length_cm'=>'90','freight_matrix_basis_pallet_width_cm'=>'60'],0,11);
}
function matrixStorageState(PDO $pdo): array {
    $state = [];
    foreach (['offer_freight_tariff_lines','offer_freight_matrices','offer_freight_matrix_rows','offer_freight_matrix_cells','offer_block_instances'] as $table) {
        $state[$table] = $pdo->query('SELECT * FROM '.$table.' ORDER BY id')->fetchAll();
    }
    return $state;
}
