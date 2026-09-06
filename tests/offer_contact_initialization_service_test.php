<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_initialization_bootstrap.php';

use App\Services\OfferContactBlockService as Contact;
use App\Services\OfferBlockInstanceService as Instance;

$GLOBALS['pdfGenerationActor'] = 999;
$ambient = instanceTestRows($contactPdo);
foreach ([true,false] as $optional) {
    $pdo = contactInitTestPdo($optional);
    contactInitTestCatalog($pdo);
    $groupId = contactInitTestInstance($pdo,'wenzel.contact_group',10,['custom'=>'Grüße & Åland','contact_child_ids'=>[999]]);
    $foreignId = contactInitTestInstance($pdo,'wenzel.contact_placeholder',11);
    $foreign = instanceTestRows($pdo)[1];
    Contact::ensureChildren($pdo,10,42);
    $rows = instanceTestRows($pdo);
    orderingAssertSame(5,count($rows),'Missing contact children were not created.');
    $children = array_slice($rows,2);
    orderingAssertSame(['wenzel.contact_placeholder','wenzel.contact_persons_placeholder','wenzel.booking_contact_placeholder'],array_column($children,'block_code'),'Child creation order changed.');
    orderingAssertSame([42,42,42],array_column($children,'created_by'),'Child creation lost the explicit actor.');
    orderingAssertSame([110,120,130],array_column($children,'sort_order'),'Child sort order changed.');
    if ($optional) { orderingAssertSame(['complete','open','complete'],array_column($children,'edit_status'),'Initial contact status changed.'); }
    $data = Instance::data($pdo,$groupId);
    orderingAssertSame(array_column($children,'id'),$data['contact_child_ids'],'Group did not receive the created child IDs.');
    orderingAssertSame('Grüße & Åland',$data['custom'],'Unrelated Unicode data was lost.');
    orderingAssertSame(true,$data['contact_child_ids_touched'],'Group selection was not marked as initialized.');
    orderingAssertSame(7,$rows[0]['updated_by'],'Group JSON update changed the historical actor behavior.');
    Contact::ensureChildren($pdo,10,88);
    orderingAssertSame($rows,instanceTestRows($pdo),'Repeated initialization duplicated or changed instances.');
    orderingAssertSame($foreign,instanceTestRows($pdo)[1],'Child maintenance crossed the offer boundary.');
}
orderingAssertSame($ambient,instanceTestRows($contactPdo),'Contact initialization used the ambient instance store.');

$pdo = contactInitTestPdo();
contactInitTestCatalog($pdo);
$oldGroup = contactInitTestInstance($pdo,'wenzel.contact_group',10,['custom'=>'older group']);
$group = contactInitTestInstance($pdo,'wenzel.contact_group',10,['contact_child_suppressed_sources'=>['company_contact'],'custom'=>'keep']);
$disabled = contactInitTestInstance($pdo,'wenzel.contact_persons_placeholder',10,[],0);
$beforeOld = Instance::data($pdo,$oldGroup);
Contact::ensureChildren($pdo,10,null);
$rows = instanceTestRows($pdo);
orderingAssertSame(4,count($rows),'Suppressed or disabled children were recreated.');
orderingAssertSame('wenzel.booking_contact_placeholder',$rows[3]['block_code'],'Allowed booking child is missing.');
orderingAssertSame(null,$rows[3]['created_by'],'Nullable actor was replaced with the current user.');
orderingAssertSame($beforeOld,Instance::data($pdo,$oldGroup),'An older contact group was modified.');
orderingAssertSame([$rows[3]['id']],Instance::data($pdo,$group)['contact_child_ids'],'Disabled or suppressed child was selected.');

// The first active child wins even if a disabled duplicate also exists.
$active = contactInitTestInstance($pdo,'wenzel.contact_persons_placeholder');
contactInitTestInstance($pdo,'wenzel.contact_persons_placeholder');
Contact::ensureChildren($pdo,10,42);
orderingAssertSame([$active,$rows[3]['id']],Instance::data($pdo,$group)['contact_child_ids'],'Existing active child selection changed.');

// Template exclusions persist when maintenance runs again. Other offers and JSON survive.
$templates = [contactInitTestTemplate($pdo,'wenzel.contact_group'),contactInitTestTemplate($pdo,'wenzel.contact_persons_placeholder')];
Contact::applyTemplateSelection($pdo,10,$templates);
$data = Instance::data($pdo,$group);
orderingAssertSame(['company_contact','booking_contact'],$data['contact_child_suppressed_sources'],'Template exclusions were not stored.');
orderingAssertSame([$active],$data['contact_child_ids'],'Template selection included an excluded source.');
orderingAssertSame('keep',$data['custom'],'Template application lost unrelated JSON.');
Contact::ensureChildren($pdo,10,42);
orderingAssertSame($data,Instance::data($pdo,$group),'Maintenance reversed explicit template exclusions.');
$before = instanceTestRows($pdo);
Contact::applyTemplateSelection($pdo,10,[]);
Contact::applyTemplateSelection($pdo,11,$templates);
Contact::applyTemplateSelection($pdo,0,$templates);
Contact::ensureChildren($pdo,0,42);
orderingAssertSame($before,instanceTestRows($pdo),'Invalid or absent template group changed instances.');

// Preserve the different legacy NULL-enabled rules: template selection accepts
// NULL-enabled groups/children, automatic creation requires an active group.
$pdo = contactInitTestPdo();
contactInitTestCatalog($pdo);
$group = contactInitTestInstance($pdo,'wenzel.contact_group',10,[],null);
$child = contactInitTestInstance($pdo,'wenzel.contact_persons_placeholder',10,[],null);
$before = instanceTestRows($pdo);
Contact::ensureChildren($pdo,10,42);
orderingAssertSame($before,instanceTestRows($pdo),'NULL-enabled group triggered automatic creation.');
Contact::applyTemplateSelection($pdo,10,$templates);
orderingAssertSame([$child],Instance::data($pdo,$group)['contact_child_ids'],'Template selection lost legacy NULL-enabled instances.');

$pdo = contactInitTestPdo();
contactInitTestCatalog($pdo);
$group = contactInitTestInstance($pdo,'wenzel.contact_group');
$pdo->prepare('UPDATE offer_block_instances SET data_json=? WHERE id=?')->execute(['malformed',$group]);
$pdo->exec("UPDATE offer_blocks SET is_active=0 WHERE code='wenzel.contact_persons_placeholder'");
$before = contactInitTestState($pdo);
$pdo->beginTransaction();
Contact::ensureChildren($pdo,10,42);
orderingAssertSame(3,count(instanceTestRows($pdo)),'Inactive catalog template was instantiated.');
Contact::applyTemplateSelection($pdo,10,$templates);
orderingAssertSame(true,$pdo->inTransaction(),'Contact initialization committed the caller transaction.');
$pdo->rollBack();
orderingAssertSame($before,contactInitTestState($pdo),'Contact initialization escaped caller rollback.');
$pdo->exec("CREATE TRIGGER reject_child_insert BEFORE INSERT ON offer_block_instances BEGIN SELECT RAISE(ABORT,'child unavailable'); END");
Contact::ensureChildren($pdo,10,42);
orderingAssertSame(1,count(instanceTestRows($pdo)),'Child insert failure escaped containment.');
$pdo->exec("CREATE TRIGGER reject_selection_update BEFORE UPDATE ON offer_block_instances BEGIN SELECT RAISE(ABORT,'selection unavailable'); END");
$failed = false;
try { Contact::applyTemplateSelection($pdo,10,$templates); } catch (PDOException) { $failed = true; }
orderingAssertSame(true,$failed,'Explicit template selection swallowed its historical database exception.');
$pdo->exec('DROP TABLE offer_block_instances');
Contact::ensureChildren($pdo,10,42);
Contact::applyTemplateSelection($pdo,10,$templates);
echo "offer contact initialization service test passed\n";
