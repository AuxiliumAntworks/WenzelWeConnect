<?php
declare(strict_types=1);
require __DIR__.'/support/offer_contact_roles_bootstrap.php';

use App\Services\OfferContactRoleService as Role;
use App\Services\OfferContactAreaService as Area;
use App\Services\OfferContactSchemaService as Schema;

$pdo = $contactPdo;
foreach (['processor'=>1,'sales'=>2,'dispatcher'=>3,'area_lead'=>4,'mailbox'=>5] as $role=>$id) {
    contactRoleAssert(Role::isValid($pdo,$id,$role), 'Active contact lost its role: '.$role);
    contactRoleAssert(in_array($id,array_column(Role::safeOptions($pdo,$role),'id'),true), 'Valid contact missing from options: '.$role);
}
contactRoleAssert(!Role::isValid($pdo,7,'processor') && !Role::isValid($pdo,1,'sales') && !Role::isValid($pdo,0,'processor'), 'Inactive, wrong-role or empty contact accepted.');
$pdo->exec("INSERT INTO wenzel_contact_roles VALUES (6,'Legacy lead','department_head',60,1),(7,'Legacy mailbox','booking_mailbox',70,1),(8,'Other','other',80,1)");
$pdo->exec("INSERT INTO wenzel_contacts (id,name,email,role_id,area_id,is_active,sort_order,function_title,is_processor,is_sales) VALUES
    (20,'Alias lead','lead@example.test',6,2,1,20,'',0,0),
    (21,'Alias mailbox','legacy@example.test',7,2,1,21,'',0,0),
    (22,'Title-only dispatcher','person@example.test',8,NULL,1,22,'Disposition',0,0),
    (23,'Legacy flag','booking@example.test',8,NULL,1,23,'',1,0)");
contactRoleAssert(Role::isValid($pdo,20,'area_lead') && Role::isValid($pdo,21,'mailbox'), 'Legacy role aliases lost.');
contactRoleAssert(Role::idForCode($pdo,'area_lead') === 4, 'Canonical role no longer precedes its alias.');
contactRoleAssert(!Role::isValid($pdo,22,'dispatcher'), 'Role table unexpectedly permits title-only dispatcher fallback.');
contactRoleAssert(Role::isValid($pdo,23,'processor') && Role::isValid($pdo,23,'mailbox'), 'Legacy boolean/email fallback lost.');
$pdo->exec('UPDATE wenzel_contact_roles SET is_active=0 WHERE id=2');
$pdo->exec('UPDATE wenzel_contacts SET is_sales=0 WHERE id=2');
contactRoleAssert(!Role::isValid($pdo,2,'sales'), 'Disabled role still validates without a legacy flag.');
$pdo->exec('UPDATE wenzel_contact_roles SET is_active=1 WHERE id=2');

orderingAssertSame([1],Area::dispatcherAreaIds($pdo,[3,3,0,-1]),'Dispatcher areas not normalized.');
Area::saveResponsibilities($pdo,3,[],[2,2,999]);
orderingAssertSame([2],Area::dispatcherAreaIds($pdo,[3]),'Active relations did not override the primary area.');
Area::saveResponsibilities($pdo,4,[1,2],[]);
$contexts = Area::leadContextsForDispatchers($pdo,[3]);
orderingAssertSame([2],array_column($contexts[4]['areas'],'id'),'Lead context includes areas outside the selected dispatcher.');
Area::saveResponsibilities($pdo,3,[],[1,2]);
$contexts = Area::leadContextsForDispatchers($pdo,[3,3]);
orderingAssertSame([1,2],array_column($contexts[4]['areas'],'id'),'Shared lead lost ordered area context.');
$expanded = Area::applyLeadAssignments($pdo,[['contact_id'=>3,'role'=>'dispatcher','show_on_pdf'=>0],['contact_id'=>999,'role'=>'area_lead','show_on_pdf'=>1]],true);
orderingAssertSame([4],array_column(array_values(array_filter($expanded,static fn($row)=>$row['role']==='area_lead')),'contact_id'),'Only same-department leads may be derived; missing-department and manual leads must be excluded.');
orderingAssertSame([['contact_id'=>3,'role'=>'dispatcher','show_on_pdf'=>0]],Area::applyLeadAssignments($pdo,$expanded,false),'Daily-price assignment retained derived leads.');

Area::saveAreaRoles($pdo,2,[4,4,7,999],[3]);
orderingAssertSame([4],array_column(Area::roleRows($pdo,'area_lead',2),'contact_id'),'Area save retained removed, inactive or unknown contacts.');
Schema::ensureAreaRoles($pdo);
contactRoleAssert(!$pdo->query("SELECT is_active FROM wenzel_contact_area_roles WHERE contact_id=20 AND area_id=2 AND role_code='area_lead'")->fetchColumn(),'Schema bootstrap reactivated a manually removed area relation.');
Area::syncPrimary($pdo,20,2,6);
contactRoleAssert(Area::hasRole($pdo,20,'area_lead'),'Primary role sync did not reactivate the alias relation.');
$pdo->exec('UPDATE wenzel_contact_areas SET is_active=0 WHERE id=2');
Area::saveResponsibilities($pdo,4,[1,2],[]);
orderingAssertSame([1],array_column($pdo->query("SELECT area_id FROM wenzel_contact_area_roles WHERE contact_id=4 AND role_code='area_lead' AND is_active=1")->fetchAll(),'area_id'),'Inactive area saved as responsibility.');
$pdo->exec('UPDATE wenzel_contact_areas SET is_active=1 WHERE id=2');

$pdo->exec('UPDATE wenzel_contact_departments SET order_mail_contact_id=6 WHERE id=10');
orderingAssertSame([6],array_keys(Area::orderMailContextsForDispatchers($pdo,[3,3])),'Department order-mail context missing or duplicated.');
$pdo->exec('UPDATE wenzel_contact_departments SET is_active=0 WHERE id=10');
orderingAssertSame([],Area::orderMailContextsForDispatchers($pdo,[3]),'Inactive department leaked order mail.');
$pdo->exec('UPDATE wenzel_contact_departments SET is_active=1 WHERE id=10');
$pdo->exec('UPDATE wenzel_contacts SET is_active=0 WHERE id=6');
orderingAssertSame([],Area::orderMailContextsForDispatchers($pdo,[3]),'Inactive order mailbox leaked.');
$pdo->exec("UPDATE wenzel_contacts SET is_active=1,email='  ' WHERE id=6");
orderingAssertSame([],Area::orderMailContextsForDispatchers($pdo,[3]),'Blank order email accepted.');

// Old installations can still use primary-area/title fallback without relation DDL.
$pdo->exec('DROP TABLE wenzel_contact_area_roles');
$pdo->exec('DROP TABLE wenzel_contact_roles');
$pdo->schemaDdlEnabled = false;
contactRoleAssert(Role::isValid($pdo,22,'dispatcher'),'Legacy title fallback missing without a role table.');
$pdo->exec("UPDATE wenzel_contacts SET function_title='Bereichsleiter' WHERE id=4");
orderingAssertSame([1],Area::dispatcherAreaIds($pdo,[3]),'Legacy dispatcher primary-area fallback lost.');
orderingAssertSame([4],array_column(Area::roleRows($pdo,'area_lead',1),'contact_id'),'Legacy lead lookup lost.');
echo "offer contact role and area service test passed\n";
