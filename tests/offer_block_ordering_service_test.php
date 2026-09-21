<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';

use App\Services\OfferBlockNumberingService as Numbering;
use App\Services\OfferBlockOrderingService as Ordering;

$blocks = [
    orderingTestBlock(1, 'cover.customer', 1), orderingTestBlock(2, 'intro.signature', 2),
    orderingTestBlock(100, 'logistics.services', 100),
    orderingTestBlock(110, 'route.destinations', 110, 100),
    orderingTestBlock(120, 'freight.table', 120, 100),
    orderingTestBlock(130, 'surcharge.additional_services', 130, 100),
    orderingTestBlock(200, 'logistics.services', 200),
    orderingTestBlock(210, 'route.destinations', 210, 200),
    orderingTestBlock(220, 'freight.ftl', 220, 200, ['title'=>'Frachtkosten FTL']),
    orderingTestBlock(300, 'additional_costs', 300),
    orderingTestBlock(400, 'wenzel.contact_group', 400),
    orderingTestBlock(410, 'wenzel.contact_placeholder', 410, 400),
    orderingTestBlock(420, 'wenzel.contact_persons_placeholder', 420, 400),
    orderingTestBlock(500, 'wenzel.contact_group', 500),
    orderingTestBlock(510, 'wenzel.booking_contact_placeholder', 510, 500),
];
$expected = [1=>'',2=>'',100=>'1',110=>'1.1',120=>'1.2',130=>'1.3',200=>'2',210=>'2.1',220=>'2.2',300=>'3',400=>'4',410=>'4.1',420=>'4.2',500=>'5',510=>'5.1'];
$prepared = Ordering::prepareInstances(array_reverse($blocks));
orderingAssertSame($expected, array_column($prepared, 'display_number', 'id'), 'Groups, children or standalone charges lost their visible order.');
orderingAssertSame($prepared, Ordering::prepareInstances($prepared), 'Canonical preparation is not stable.');
orderingAssertSame('99.7', $blocks[0]['display_number'], 'Read preparation mutated the source.');
foreach (Numbering::logisticsGroupNumberMap($prepared) + Numbering::contactGroupNumberMap($prepared) as $id=>$row) {
    orderingAssertSame($expected[$id], $row['number'], 'Admin map diverged from canonical number.');
}
$parent = $prepared[2];
$candidates = [$prepared[3],$prepared[4],$prepared[9]];
orderingAssertSame([110,120], array_column(Ordering::filterChildrenByParentNumber($candidates, $parent), 'id'), 'PDF swallowed a standalone charge.');
$sections = ['destination'=>[$prepared[3]], 'freight'=>[$prepared[4]], 'other'=>[$prepared[9]]];
orderingAssertSame([], Ordering::filterSectionsByParentNumber($sections, $parent)['other'], 'PDF section filter retained a foreign main point.');
orderingAssertSame(false, Ordering::childNumberBelongsToParent(['display_number'=>'10.1'], ['display_number'=>'1']), 'Number prefix crossed parent boundary.');
orderingAssertSame($candidates, Ordering::filterChildrenByParentNumber($candidates, ['display_number'=>'']), 'Legacy PDF without numbers lost children.');

// Global areas take precedence over historical manual ranks; repeated
// instances within an area retain their manual order.
$moved = $blocks;
foreach ($moved as &$block) {
    if ($block['id'] === 500) { $block['structure_manual_order'] = 50; }
    if ($block['id'] === 120) { $block['structure_manual_order'] = 5; }
}
unset($block);
$movedPrepared = Ordering::prepareInstances(array_reverse($moved));
orderingAssertSame([1,2,100,110,120,130,200,210,220,300,500,510,400,410,420], array_column($movedPrepared, 'id'), 'Global structure or same-area manual ordering was lost.');
orderingAssertSame('1.2', array_column($movedPrepared, 'display_number', 'id')[120], 'Child number does not follow global structure.');

// Explicit parent wins over conflicting historical selections; without it the
// historical lists win over row position for both logistics and contact groups.
$legacy = [
    orderingTestBlock(10, 'logistics.services', 10, 0, ['data_json'=>'{"logistics_child_ids":[22]}']),
    orderingTestBlock(11, 'route.destinations', 11, 10),
    orderingTestBlock(20, 'logistics.services', 20, 0, ['data_json'=>'{"logistics_child_ids":[11]}']),
    orderingTestBlock(22, 'freight.table', 22, 20),
    orderingTestBlock(30, 'wenzel.contact_group', 30, 0, ['data_json'=>'{"contact_child_ids":[42]}']),
    orderingTestBlock(31, 'wenzel.contact_placeholder', 31, 30),
    orderingTestBlock(40, 'wenzel.contact_group', 40, 0, ['data_json'=>'{"contact_child_ids":[31]}']),
    orderingTestBlock(42, 'wenzel.booking_contact_placeholder', 42, 40),
];
orderingAssertSame([10,11,20,22,30,31,40,42], array_column(Ordering::prepareInstances($legacy), 'id'), 'Legacy list overrode explicit parent.');
foreach ($legacy as &$block) { $block['structure_parent_id'] = 0; }
unset($block);
orderingAssertSame([10,22,20,11,30,42,40,31], array_column(Ordering::prepareInstances($legacy), 'id'), 'Legacy selections lost precedence over position.');
foreach ($legacy as &$block) { $block['data_json'] = '{}'; }
unset($block);
orderingAssertSame([10,11,20,22,30,31,40,42], array_column(Ordering::prepareInstances($legacy), 'id'), 'Positional fallback changed.');
orderingAssertSame([9=>'1'], Numbering::visibleNumbers([orderingTestBlock(9, 'surcharge.additional_services', 1)]), 'Empty-structure legacy fallback changed.');
orderingAssertSame([10=>'1',9=>''], Numbering::visibleNumbers([orderingTestBlock(9, 'surcharge.additional_services', 1), orderingTestBlock(10, 'terms.a', 2)]), 'Unassigned additional services became a main point beside existing units.');
orderingAssertSame([], Ordering::prepareInstances([]), 'Empty offer preparation changed.');
echo "offer block ordering service test passed\n";
