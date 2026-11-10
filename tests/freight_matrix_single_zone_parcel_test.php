<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_parcel_import_test.php';
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixParser as Parser;
use App\Services\ZoneModelService;
function singleZoneParcelInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_single_zone_parcel.md'); }
$singleZoneInput=singleZoneParcelInput();
$singleZoneLines=array_values(array_filter(array_map(Selection::cells(...),Parser::splitLines($singleZoneInput)),static fn(array $cells):bool=>!preg_match('/^-+$/',$cells[0]??'')));
$singleZoneTsv=implode("\n",array_map(static fn(array $cells):string=>implode("\t",$cells),$singleZoneLines));
$singleZoneVariants=[$singleZoneInput,$singleZoneTsv,str_replace("\t",';',$singleZoneTsv),"\xEF\xBB\xBF".str_replace("\n","\r\n",$singleZoneInput),iconv('UTF-8','Windows-1252',$singleZoneInput),str_replace(' ',"\xc2\xa0",$singleZoneInput),
    implode("\n",array_map(static fn(array $cells):string=>'"'.implode('";"',$cells).'"',$singleZoneLines)),"Ignored title DE\n".$singleZoneInput,$singleZoneTsv."\t\t\n"];
foreach($singleZoneVariants as $variant)foreach([null,'PP'] as $basis){
    $r=Selection::validate($variant,$basis);
    parcelAssert($r['ok'],implode('; ',$r['errors']));
    parcelAssert($r['zone_numbers']===[1]&&$r['row_count']===7&&$r['price_count']===7,'Wrong single-zone dimensions.');
    parcelAssert($r['price_basis']==='PP'&&$r['metadata']['is_parcel_shipping']===1,'Package basis lost.');
    parcelAssert($r['country_code']===''&&$r['uses_selected_matrix_country'],'Country invented.');
    parcelAssert($r['metadata']['plz_rows']===[],'Postal ranges invented.');
    $context=$r;$context['country_code']='AT';parcelAssert(ZoneModelService::payloadFromValidation($context,'Synthetic origin')===[],'Invented geographic model.');
    foreach($r['rows'] as $i=>$row){parcelAssert($row['pallet_count']===1&&$row['weight_to_kg']===parcelWeights()[$i]&&$row['weight_from_kg']===null,'Weight/quantity differs.');parcelAssert($row['prices']===[1=>parcelPrices()[$i]],'Package price changed.');}
    parcelAssert(Selection::validate($r['raw'],$basis)===$r,'Repeat differs.');
}
foreach(['FP','VP'] as $basis)parcelAssert(!Selection::validate($singleZoneInput,$basis)['ok'],'Incorrect basis accepted.');
foreach([
    str_replace('Zone','Zone 1',$singleZoneInput), // numbered sources still require their existing postal mappings
    str_replace('10,64 €','',$singleZoneInput),str_replace('10,64 €','bad 10,64 €',$singleZoneInput),
    str_replace('bis 5 kg','bis 3 kg',$singleZoneInput),str_replace('bis 3 kg','bis 0 kg',$singleZoneInput),str_replace('bis 5 kg','bis 5 lb',$singleZoneInput),
    str_replace("\tZone\n","\tZone\tZone 2\n",$singleZoneTsv),$singleZoneTsv."\n bis 40 kg\t30,00 €\t99,00 €",
] as $invalid){parcelAssert(!Selection::validate($invalid,'PP')['ok'],'Invalid/ambiguous single-zone template accepted.');}
// Nutzerentscheidung 09.11.2026: a non-PLZ zone row is the free-text zone name.
$text=Selection::validate(str_replace("\tZone\n","\tZone\n\tSpar Wels\n",$singleZoneTsv),'PP');
parcelAssert($text['ok']&&$text['metadata']['zone_labels']===[1=>'Spar Wels']&&!isset($text['metadata']['plz_rows']),'Single-zone free text not imported.');
echo "single-zone parcel: exact Markdown, TSV/CSV, seven weights/prices, no fabricated PLZ, repeat and invalid input passed\n";
