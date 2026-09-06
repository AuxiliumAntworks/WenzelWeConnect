<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_initialization_bootstrap.php';
require __DIR__.'/support/offer_block_readiness_schema.php';

use App\Services\OfferBlockInstanceService as Instances;
use App\Services\OfferBlockTemplateService as Templates;

$pdo = contactInitTestPdo();
readinessTestSchema($pdo);
$pdo->query('ALTER TABLE offer_blocks ADD COLUMN structure_area_key TEXT');
$insert = $pdo->prepare('INSERT INTO offer_blocks (id,code,name,block_type,default_title,default_content,default_data_json,config_json,sort_order,is_active,is_required,structure_area_key) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
foreach ([
    [1,'intro.signature',30,1,1,'{"page_from":3}'],
    [2,'logistics.services',10,1,1,'{"page":2}'],
    [3,'terms.a',20,1,1,'{}'],
    [4,'custom.optional',5,1,0,'{}'],
    [5,'custom.inactive',1,0,1,'{}'],
] as [$id,$code,$sort,$active,$required,$config]) {
    $insert->execute([$id,$code,'Größe & Grüße '.$id,'text','','<p>ÄÖÜ</p>','{"keep":"Åland","text_align":"right"}',$config,$sort,$active,$required,'general']);
}
$ambient = instanceTestRows($contactPdo);
$GLOBALS['pdfGenerationActor'] = 999;
Instances::ensureDefaults($pdo,10,42);
$rows = instanceTestRows($pdo);
orderingAssertSame([2,3,1],array_column($rows,'block_id'),'Default selection lost required/active filtering or order.');
orderingAssertSame([10,20,30],array_column($rows,'sort_order'),'Default insertion positions changed.');
orderingAssertSame(['Seite 2',null,'ab Seite 3'],array_column($rows,'page_hint'),'Template page hints changed.');
orderingAssertSame([42,42,42],array_column($rows,'created_by'),'Defaults used ambient actor.');
orderingAssertSame('Åland',json_decode($rows[0]['data_json'],true)['keep'],'Initial defaults lost Unicode JSON.');
orderingAssertSame('right',json_decode($rows[0]['data_json'],true)['text_align'],'Initial defaults lost stored alignment.');
Instances::ensureDefaults($pdo,10,77);
orderingAssertSame($rows,instanceTestRows($pdo),'Repeated initialization duplicated or changed existing instances.');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE offer_id=10');
$disabled = instanceTestRows($pdo);
Instances::ensureDefaults($pdo,10,77);
orderingAssertSame($disabled,instanceTestRows($pdo),'Disabled existing instances triggered fresh defaults.');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=NULL WHERE offer_id=10');
$legacy = instanceTestRows($pdo);
Instances::ensureDefaults($pdo,10,77);
orderingAssertSame($legacy,instanceTestRows($pdo),'NULL-enabled existing instances triggered fresh defaults.');
$pdo->beginTransaction();
Instances::ensureDefaults($pdo,11,null);
orderingAssertSame(null,instanceTestRows($pdo)[3]['created_by'],'Nullable actor was replaced.');
orderingAssertSame(true,$pdo->inTransaction(),'Defaults committed the caller transaction.');
$pdo->rollBack();
orderingAssertSame($legacy,instanceTestRows($pdo),'Defaults escaped caller rollback.');
orderingAssertSame($ambient,instanceTestRows($contactPdo),'Initialization wrote to ambient connection.');

orderingAssertSame(['logistics.services'],Templates::mandatoryCodes(),'Mandatory template codes changed.');
$selected = [contactInitTestTemplate($pdo,'terms.a')];
$withMandatory = Templates::withMandatoryBlocks($pdo,$selected);
orderingAssertSame(['terms.a','logistics.services'],array_column($withMandatory,'code'),'Missing active mandatory block was not appended.');
orderingAssertSame($withMandatory,Templates::withMandatoryBlocks($pdo,$withMandatory),'Mandatory block was duplicated.');
$alias = [['library_code'=>'logistics.services','custom'=>'preserve']];
orderingAssertSame($alias,Templates::withMandatoryBlocks($pdo,$alias),'Legacy library code was not recognized.');
$pdo->exec("UPDATE offer_blocks SET is_active=0 WHERE code='logistics.services'");
orderingAssertSame($selected,Templates::withMandatoryBlocks($pdo,$selected),'Inactive mandatory catalog block was appended.');
$pdo->exec('DROP TABLE offer_locations');
Instances::ensureDefaults($pdo,12,42);
orderingAssertSame($legacy,instanceTestRows($pdo),'Incomplete base schema allowed default writes.');
$pdo->exec('CREATE TABLE offer_locations (id INTEGER PRIMARY KEY)');
$pdo->exec("CREATE TRIGGER reject_default BEFORE INSERT ON offer_block_instances BEGIN SELECT RAISE(ABORT,'write unavailable'); END");
$failed = false;
try { Instances::ensureDefaults($pdo,12,42); } catch (PDOException) { $failed = true; }
orderingAssertSame(true,$failed,'Default initialization swallowed its historical database exception.');
$pdo->exec('DROP TABLE offer_blocks');
orderingAssertSame($selected,Templates::withMandatoryBlocks($pdo,$selected),'Missing catalog discarded selected template items.');
echo "offer block initialization service test passed\n";
