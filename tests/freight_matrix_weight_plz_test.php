<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_weight_import_test.php';
function weightPlzOutcome(callable $input,array $invalid,array $text,array $postal,int $zone): void {
    foreach($invalid as $v)weightCheck(!App\Services\FreightMatrixImportSelection::validate($input($v),'GW')['ok'],'Malformed PLZ accepted: '.$v);
    foreach($text as $v){$r=App\Services\FreightMatrixImportSelection::validate($input($v),'GW');weightCheck($r['ok']&&$r['schema']==='freight_weight_text_zones'&&str_starts_with($r['metadata']['zone_labels'][$zone],$v),'Unclear PLZ not free text: '.$v);}
    foreach($postal as $v){$r=App\Services\FreightMatrixImportSelection::validate($input($v),'GW');weightCheck($r['ok']&&$r['schema']==='freight_weight_zones'&&isset($r['metadata']['plz_rows']),'Clear PLZ not kept: '.$v);}
}
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function pastedWeightLimits(): array { return [40,50,60,70,80,90,100,120,140,160,180,200,300,400,500,600,700,800,900,1000]; }
function pastedWeightPrices(): array { return [
    [26.92,27.46,32.51,37.34,42.80],[34.74,39.83,43.82,51.67,58.28],
    [34.74,40.57,48.81,58.14,66.03],[34.74,44.81,54.16,65.01,73.79],
    [35.52,48.18,58.70,70.67,80.57],[37.81,52.00,63.74,77.10,88.03],
    [40.10,55.71,68.71,81.86,95.52],[44.47,62.15,76.73,93.30,107.01],
    [47.61,67.01,83.00,101.12,116.17],[51.34,72.74,90.62,110.40,127.05],
    [54.36,78.01,97.32,119.11,137.30],[58.53,83.75,104.66,128.39,148.07],
    [67.51,95.52,118.74,144.90,174.39],[76.26,106.97,132.66,161.65,185.75],
    [85.38,119.32,147.70,179.36,206.03],[93.15,130.50,161.74,196.51,225.84],
    [99.54,139.75,173.40,210.87,242.43],[108.76,152.98,189.95,231.18,265.90],
    [118.88,167.51,208.19,253.53,291.72],[130.03,183.50,228.24,278.11,320.14],
]; }
$paste=file_get_contents(__DIR__.'/fixtures/freight_matrix_weight_plz.tsv');
$plain=str_replace('PLZ ', '', $paste);
$canonical=preg_replace('/^(\d+)\t/m', '$1 kg'."\t", $plain);
$expected=Selection::validate($canonical,'GW');
weightCheck($expected['ok'],'Canonical control failed.');
$pasteLines=explode("\n",rtrim($paste,"\n"));
$variants=[$paste,$plain,$canonical,preg_replace('/^(\d+)\t/m','bis $1'."\t",$paste),
    str_replace("\t",';',$paste),str_replace(' ',"\xc2\xa0",$paste),str_replace(' ',"\xe2\x80\xaf",$paste),
    "\xef\xbb\xbf".str_replace("\n","\r\n",$paste),str_replace('PLZ ','plz. ',$paste),
    implode("\n",array_map('rtrim',$pasteLines)),
    implode("\n",array_map(static fn($line)=>'|'.str_replace("\t",'|',$line).'|',$pasteLines)),
    implode("\n",array_map(static fn($line)=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$pasteLines)),
];
foreach($variants as $variant){
    $r=Selection::validate($variant,'GW');
    weightCheck($r['ok'],implode('; ',$r['errors']));
    weightCheck($r['row_count']===20&&$r['price_count']===100&&$r['zone_numbers']===range(1,5),'Pasted dimensions lost.');
    weightCheck($r['rows']===$expected['rows']&&$r['metadata']===$expected['metadata'],'Pasted semantics differ from canonical import.');
    weightCheck($r['raw']===$variant&&Selection::validate($r['raw'],'GW')===$r,'Source or repeat changed.');
    foreach($r['rows'] as $i=>$row){
        weightCheck(array_values($row['prices'])===pastedWeightPrices()[$i],'Pasted total changed.');
        weightCheck($row['weight_to_kg']===(float)pastedWeightLimits()[$i]&&$row['pallet_count']===1,'Pasted weight changed.');
    }
    $r['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($r,'Synthetic origin');
    $ranges=[1=>[['74','75'],['80','85']],2=>[['23','28'],['70','73'],['86','87'],['90','94']],
        3=>[['10','15'],['20','22'],['30','37'],['40','40'],['43','46'],['48','51'],['53','57'],['88','89'],['95','98']],
        4=>[['38','39'],['41','42'],['47','47'],['52','52'],['60','64']],5=>[['65','69'],['99','99']]];
    foreach($ranges as $zone=>$items)weightCheck(array_map(static fn($range)=>[$range['from'],$range['to']],$payload['zones'][$zone]['ranges'])===$items,'Pasted PLZ mapping changed: '.$zone);
}
// Different counts, numbers, prefixes, sparse columns and boundaries must stay source-defined.
$variable="\tZone 2\tZone 7\tZone 12\n\tPLZ 01-03\tPLZ 16\tPLZ 58-59\n\t\tPLZ 76-79\t\n2,5\t€ 1,25\t€ 2,50\t€ 3,75\n7\t€ 4,25\t€ 5,50\t€ 6,75";
$r=Selection::validate($variable,'GW');
weightCheck($r['ok']&&$r['zone_numbers']===[2,7,12]&&$r['rows'][0]['weight_to_kg']===2.5,'Variable zones/weights rejected.');
$r['country_code']='DE';$payload=ZoneModelService::payloadFromValidation($r,'Synthetic origin');
foreach([2=>[['01','03']],7=>[['16','16'],['76','79']],12=>[['58','59']]] as $zone=>$ranges){
    weightCheck(array_map(static fn($range)=>[$range['from'],$range['to']],$payload['zones'][$zone]['ranges'])===$ranges,'Variable postal mapping changed.');
}
// One-digit PLZ prefixes as lists (Excel import, offer 855): "2, 3" means PLZ 2xxx and 3xxx.
$single="\t\tZone 1 \tZone 2 \tZone 3\tZone 4\tZone 5\n\t\t2, 3\t4, 5\t 6, 7, 1\t8\t9\nbis\t50\t215,40 €\t215,40 €\t252,30 €\t252,30 €\t252,30 €\nbis\t1750\t€ 532,95\t€ 559,60\t€ 598,77\t€ 718,53\t€ 1.005,94";
$r=Selection::validate($single,'GW');
weightCheck($r['ok']&&$r['schema']==='freight_weight_zones'&&$r['zone_numbers']===range(1,5),'One-digit PLZ lists rejected: '.implode('; ',$r['errors']));
weightCheck(array_values($r['rows'][1]['prices'])===[532.95,559.60,598.77,718.53,1005.94],'One-digit PLZ prices changed.');
$r['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($r,'Synthetic origin');
foreach([1=>[['2','3']],2=>[['4','5']],3=>[['1','1'],['6','7']],4=>[['8','8']],5=>[['9','9']]] as $zone=>$ranges){
    weightCheck(array_map(static fn($range)=>[$range['from'],$range['to']],$payload['zones'][$zone]['ranges'])===$ranges,'One-digit postal mapping changed: '.$zone);
}
// Nutzerentscheidung 09.11.2026: descending ranges stay errors; unclear PLZ are free text; 1-5 digits are PLZ.
weightPlzOutcome(fn(string $v):string=>str_replace("\t2, 3\t","\t".$v."\t",$single),['3-2'],['2,,3','2, 3 Wien','2-35'],['123'],1);
// Four-digit PLZ ranges beside two-digit prefixes; Excel cells with comma plus line break (03.11.2026).
$four="\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\tZone 6\n\t8061-8795\t\"10-28,\n70-75,\n88-94\"\t\"30-37, \n43-57 ,\n95-98 \"\t\"38-42,\n60-69\"\t\"58-59,\n99\"\t8010-8059\n50\t11,70\t13,89\t17,56\t21,21\t17,56\t8,77\n4000\t274,93\t341,47\t413,78\t494,84\t413,78\t202,75";
$r=Selection::validate($four,'GW');
weightCheck($r['ok']&&$r['schema']==='freight_weight_zones'&&$r['zone_numbers']===range(1,6),'Four-digit PLZ rejected: '.implode('; ',$r['errors']));
weightCheck(array_values($r['rows'][1]['prices'])===[274.93,341.47,413.78,494.84,413.78,202.75],'Four-digit PLZ prices changed.');
$r['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($r,'Synthetic origin');
foreach([1=>[['8061','8795']],2=>[['10','28'],['70','75'],['88','94']],3=>[['30','37'],['43','57'],['95','98']],4=>[['38','42'],['60','69']],5=>[['58','59'],['99','99']],6=>[['8010','8059']]] as $zone=>$ranges){
    weightCheck(array_map(static fn($range)=>[$range['from'],$range['to']],$payload['zones'][$zone]['ranges'])===$ranges,'Four-digit postal mapping changed: '.$zone);
}
weightPlzOutcome(fn(string $v):string=>str_replace("\t8010-8059\n","\t".$v."\n",$four),['8059-8010'],['70-75- 88-94','80-8059','8010-805','8010 Graz'],['12345'],6);
// Same matrix as pasted from Excel without quotes: manual line breaks split the PLZ row.
$unquoted=str_replace('"','',$four);
$r=Selection::validate($unquoted,'GW');
weightCheck($r['ok']&&$r['zone_numbers']===range(1,6)&&$r['row_count']===2,'Unquoted line-broken PLZ cells rejected: '.implode('; ',$r['errors']));
weightCheck(array_values($r['rows'][0]['prices'])===[11.70,13.89,17.56,21.21,17.56,8.77]&&$r['rows'][0]['weight_to_kg']===50.0,'Unquoted line-broken PLZ changed prices.');
weightCheck($r['raw']===$unquoted&&Selection::validate($r['raw'],'GW')===$r,'Unquoted source or repeat changed.');
$r['country_code']='AT';$joinedPayload=ZoneModelService::payloadFromValidation($r,'Synthetic origin');
weightCheck($joinedPayload['zones']===$payload['zones'],'Unquoted PLZ mapping differs from quoted Excel cells.');
foreach([
    'too few columns'=>str_replace("\t8010-8059\n","\n",$unquoted),
    'too many columns'=>str_replace("\t8010-8059\n","\t8010-8059\t8060\n",$unquoted),
    'continuation starts empty'=>str_replace("\n99\t","\n\t99\t",$unquoted),
    'break in price row'=>str_replace("50\t11,70\t13,89","50\t11,70\n\t13,89",$four),
    'break before header'=>"Zone\nliste\n".$unquoted,
] as $case=>$bad){
    $x=Selection::validate($bad,'GW');
    weightCheck(!$x['ok']||($case==='break before header'&&array_column($x['rows'],'prices')===array_column($r['rows'],'prices')),'Line-broken PLZ guessed: '.$case);
}
weightPlzOutcome(fn(string $v):string=>str_replace('PLZ 80-85',$v,$paste),['PLZ 85-80'],['PLZ','PLZ x80-85','PLZ 8-85','PLZ 80-85 extra','PLZ PLZ 80-85'],['PLZ 800-850'],1);
foreach(['0','-40','40 lb','40,1234','40x','1e2','1000000000'] as $bad){
    weightCheck(!Selection::validate(str_replace("\n40\t","\n".$bad."\t",$paste),'GW')['ok'],'Malformed weight accepted: '.$bad);
}
weightCheck(!Selection::validate(str_replace('€ 26,92','€ missing',$paste),'GW')['ok'],'Malformed price accepted.');
echo "Pasted weight matrix: 100 exact totals, 20 weights, all postal mappings, 12 formats, variable zones and invalid inputs passed\n";
