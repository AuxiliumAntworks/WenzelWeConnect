<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';
use App\Services\FreightMatrixImportSelection as Import;
use App\Services\OfferFreightRowLabelService as Label;
use App\Views\OfferFreightPdfRenderer as Renderer;
foreach ([null,'FP','VP'] as $basis) {
    foreach (["Zonen\tAT\t1\n1\tFP\t50\nWP\tFP\t10", "Zonen\tAT\t1\n1\tWP\t50", "AT\tZone 1\n1 EUP\t50\nwp\t10", "Zonen\tAT\t1\nWP · FP\tFP\t50"] as $input) {
        $v=Import::validate($input,$basis);
        contactRoleAssert(!$v['ok'],'Retired WP import was accepted.');
    }
    $v=Import::validate("Zonen\tAT\t1\n11\tFP\t55",$basis);
    contactRoleAssert($v['ok'] && $v['rows'][0]['pallet_count']===11,'Explicit quantity no longer imports.');
    orderingAssertSame($basis==='VP'?5.0:55.0,$v['rows'][0]['prices'][1],'Explicit quantity price changed.');
}
foreach (['WP','wp','WP · FP','ab WP'] as $label) { contactRoleAssert(Label::isLegacyWp($label),'Legacy label not protected.'); }
foreach (['1 EUP','ab 11 EUP','1 EWP','WPallet'] as $label) { contactRoleAssert(!Label::isLegacyWp($label),'Ordinary label incorrectly treated as WP.'); }
freightPdfInsert('freight_tariff_price_rows',['id'=>701,'tariff_set_id'=>50,'row_label'=>'1 EUP','pallet_count'=>1]);
freightPdfInsert('freight_tariff_price_rows',['id'=>702,'tariff_set_id'=>50,'row_label'=>'WP · FP','pallet_count'=>0]);
Label::assertNoNewWpRows($contactPdo,50,[701=>['row_label'=>'1 EUP'],702=>['row_label'=>'WP · FP']]);
foreach ([[701=>['row_label'=>'WP']],[999=>['row_label'=>'WP']]] as $rows) {
    try { Label::assertNoNewWpRows($contactPdo,50,$rows); throw new LogicException('New WP label accepted.'); }
    catch (RuntimeException $e) { contactRoleAssert(str_contains($e->getMessage(),'WP wird nicht mehr'),'Wrong error.'); }
}
$group=['rows'=>[1=>['label'=>'WP · FP']],'zones'=>[1=>['label'=>'1','plz'=>'']],'cells'=>[1=>[1=>['price'=>12.34]]],'first_column_label'=>'EUP'];
$html=Renderer::html(['groups'=>[$group],'block_data'=>[]]);
contactRoleAssert(str_contains($html,'WP · FP')&&str_contains($html,'12,34'),'Historical label/price lost.');
contactRoleAssert(!str_contains($html,'weitere Paletten'),'Automatic WP legend returned.');
echo "freight WP retirement: import rejection, explicit quantities, catalog guard and historical output passed\n";
