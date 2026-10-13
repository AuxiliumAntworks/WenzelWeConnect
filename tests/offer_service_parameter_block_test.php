<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_instance_bootstrap.php';

use App\Services\OfferBlockInstanceService as Instances;

$pdo = instanceTestPdo();
$pdo->exec('CREATE TABLE offer_settings (setting_key TEXT PRIMARY KEY,setting_value TEXT,is_active INT)');
$texts=App\Services\OfferServiceParameterTexts::defaults();$texts['absolute']['text']='€ {betrag} pro Sendung';
$pdo->prepare('INSERT INTO offer_settings VALUES (?,?,1)')->execute([App\Services\OfferServiceParameterTexts::KEY,json_encode($texts)]);
$template=instanceTestTemplate(['code'=>'surcharge.additional_services']);
Instances::create($pdo,$template,10,110,77);
$row=instanceTestRows($pdo)[0];
$data=json_decode($row['data_json'],true);
orderingAssertSame($texts,$data['service_parameter_texts'],'New block misses parameter snapshot');
$pdo->exec('DELETE FROM offer_settings');
orderingAssertSame($texts,App\Services\OfferServiceParameterTexts::forBlock($row),'Stored block changes after settings update');
$pdo->beginTransaction();Instances::create($pdo,$template,10,120,77);$pdo->rollBack();
orderingAssertSame(1,count(instanceTestRows($pdo)),'Snapshot creation escapes caller transaction');
echo "offer service parameter block creation test passed\n";
