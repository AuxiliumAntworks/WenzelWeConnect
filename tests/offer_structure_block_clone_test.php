<?php
declare(strict_types=1);
require __DIR__.'/offer_clone_service_test.php';
$p->failure='';
$p->exec('ALTER TABLE offers ADD COLUMN version_root_id INTEGER NULL');
$p->exec('ALTER TABLE wenzel_contacts ADD COLUMN email TEXT');
$p->exec('ALTER TABLE offer_block_instances ADD COLUMN structure_fixed_area_key TEXT NULL');
$p->exec("UPDATE offer_block_instances SET structure_fixed_area_key='road_freight' WHERE offer_id=11 AND is_enabled=1");
foreach (['version','duplicate'] as $mode) {
$cloned=App\Services\OfferCloneService::create($p,11,7,$mode);
$copies=$p->query('SELECT structure_fixed_area_key,is_enabled FROM offer_block_instances WHERE offer_id='.(int)$cloned.' ORDER BY is_enabled DESC')->fetchAll();
trashSame('road_freight',$copies[0]['structure_fixed_area_key'],'New version must retain insertion snapshot');
trashSame(null,$copies[1]['structure_fixed_area_key'],'Legacy block without snapshot stays legacy');
}
echo "PASS: version/copy preserves insertion snapshot and legacy null.\n";
