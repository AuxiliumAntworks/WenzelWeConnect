<?php
declare(strict_types=1);
require __DIR__.'/support/offer_freight_pdf_bootstrap.php';

use App\Services\OfferFreightPdfDataService as Data;
use App\Services\FreightMatrixCatalogService as Catalog;
use App\Views\OfferFreightPdfRenderer as Renderer;

$contactPdo->exec("INSERT INTO freight_pallet_types VALUES ('EUR_120x80','Europalette','EUP','120','80')");
$set = ['pallet_type_code'=>'EUR_120x80','pallet_type_name'=>'Europalette'];
$basis = ['freight_matrix_basis_pallet_type_code'=>'EUR_120x80','freight_matrix_basis_pallet_type_name'=>'Europalette',
    'freight_matrix_basis_pallet_length_cm'=>'120','freight_matrix_basis_pallet_width_cm'=>'80'];
$prepared = Data::prepare([freightPdfLine($set)],120,$basis);
$html = Renderer::html($prepared);
$expected = Catalog::loadingUnitShortLabel($contactPdo,$set).' = '.Catalog::loadingUnitLabel($set);
if (!empty($argv[1])) {
    logisticsTestBlock(120,'freight.table',$basis,0,10);
    $pdf = App\Services\OfferPdfGenerationService::render($contactPdo,pdfGenerationTestOffer(),
        ['blocks'=>[freightPdfBlock(120,10,$basis)],'freight'=>freightPdfGrid(6,12)],['font_family'=>'dejavusans'],null,104);
    file_put_contents($argv[1],$pdf);
}
contactRoleAssert(str_contains($html,'Legende: '.$expected.'</p>'),'PDF legend differs from the correct block legend: '.$expected);
contactRoleAssert(!str_contains($html,'EUR_120x80 ='),'Internal loading-unit code leaked into legend.');
contactRoleAssert(str_contains($html,'Abmessungen: 120 × 80 cm'),'Offer-owned dimensions disappeared from metadata.');

// Each group uses its own prepared abbreviation, including frozen tenant snapshots.
$two=$prepared;$two['groups']=array_values($two['groups']);
$two['groups'][]=$two['groups'][0];$two['groups'][1]['first_column_label']='EP';
$twoHtml=Renderer::html($two);
contactRoleAssert(substr_count($twoHtml,'Legende: EUP = Europalette')===1 && substr_count($twoHtml,'Legende: EP = Europalette')===1,'Matrix legends reused another group abbreviation.');
$contactPdo->exec("UPDATE freight_pallet_types SET short_label='CHANGED' WHERE code='EUR_120x80'");
orderingAssertSame($html,Renderer::html($prepared),'Prepared legend changed after catalog mutation.');
foreach (['Lademeter','Gewicht','Sendung','Paletten',''] as $fixed) {
    $sample=$prepared;$sample['groups']=array_values($sample['groups']);$sample['groups'][0]['first_column_label']=$fixed;
    contactRoleAssert(str_contains(Renderer::html($sample),'Legende: EUR_120x80 = Europalette'),'Fixed quantity heading was treated as an abbreviation.');
}
$sample=$prepared;$sample['block_data']['freight_matrix_basis_pallet_type_name']='eup';
contactRoleAssert(!str_contains(Renderer::html($sample),'Legende:'),'Redundant legend was emitted.');
$sample['block_data']['freight_matrix_basis_pallet_type_name']='';
contactRoleAssert(!str_contains(Renderer::html($sample),'Legende:'),'Missing name generated a made-up legend.');
$sample['block_data']['freight_matrix_basis_pallet_type_name']='Europalette <Sonderformat> & lang';
contactRoleAssert(str_contains(Renderer::html($sample),'EUP = Europalette &lt;Sonderformat&gt; &amp; lang'),'Legend text was not escaped.');
echo "PASS freight PDF legend: editor parity, internal code, dimensions, group isolation, frozen labels, fixed headings and escaping.\n";
