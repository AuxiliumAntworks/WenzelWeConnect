<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';

use App\Services\OfferBlockNumberingService as Numbering;
use App\Services\OfferBlockOrderingService as Ordering;
use App\Services\OfferLogisticsContextService as Logistics;
use App\Services\OfferServiceGroupLayout as Groups;
use App\Services\OfferStructureLayout as Layout;
use App\Services\OfferStructureService as Structure;

$rules = Structure::rules();
$layout = new Layout($rules);
$blocks = [
    orderingTestBlock(100, 'logistics.services', 10, 0, ['title'=>'Lagerlogistik','service_group_kind'=>'warehouse','service_group_order'=>20]),
    orderingTestBlock(101, 'warehouse.logistics', 30, 100, ['service_group_id'=>100,'service_group_order'=>10]),
    orderingTestBlock(102, 'custom.text.lvs_versicherung', 160, 100, ['title'=>'LVS-Versicherung','service_group_id'=>100,'service_group_order'=>20,'library_structure_area_key'=>'charges_surcharge']),
    orderingTestBlock(103, 'surcharge.swap_fees', 120, 100, ['title'=>'Tauschgebühren','service_group_id'=>100,'service_group_order'=>30,'library_structure_area_key'=>'charges_surcharge']),
    orderingTestBlock(104, 'terms.conditions', 190, 100, ['service_group_id'=>100,'service_group_order'=>40,'service_group_terms'=>1]),
    orderingTestBlock(200, 'logistics.services', 20, 0, ['title'=>'Stückgut','service_group_kind'=>'piece_goods','service_group_order'=>10]),
    orderingTestBlock(201, 'freight.table', 30, 200, ['service_group_id'=>200,'service_group_order'=>10]),
    orderingTestBlock(202, 'route.destinations', 20, 200, ['service_group_id'=>200,'service_group_order'=>20]),
];
$original = $blocks;
$prepared = Ordering::prepareInstances(array_reverse($blocks), $layout);
orderingAssertSame([200,202,201,100,101,103,102,104], array_column($prepared,'id'), 'Groups must retain their own order while children follow the central structure.');
orderingAssertSame([200=>'1',202=>'1.1',201=>'1.2',100=>'2',101=>'2.1',103=>'2.2',102=>'2.3',104=>'3'], array_column($prepared,'display_number','id'), 'Visible numbering differs from group order.');
orderingAssertSame(array_column($prepared,'display_number','id'), array_column(Ordering::prepareInstances($prepared,$layout),'display_number','id'), 'Repeated preparation changes the order.');
orderingAssertSame($original, $blocks, 'Projection changes stored data.');
orderingAssertSame([101,103,102], array_column(Logistics::pdfChildren($prepared,$blocks[0]),'id'), 'PDF children revert to insertion order.');
orderingAssertSame([103,102], array_column(Logistics::groupSections($prepared,$blocks[0])['other'],'id'), 'Grouped PDF sections revert to insertion order.');

// Captured/tenant rules, not the current global rules, govern an explicit layout.
$rules['road_destination']['sort_order'] = 999;
$changed = Ordering::prepareInstances($blocks,new Layout($rules));
orderingAssertSame([200,201,202,100,101,103,102,104], array_column($changed,'id'), 'Supplied structure rules were ignored.');

// A drop into a legacy group must be merged with existing children before sorting.
$legacy = [
    orderingTestBlock(300,'logistics.services',10,0,['title'=>'Bestehende Gruppe']),
    orderingTestBlock(301,'freight.table',30,300),
    orderingTestBlock(302,'route.destinations',20,300,['service_group_id'=>300,'service_group_order'=>90]),
    orderingTestBlock(303,'terms.conditions',190,300,['service_group_id'=>300,'service_group_order'=>100,'service_group_terms'=>1]),
];
orderingAssertSame([300,302,301,303],array_column(Ordering::prepareInstances($legacy,$layout),'id'),'Legacy children and assigned children are not centrally merged.');
orderingAssertSame([302,301],array_column(Logistics::pdfChildren($legacy,$legacy[0]),'id'),'Legacy PDF order differs.');

// Existing central same-area manual ordering and group ownership are preserved.
$repeat = $blocks;
$repeat[] = orderingTestBlock(105,'surcharge.swap_fees',120,100,['service_group_id'=>100,'service_group_order'=>1,'structure_manual_order'=>125,'library_structure_area_key'=>'charges_surcharge']);
orderingAssertSame([200,202,201,100,101,103,105,102,104],array_column(Ordering::prepareInstances($repeat,$layout),'id'),'Repeated blocks lose stable central same-area ordering.');
orderingAssertSame([101,102,103,104],array_column(Groups::children($blocks,100,true),'id'),'Stored write-order helper was changed.');
orderingAssertSame([],Logistics::pdfChildren([$blocks[0]],$blocks[0]),'Empty group should have no PDF children.');
orderingAssertSame([],Logistics::pdfChildren([$blocks[0],$blocks[4]],$blocks[0]),'Terms-only group should have no inline PDF children.');
echo "PASS: Central structure inside new and legacy groups; numbering, PDF children, captured rules, terms and stable repeated blocks.\n";
