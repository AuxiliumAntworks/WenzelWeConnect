<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferPdfDataService as Data;

// The existing contact-child maintenance is a separate boundary. Its failure
// must not prevent either of the real data queries below.
function ensure_contact_group_child_blocks_for_offer(int $offerId): void {
    $GLOBALS['pdfDataMaintenance'][] = $offerId;
    if (!empty($GLOBALS['pdfDataMaintenanceFailure'])) { throw new RuntimeException('Maintenance failed'); }
}

$pdo = $contactPdo;
foreach (['default_content TEXT'] as $column) { $pdo->query('ALTER TABLE offer_blocks ADD COLUMN '.$column); }
$pdo->exec('CREATE TABLE offer_block_groups (code TEXT PRIMARY KEY,default_number_prefix TEXT,sort_order INTEGER)');
$pdo->exec("INSERT INTO offer_block_groups VALUES ('custom','3',30),('cover','',0)");
$pdo->exec("INSERT INTO offer_blocks (id,name,code,block_type,default_data_json,default_text_align,group_code,default_display_number) VALUES (201,'Titel aus Bibliothek','custom.text','text','{}','justify','custom','3'),(202,'Deckblatt','cover.customer','text','{}','left','cover','')");
$insert = $pdo->prepare('INSERT INTO offer_block_instances (id,offer_id,block_id,block_code,title,is_enabled,sort_order,document_sort_order,display_number,group_code,data_json) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
foreach ([[401,10,201,'custom.text','Haupttext',1,10,30,'',''],[402,10,202,'cover.customer','Deckblatt',1,30,10,'99',''],[403,10,201,'custom.text','Deaktiviert',0,20,20,'',''],[404,11,201,'custom.text','Anderes Angebot',1,10,10,'','']] as $row) { $insert->execute([...$row,'{}']); }

// Required tariff schema plus the fields returned by the PDF join.
$tables = [
    'freight_tariff_sets'=>['id','name','country_code','zone_model_id','country_scope','tariff_basis','pallet_type_code','pallet_type_name','loading_equipment_code','loading_equipment_name','max_weight_from_kg','max_weight_to_kg','currency','is_active','is_default','pallet_height_cm','max_weight_kg'],
    'freight_zone_models'=>['id','country_code','name','sender_location_label','is_active'],
    'freight_tariff_zones'=>['id','tariff_set_id','zone_number','zone_name','description','sort_order'],
    'freight_tariff_price_rows'=>['id','tariff_set_id','pallet_count','row_label','sort_order'],
    'freight_tariff_prices'=>['id','tariff_set_id','zone_id','price_row_id','net_price'],
    'offer_freight_tariff_lines'=>['id','offer_id','block_instance_id','tariff_set_id','zone_id','price_row_id','pallet_count','net_price','quantity','net_total','sort_order'],
];
foreach ($tables as $table=>$columns) {
    $pdo->exec('CREATE TABLE '.$table.' ('.implode(',',array_map(static fn($column)=>$column.($column==='id'?' INTEGER PRIMARY KEY':' TEXT'),$columns)).')');
}
$pdo->exec("INSERT INTO freight_tariff_sets (id,name,country_code) VALUES (501,'Testtarif','AT')");
$pdo->exec("INSERT INTO freight_tariff_zones (id,zone_name,zone_number) VALUES (601,'Süd','1')");
$pdo->exec("INSERT INTO freight_tariff_price_rows (id,row_label) VALUES (701,'1 Palette')");
$pdo->exec("INSERT INTO offer_freight_tariff_lines (id,offer_id,tariff_set_id,zone_id,price_row_id,sort_order) VALUES (801,10,501,601,701,20),(802,10,501,601,701,10),(803,11,501,601,701,10)");

$rows = Data::rows($pdo,10);
orderingAssertSame([402,401],array_column($rows['blocks'],'id'),'PDF data lost ordering/enabled filtering or included another offer.');
orderingAssertSame('', $rows['blocks'][0]['display_number'], 'Cover acquired a section number.');
orderingAssertSame('custom', $rows['blocks'][1]['group_code'], 'Library group fallback was lost.');
orderingAssertSame('justify', $rows['blocks'][1]['default_text_align'], 'Default alignment was not loaded.');
orderingAssertSame([802,801],array_column($rows['freight'],'id'),'Freight rows lost their offer boundary or saved order.');
orderingAssertSame('Testtarif', $rows['freight'][0]['tariff_name'], 'Freight join lost tariff metadata.');
orderingAssertSame('Süd', $rows['freight'][0]['zone_name'], 'Freight join lost zone Unicode.');
$GLOBALS['pdfDataMaintenanceFailure']=true;
orderingAssertSame($rows,Data::rows($pdo,10),'Maintenance failure prevented PDF data loading.');
orderingAssertSame([10,10],$GLOBALS['pdfDataMaintenance'],'Positive offer did not invoke existing contact maintenance.');
orderingAssertSame(['blocks'=>[],'freight'=>[]],Data::rows($pdo,0),'Invalid offer returned data.');
orderingAssertSame([10,10],$GLOBALS['pdfDataMaintenance'],'Invalid offer invoked maintenance.');

// Missing optional legacy columns must keep both reads operational.
$pdo->query('ALTER TABLE offer_blocks DROP COLUMN default_text_align');
$pdo->query('ALTER TABLE offer_block_instances DROP COLUMN document_sort_order');
$legacy = Data::rows($pdo,10);
orderingAssertSame([402,401],array_column($legacy['blocks'],'id'),'Legacy schema lost canonical cover-first ordering.');
orderingAssertSame(null,$legacy['blocks'][0]['default_text_align'],'Legacy schema did not expose a nullable alignment.');
$pdo->exec('DROP TABLE freight_tariff_prices');
orderingAssertSame([],Data::rows($pdo,10)['freight'],'Incomplete tariff schema still produced freight rows.');
orderingAssertSame(2,count(Data::rows($pdo,10)['blocks']),'Tariff schema failure removed document blocks.');

$pdo->exec('CREATE TABLE customer_addresses (id INTEGER PRIMARY KEY,customer_id INTEGER,address_type TEXT,label TEXT,name TEXT,street TEXT,zip TEXT,city TEXT,country_code TEXT)');
$pdo->exec("INSERT INTO customer_addresses VALUES (901,10,'branch','Zweigstelle','Åland Depot','Teststraße 2','22100','Mariehamn','AX'),(902,11,'branch','Fremd','Other','X','1','Y','DE'),(903,10,'billing','Rechnung','Billing','X','1','Y','AT')");
$offer=pdfGenerationTestOffer();
$recipient=Data::recipientOffer($pdo,['customer_address_id'=>901]+$offer);
orderingAssertSame('Åland Depot',$recipient['customer_name'],'Offer branch was not used as recipient.');
orderingAssertSame('',$recipient['street_addition'],'Main-office address addition leaked into branch address.');
foreach([902,903,999] as $id) {
    $input=['customer_address_id'=>$id]+$offer;
    orderingAssertSame($input,Data::recipientOffer($pdo,$input),'Foreign or non-branch address changed the PDF recipient.');
}
orderingAssertSame('',Data::loadSecuringHtml($pdo,$offer),'Disabled load securing produced an appendix.');
contactRoleAssert(str_contains(Data::loadSecuringHtml($pdo,['show_load_securing'=>1,'load_securing_mode'=>'custom','load_securing_requirements'=>'Grüße & Schutz']+$offer),'Grüße &amp; Schutz'),'Load-securing appendix lost configured text or escaping.');
echo "offer PDF data service test passed\n";
