<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\FreightZoneLabelService as Labels;
use App\Services\FreightMatrixCatalogService as Catalog;

$pdo = $contactPdo;
$pdo->exec('CREATE TABLE freight_zone_model_zones (id INTEGER PRIMARY KEY,zone_model_id INTEGER,zone_number INTEGER,zone_name TEXT)');
$pdo->exec('CREATE TABLE freight_zone_model_plz_ranges (zone_id INTEGER,plz_from TEXT,plz_to TEXT,label TEXT,sort_order INTEGER)');
$pdo->exec("INSERT INTO freight_tariff_sets (id,zone_model_id) VALUES (51,6)");
foreach ([[801,50,1,'Zone 1'],[802,50,2,'Zone 2'],[803,50,3,'Größe & Süd'],[804,50,4,'Unpassender Name'],[805,51,1,'Zone 1'],[806,50,0,'Nord'],[810,50,10,'Zone 10']] as [$id,$set,$number,$name]) {
    freightPdfInsert('freight_tariff_zones',['id'=>$id,'tariff_set_id'=>$set,'zone_number'=>$number,'zone_name'=>$name,'sort_order'=>100]);
}
foreach ([['PLZ 080–085','080','085',1],['PLZ: 0002 - 0005','0002','0005',900],['PLZ 080-085','080','085',2],['Österreich','','',3],['österreich','','',4]] as [$label,$from,$to,$sort]) {
    freightPdfInsert('freight_tariff_zone_plz_ranges',['zone_id'=>801,'label'=>$label,'plz_from'=>$from,'plz_to'=>$to,'sort_order'=>$sort]);
}
foreach ([[501,5,1,'Zone 1'],[502,5,2,'2'],[503,5,3,'Größe & Süd'],[504,5,4,'Anderer Name'],[505,6,1,'Zone 1'],[506,5,0,'Zone Nord']] as [$id,$model,$number,$name]) {
    freightPdfInsert('freight_zone_model_zones',['id'=>$id,'zone_model_id'=>$model,'zone_number'=>$number,'zone_name'=>$name]);
    freightPdfInsert('freight_zone_model_plz_ranges',['zone_id'=>$id,'plz_from'=>'0'.$id,'plz_to'=>'0'.$id,'label'=>'','sort_order'=>1]);
}
$before = $pdo->query('SELECT * FROM freight_tariff_zone_plz_ranges')->fetchAll();
orderingAssertSame([801=>'0002-0005, 080-085, österreich',802=>'0502',803=>'0503',805=>'0505',806=>'0506'],Labels::forZones($pdo,[801,'801',802,803,804,805,806,0,999]),'PLZ precedence, deduplication, leading zeros, sorting or model boundaries changed.');
orderingAssertSame($before,$pdo->query('SELECT * FROM freight_tariff_zone_plz_ranges')->fetchAll(),'Label resolution changed stored ranges.');
orderingAssertSame([806,801,802,803,804,810],array_column(Catalog::zonesForSet($pdo,50),'id'),'Editor zone selection mixed matrices or sorted numbers lexically.');
orderingAssertSame([],Catalog::zonesForSet($pdo,99),'Unknown editor matrix acquired zones.');

// Use the passed connection, even if the ambient application PDO has data.
$other = new ServiceOptionsTestPdo();
orderingAssertSame([],Labels::forZones($other,[801]),'Label lookup ignored its explicit PDO connection.');
orderingAssertSame([],Labels::forZones($other,[]),'Empty zone selection failed without a schema.');

foreach ([
    [null,'0010','0020','0010-0020',10],
    [' PLZs: 008 – 009, PLZ 010 ',null,null,'008-009, 010',8],
    ['',null,'0007','0007',7],
    ['',null,null,'',999999999],
    ["\t\n,;:-PLZ 0001—0002:;",null,null,'0001-0002',1],
] as [$label,$from,$to,$expected,$sort]) {
    orderingAssertSame(['label'=>$expected,'sort'=>$sort],Labels::normalizeRangeLabel($label,$from,$to),'Historical range normalization changed.');
}

// Old installations may lack direct range storage; model fallback still works.
$pdo->exec('DROP TABLE freight_tariff_zone_plz_ranges');
orderingAssertSame([801=>'0501',802=>'0502'],Labels::forZones($pdo,[801,802]),'Missing direct-range table disabled model fallback.');
$pdo->exec('DROP TABLE freight_zone_model_plz_ranges');
orderingAssertSame([],Labels::forZones($pdo,[801,802]),'Missing model schema no longer gives an empty result.');

echo "freight zone label service test passed\n";
