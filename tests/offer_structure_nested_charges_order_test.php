<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';

use App\Services\OfferBlockNumberingService as Numbering;
use App\Services\OfferStructureLayout as Layout;
use App\Services\OfferStructureService as Structure;

$rules = [];
foreach ([
    ['front', '', 10, 0],
    ['logistics_container', '', 20, 1],
    ['road_freight', 'logistics_container', 230, 0],
    ['charges_container', '', 30, 1],
    ['charges_extra', 'charges_container', 320, 0],
    ['charges_surcharge', 'charges_container', 330, 0],
    ['contact_container', '', 50, 1],
    ['contact_company', 'contact_container', 510, 0],
    ['legal_container', '', 60, 1],
    ['terms', 'legal_container', 630, 0],
] as [$area, $parent, $order, $superblock]) {
    $rules[$area] = ['area_key'=>$area, 'parent_key'=>$parent, 'sort_order'=>$order,
        'is_superblock'=>$superblock, 'is_active'=>1, 'numbering_enabled'=>1];
}
$canonical = Structure::canonicalRules($rules);
orderingAssertSame($canonical, Structure::canonicalRules($canonical), 'Canonicalization lost the original ordering hierarchy.');
$layout = new Layout($canonical);
$blocks = [
    orderingTestBlock(1, 'cover.customer', 10),
    orderingTestBlock(2, 'logistics.services', 20),
    orderingTestBlock(3, 'freight.tl', 30, 2, ['structure_area'=>'road_freight']),
    orderingTestBlock(4, 'surcharge.fuel', 40),
    orderingTestBlock(5, 'wenzel.contact_group', 50),
    orderingTestBlock(6, 'wenzel.contact_placeholder', 60, 5),
    orderingTestBlock(7, 'terms.conditions', 70),
];
// Adding only toll must preserve the existing sequence and must not synthesize
// the unselected Mehrkosten block or a charges container.
$blocks[] = orderingTestBlock(8, 'surcharge.toll', 80);
$numbers = Numbering::visibleNumbers(array_reverse($blocks), $layout);
orderingAssertSame([1=>'',2=>'1',3=>'1.1',4=>'2',8=>'3',5=>'4',6=>'4.1',7=>'5'], $numbers,
    'Nested charge numbers were compared to flat contact numbers, or extra blocks appeared.');
orderingAssertSame([1,2,3,4,8,5,6,7], array_column($layout->sortBlocks(array_reverse($blocks)), 'id'),
    'Flat block sorting diverged from the hierarchical document.');

// Explicitly selected Mehrkosten remains its own main point before surcharges.
$blocks[] = orderingTestBlock(9, 'surcharge.additional_costs', 90);
orderingAssertSame([1=>'',2=>'1',3=>'1.1',9=>'2',4=>'3',8=>'4',5=>'5',6=>'5.1',7=>'6'],
    Numbering::visibleNumbers($blocks, $layout), 'Selected Mehrkosten was omitted or turned into a parent.');

// Moving the configured charge section after contact must move all its areas.
$rules['charges_container']['sort_order'] = 55;
orderingAssertSame([1,2,5,9,4,8,7], array_map(static fn(array $unit): int => $unit['parent']['id'],
    (new Layout(Structure::canonicalRules($rules)))->units($blocks)), 'Configured main section order was ignored.');
echo "offer structure nested charges order test passed\n";
