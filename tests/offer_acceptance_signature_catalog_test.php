<?php
declare(strict_types=1);
namespace App\Services {
    function redirect(string $url): never { throw new \RuntimeException('TEST_REDIRECT:'.$url); }
}
namespace {
require __DIR__.'/support/offer_contact_initialization_bootstrap.php';
$pdo=contactInitTestPdo();
$pdo->query('ALTER TABLE offer_blocks ADD COLUMN created_by INTEGER');
$pdo->query('ALTER TABLE offer_blocks ADD COLUMN updated_by INTEGER');
$pdo->query('ALTER TABLE offer_blocks ADD COLUMN structure_area_key TEXT');
$pdo->exec("INSERT INTO offer_block_categories VALUES (1,'terms'),(2,'contact')");
$pdo->exec("INSERT INTO offer_block_groups (code,name,sort_order,is_active,default_number_prefix) VALUES ('terms','Bedingungen',10,1,'')");
$pdo->exec('CREATE TABLE offer_block_sector_map(block_id INTEGER,sector_code TEXT,sort_order INTEGER,created_at TEXT,updated_at TEXT)');
$action=new App\Services\OfferBlockCatalogActionService();
foreach(['acceptance_signature','free_text','acceptance_signature'] as $kind) {
    $_POST=['action'=>'create_block','new_block_kind'=>$kind,'new_block_name'=>'','new_block_group_code'=>'terms','new_block_sector_codes'=>['general']];
    try{$action->handle($pdo);throw new LogicException('Missing redirect');}
    catch(RuntimeException $error){if(!str_starts_with($error->getMessage(),'TEST_REDIRECT:/system/offers/blocks/?edit='))throw $error;}
}
$rows=$pdo->query('SELECT * FROM offer_blocks ORDER BY id')->fetchAll();
contactRoleAssert(count($rows)===3,'Catalog creation failed.');
contactRoleAssert($rows[0]['name']==='Schriftliche Angebotsannahme' && $rows[0]['is_required']===0,'Default title or optional status incorrect.');
contactRoleAssert(App\Services\OfferBlockEditorRegistry::kind($rows[0])==='acceptance_signature','Saved config did not restore kind.');
contactRoleAssert(App\Services\OfferBlockEditorRegistry::kind($rows[1])==='free_text' && $rows[1]['name']==='Neuer Freitext','Existing creation changed.');
contactRoleAssert($rows[0]['category_id']===2 && $rows[0]['group_code']==='acceptance_signature','Signature catalog is not assigned to contact.');
contactRoleAssert($rows[2]['code']===$rows[0]['code'].'_2','Repeat creation lost unique code.');
contactRoleAssert($pdo->query('SELECT COUNT(*) FROM offer_block_instances')->fetchColumn()===0,'Catalog creation modified existing offers.');
$_POST=['action'=>'save_block','id'=>$rows[0]['id'],'block_name'=>'Annahme Kunde und Mandant','block_code'=>$rows[0]['code'],'group_code'=>'terms','structure_area_key'=>'general','default_title'=>'Schriftliche Annahme','default_content'=>'','is_active'=>'1','is_repeatable'=>'1','sector_codes'=>['general']];
try{$action->handle($pdo);throw new LogicException('Missing redirect');}
catch(RuntimeException $error){if(!str_starts_with($error->getMessage(),'TEST_REDIRECT:'))throw $error;}
$saved=$pdo->query('SELECT * FROM offer_blocks WHERE id=1')->fetch();
contactRoleAssert(App\Services\OfferBlockEditorRegistry::kind($saved)==='acceptance_signature' && $saved['default_title']==='Schriftliche Annahme','Saving the catalog changed its type or lost the title.');
App\Services\OfferBlockInstanceService::create($pdo,$saved,10,100,77);
$stored=instanceTestRows($pdo)[0];
contactRoleAssert(App\Services\OfferBlockEditorRegistry::kind($stored+['config_json'=>$rows[0]['config_json']])==='acceptance_signature','Created instance cannot be rendered.');
contactRoleAssert(count($pdo->query('SELECT * FROM offer_block_sector_map')->fetchAll())===3,'Existing sector mapping failed.');
echo "PASS: actual catalog creation, default name, duplicate code, sector storage, optional instance, unchanged free-text creation.\n";
}
