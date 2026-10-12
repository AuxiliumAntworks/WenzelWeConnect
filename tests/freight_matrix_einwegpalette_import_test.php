<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_europallet_import_test.php';
use App\Services\FreightMatrixParser as PalletParser;
use App\Services\ZoneModelService as PalletZones;
function einwegInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_einwegpalette.tsv'); }
function einwegPrices(): array {
    return [[50.19,53.00,62.85,76.19,95.22,109.50],[41.39,48.06,55.16,69.09,86.36,103.64],
        [36.21,47.93,51.04,68.89,86.12,103.34],[31.04,45.61,48.76,65.56,81.95,98.34],
        [26.03,45.56,48.35,65.49,81.86,98.24],[23.90,39.15,45.67,56.28,70.35,84.41]];
}
$einweg=einwegInput();
$einwegLines=explode("\n",rtrim($einweg,"\n"));
$einwegMarkdown=implode("\n",array_map(static fn(string $line):string=>'|'.str_replace("\t",'|',$line).'|',$einwegLines));
$einwegQuoted=implode("\n",array_map(static fn(string $line):string=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$einwegLines));
// Unmerged quantity/unit header: PLZ/prices share the same zone columns.
$aligned=$einwegLines;
foreach($aligned as $i=>$line)if($i>0&&$i<9)$aligned[$i]=preg_replace('/\t/',"\t\t",$line,1);
$einwegAligned=implode("\n",$aligned);
// Other supported merged form omits the initial empty PLZ cell.
$compact=$einwegLines;foreach($compact as $i=>$line)if($i>1&&$i<9)$compact[$i]=substr($line,1);
$einwegCompact=implode("\n",$compact);
foreach([$einweg,$einwegMarkdown,$einwegQuoted,$einwegAligned,$einwegCompact,
    str_replace("\t",';',$einweg),implode("\n",array_map('rtrim',$einwegLines)),
    "\xEF\xBB\xBF".str_replace("\n","\r\n",$einweg),str_replace('€ ',"€\xc2\xa0",$einweg),
    str_replace('pro   Einwegpalette',"pro\xc2\xa0Einwegpalette",$einweg),
    iconv('UTF-8','Windows-1252',$einweg)] as $variant) {
    $result=PalletParser::validate($variant);
    euroAssert($result['ok'],implode('; ',$result['errors']));
    euroAssert($result['country_code']==='AT'&&$result['zone_numbers']===range(1,6),'Einweg country/zones differ.');
    euroAssert($result['row_count']===6&&$result['price_count']===36,'Einweg dimensions differ.');
    euroAssert($result['metadata']['lm']==='Einwegpalette'&&$result['metadata']['preis']==='Preis pro Einwegpalette','Wrong pallet type/price basis.');
    euroAssert($result['metadata']['gewicht']==='600 kg pro Palette'&&$result['metadata']['hoehe']==='200','Einweg source limits changed.');
    euroAssert(str_contains(implode(' ',$result['warnings']),'120 × 100 × 200 cm'),'Einweg dimensions lost.');
    foreach($result['rows'] as $i=>$row){
        euroAssert(array_values($row['prices'])===einwegPrices()[$i],'Einweg price divided or shifted.');
        euroAssert($row['pallet_count']===$i+1&&$row['mode']==='FP','Einweg quantity/mode differs.');
        euroAssert($row['weight_from_kg']===null&&$row['weight_to_kg']===null,'Pallet limit became a shipment-weight tier.');
    }
    $zones=PalletZones::payloadFromValidation($result,'Synthetic origin')['zones'];
    euroAssert($zones===PalletZones::payloadFromValidation(PalletParser::validate(euroInput()),'Synthetic origin')['zones'],'Einweg postal zones differ.');
    euroAssert(PalletParser::validate($result['raw'])===$result,'Einweg repeat import changes result.');
}
foreach([
    str_replace('Einwegpalette','Palette unklar',$einweg),
    str_replace('Zone 6','Zone 5',$einweg),
    str_replace('€ 50,19','',$einweg),
    str_replace('PLZ 65-69','',$einweg),
    str_replace("2\tPal.","2\tkg",$einweg),
    $einweg."7\tPal.\t1\t2\t3\t4\t5\t6\t99",
] as $invalid)euroAssert(!PalletParser::validate($invalid)['ok'],'Invalid Einweg input accepted.');
euroAssert(PalletParser::validate(euroInput())['metadata']['lm']==='Europalette','Existing Europallet label changed.');
echo "freight_matrix_einwegpalette_import_test: 36 unit prices, type, limits, postal zones, layouts and invalid inputs passed\n";

