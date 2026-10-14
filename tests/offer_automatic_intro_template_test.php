<?php
declare(strict_types=1);
require __DIR__.'/support/offer_text_template_bootstrap.php';
use App\Services\OfferTextTemplateService as Templates;
use App\Services\OfferBlockInstanceService as Instances;
$pdo = $contactPdo;
// Exercise the real creation path with the same intro and conflicting automatic
// text templates as production, then reopen and change the freight profile.
foreach (['title TEXT','page_hint TEXT','created_by INTEGER','created_at TEXT'] as $column) {
    $known=array_column($pdo->query('PRAGMA table_info(offer_block_instances)')->fetchAll(),'name');
    if(!in_array(explode(' ',$column)[0],$known,true))$pdo->query('ALTER TABLE offer_block_instances ADD COLUMN '.$column);
}
// This lightweight fixture has no auto-increment; emulate only generated IDs.
$pdo->exec('CREATE TRIGGER intro_fixture_id AFTER INSERT ON offer_block_instances WHEN NEW.id IS NULL BEGIN UPDATE offer_block_instances SET id=(SELECT COALESCE(MAX(id),0)+1 FROM offer_block_instances) WHERE rowid=NEW.rowid; END');
foreach ([['<p>{customer_salutation} Bibliothek Österreich</p>',[]],['',[]],['{"blocks":[{"type":"paragraph","data":{"text":"Bibliothek"}}]}',['auto_intro_template_profile'=>'daily_price']]] as [$content,$extra]) {
    $pdo->exec('DELETE FROM offer_block_instances WHERE offer_id=13');
    $library=['id'=>1,'code'=>'intro.signature','name'=>'Einleitung','default_title'=>'Einleitung','default_content'=>$content,'default_text_align'=>'justify','default_data_json'=>json_encode($extra+['custom'=>'retain'])];
    Instances::create($pdo,$library,13,10,104);
    $id=(int)$pdo->query('SELECT id FROM offer_block_instances WHERE offer_id=13')->fetchColumn();
    $loaded=textTemplateTestInstanceRow($id);
    orderingAssertSame($content,$loaded['content'],'Create failed to load the exact library standard.');
    foreach([false,true,false,true] as $daily){
        $pdo->exec('DELETE FROM offer_block_instances WHERE id=9000');
        textTemplateTestInstance(9000,13,$daily?45:3,$daily?'freight.spot':'freight.ftl');
        orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,13,104),'Maintenance reported a template replacement.');
        $actual=textTemplateTestInstanceRow($id);
        orderingAssertSame($loaded['content'],$actual['content'],'Reopen/profile change replaced library content.');
        orderingAssertSame($loaded['data_json'],$actual['data_json'],'Reopen/profile change replaced library metadata/alignment.');
    }
}
$other=textTemplateTestInstanceRow(201);$disabled=textTemplateTestInstanceRow(104);
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,10,104),'Daily content was replaced.');
contactRoleAssert(textTemplateTestInstanceRow(101)['edit_status']==='complete'&&textTemplateTestInstanceRow(102)['edit_status']==='complete'&&textTemplateTestInstanceRow(103)['edit_status']==='open','Daily status behavior changed.');
orderingAssertSame($other,textTemplateTestInstanceRow(201),'Other offer changed.');
orderingAssertSame($disabled,textTemplateTestInstanceRow(104),'Disabled block changed.');
$pdo->prepare('UPDATE offer_block_instances SET content=?,data_json=? WHERE id=101')->execute(['Individuell','{"auto_intro_template_profile":"daily_price","auto_intro_template_manually_edited":true,"text_align":"right"}']);
$manual=textTemplateTestInstanceRow(101);
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=103');
textTemplateTestInstance(105,10,3,'freight.ftl');
Templates::applyAutomaticIntro($pdo,10,42);
orderingAssertSame($manual,textTemplateTestInstanceRow(101),'Profile change overwrote manual content.');
$pdo->exec('DROP TABLE offer_text_templates');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=1 WHERE id=103');
$pdo->exec('UPDATE offer_block_instances SET is_enabled=0 WHERE id=105');
$pdo->exec("UPDATE offer_block_instances SET edit_status='open' WHERE id IN (101,102)");
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,10,43),'Absent text templates invented content.');
orderingAssertSame('Individuell',textTemplateTestInstanceRow(101)['content'],'Absent templates erased manual content.');
orderingAssertSame('complete',textTemplateTestInstanceRow(102)['edit_status'],'Absent templates prevented status maintenance.');
$pdo->query('ALTER TABLE offer_block_instances DROP COLUMN edit_status');
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,10,null),'Older schema triggered content changes.');
orderingAssertSame(0,Templates::applyAutomaticIntro($pdo,0,48),'Invalid offer triggered updates.');
echo "offer automatic intro: creation, empty/rich standards, repeated profile changes, manual preservation and daily status passed\n";
