<?php
declare(strict_types=1);
require __DIR__.'/support/offer_block_ordering_bootstrap.php';

use App\Services\OfferBlockNumberingService as Numbering;
use App\Services\OfferBlockOrderingService as Ordering;

$numbers = ['10', '3.10', '3.2', '4', '3', '3.1', '1.10', '1.2'];
usort($numbers, static fn($a, $b) => strcmp(Numbering::sortKey($a), Numbering::sortKey($b)));
orderingAssertSame(['1.2','1.10','3','3.1','3.2','3.10','4','10'], $numbers, 'Hierarchical numeric order changed.');
orderingAssertSame(Numbering::sortKey('3.2'), Numbering::sortKey(' 3.2 '), 'Number whitespace matters.');
orderingAssertSame('999999999', Numbering::sortKey(null), 'Unnumbered legacy sort key changed.');
orderingAssertSame(true, strcmp(Numbering::sortKey('A2'), Numbering::sortKey('A10')) < 0, 'Text numbers lost natural ordering.');
orderingAssertSame(['raw'=>'3.12.4 suffix','main'=>3,'sub'=>12,'has_sub'=>true,'is_numeric'=>true], Numbering::parts(' 3.12.4 suffix '), 'Legacy prefix parsing changed.');
orderingAssertSame(false, Numbering::parts('Appendix')['is_numeric'], 'Text became a numeric prefix.');
foreach ([['block_code'=>'cover.customer'], ['library_code'=>'intro.signature'], ['code'=>'cover.customer'],
    ['resolved_group_code'=>'intro'], ['library_group_code'=>'cover'], ['library_block_type'=>'intro_text'],
    ['library_default_title'=>'Das Deckblatt'], ['name'=>'Einleitung']] as $block) {
    orderingAssertSame(true, Numbering::isExempt($block), 'Front matter acquired a visible number.');
}
orderingAssertSame(false, Numbering::isExempt(['block_code'=>'wenzel.contact_group']), 'Contact must remain numbered.');
orderingAssertSame('12.4', Numbering::groupPrefix(' 12.4: Test '), 'Historic group prefix changed.');
orderingAssertSame('ABC', Numbering::groupPrefix(' ABC '), 'Text group prefix changed.');

$blocks = [
    orderingTestBlock(1, 'cover.customer', 1, 0, ['display_number'=>'0', 'default_display_number'=>'0']),
    orderingTestBlock(2, 'terms.a', 30, 0, ['display_number'=>'3', 'default_display_number'=>'10']),
    orderingTestBlock(3, 'terms.b', 20, 0, ['display_number'=>'3.8', 'default_display_number'=>'2']),
    orderingTestBlock(4, 'terms.c', 10, 0, ['display_number'=>'3.2', 'default_display_number'=>'1']),
    orderingTestBlock(5, 'terms.d', 40, 0, ['display_number'=>'Appendix', 'default_display_number'=>'20']),
];
$map = Numbering::renumberPreservingMain($blocks);
orderingAssertSame('3', $map[2], 'Existing main number changed.');
orderingAssertSame('3.1', $map[4], 'Subnumber gaps not closed.');
orderingAssertSame('3.2', $map[3], 'Subnumber order changed.');
orderingAssertSame('Appendix', $map[5], 'Unnumbered text lost.');
orderingAssertSame([1=>'0',4=>'1',3=>'2',2=>'3',5=>'4'], Numbering::renumberTemplates($blocks), 'Library numbering changed.');
orderingAssertSame([1=>'',4=>'1',3=>'2',2=>'3',5=>'4'], Numbering::renumberFromTemplateOrder($blocks), 'Template-derived offer numbering changed.');
orderingAssertSame([1,3,4,2,5], array_column(Ordering::sortWithNumbers($blocks, [1=>'',3=>'1',4=>'1.1',2=>'2',5=>'3']), 'id'), 'Supplied number map ignored.');
$legacy = [orderingTestBlock(6, 'terms.a', 10, 0, ['display_number'=>'3']), orderingTestBlock(7, 'terms.b', 20, 0, ['display_number'=>'9'])];
orderingAssertSame([6=>'3',7=>'4'], Numbering::renumberLegacyInstances($legacy), 'Legacy numbering lost its starting main number.');
$groups = [orderingTestBlock(8, 'freight.table', 1, 0, ['group_code'=>'freight', 'group_default_number_prefix'=>'1']), orderingTestBlock(9, 'route.destinations', 2, 0, ['group_code'=>'destinations', 'group_default_number_prefix'=>'9'])];
orderingAssertSame([9=>'1',8=>'2'], Numbering::renumberByGroupPrefix($groups), 'Destination must precede freight in legacy category ordering.');
orderingAssertSame([], Numbering::visibleNumbers([]), 'Empty offer acquired numbering.');
echo "offer block numbering service test passed\n";
