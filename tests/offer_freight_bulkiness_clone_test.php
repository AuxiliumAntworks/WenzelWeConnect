<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_clone_service_test.php';
$p->exec('UPDATE offer_freight_matrix_cells SET source_offer_line_id=51 WHERE id=81');
$p->exec('ALTER TABLE offer_freight_matrices ADD COLUMN bulkiness_rules_json TEXT');
$json='[{"kg":"1750","unit":"ldm"},{"kg":"333.5","unit":"cbm"},{"text":"bis 1.750 kg / Stellplatz"}]';
$p->prepare('UPDATE offer_freight_matrices SET bulkiness_rules_json=? WHERE id=61')->execute([$json]);
foreach(['version','duplicate'] as $mode){
 $id=App\Services\OfferCloneService::create($p,11,7,$mode);
 trashSame($json,$p->query('SELECT bulkiness_rules_json FROM offer_freight_matrices WHERE offer_id='.$id.' ORDER BY id LIMIT 1')->fetchColumn(),'Bulkiness copied unchanged');
}
echo "Bulkiness copy/version retains offer-owned rows\n";
