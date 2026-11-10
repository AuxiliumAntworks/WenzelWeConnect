<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function weightCheck(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function weightPrices(): array { return [
[34.85,40.07,40.46,54.13,64.97],[44.08,52.98,53.50,71.58,85.90],[52.54,64.94,65.58,87.74,105.28],
[58.74,67.57,68.23,91.28,109.54],[69.47,79.89,80.67,107.92,129.51],[79.12,90.97,91.87,122.92,147.50],
[89.20,102.57,103.58,138.59,166.30],[97.57,112.21,113.32,151.61,181.93],[106.80,122.83,124.05,165.93,199.13],
[116.94,134.50,135.82,181.70,218.04],[128.10,147.34,148.80,199.05,238.86],[138.13,158.85,160.43,214.62,257.54],
[148.16,170.38,172.06,230.18,276.23],[160.00,184.00,185.83,248.61,298.33],[168.02,193.21,195.12,261.04,313.24],
[179.36,206.26,208.31,278.66,334.41],[181.16,208.33,210.39,281.45,337.75],[182.96,210.41,212.49,284.27,341.13],
[184.80,212.51,214.62,287.12,344.54],[186.64,214.63,216.77,289.99,347.98],[197.31,226.90,229.14,306.54,367.84],
]; }
function weightLimits(): array { return [50,...range(100,2000,100)]; }
$input=file_get_contents(__DIR__.'/fixtures/freight_matrix_weight.tsv');
$lines=explode("\n",rtrim($input,"\n"));
$markdown=implode("\n",array_map(static fn(string $line):string=>'| '.implode(' | ',explode("\t",$line)).' |',$lines));
$markdown=preg_replace('/\n/',"\n| --- | --- | --- | --- | --- | --- |\n",$markdown,1);
foreach ([$input,$markdown,str_replace("\t",';',$input),"\xEF\xBB\xBF".str_replace("\n","\r\n",$input),str_replace(' ',"\xc2\xa0",$input),implode("\n",array_map('rtrim',$lines)),"Titel mit 999 kg DE\n".$input,preg_replace('/^(\d+) kg/m','bis $1 kg',$input),str_replace('-', '–', $input),implode("\n",array_map(static fn(string $line):string=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$lines))] as $variant) {
    $r=Selection::validate($variant,'GW');
    weightCheck($r['ok'],implode('; ',$r['errors']));
    weightCheck($r['row_count']===21&&$r['price_count']===105&&$r['zone_numbers']===range(1,5),'Dimensions changed.');
    weightCheck($r['price_basis']==='GW'&&$r['country_code']===''&&empty($r['metadata']['is_parcel_shipping']),'Context or parcel classification changed.');
    foreach($r['rows'] as $i=>$row){
        weightCheck(array_values($row['prices'])===weightPrices()[$i],'Shipment total changed.');
        weightCheck($row['pallet_count']===1&&$row['weight_from_kg']===null&&$row['weight_to_kg']===(float)weightLimits()[$i],'Weight used as quantity or wrong boundary.');
    }
    weightCheck(Selection::validate($r['raw'],'GW')===$r,'Repeat changed.');
    $r['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($r,'Synthetic origin');
    $expected=[1=>[['80','85']],2=>[['74','75'],['86','89']],3=>[['90','95']],4=>[['96','98']],5=>[['99','99']]];
    foreach($expected as $zone=>$ranges)weightCheck(array_map(static fn(array $r):array=>[$r['from'],$r['to']],$payload['zones'][$zone]['ranges'])===$ranges,'Postal column changed in zone '.$zone);
}
weightCheck(Selection::fromRequest(['matrix_import_price_basis'=>'GW'])==='GW','Request rejected.');
foreach([
str_replace('Zone 5','Zone 4',$input),str_replace('80-85','',$input),str_replace('80-85','85-80',$input),
str_replace('100 kg','50 kg',$input),str_replace('100 kg','49 kg',$input),str_replace('50 kg','0 kg',$input),str_replace('50 kg','50 lb',$input),str_replace('50 kg','50,1234 kg',$input),
str_replace('34,85','',$input),str_replace('34,85','34,85x',$input),str_replace('34,85','<script>1</script>',$input),str_replace('34,85','100000000,00',$input),
$input."2100 kg\t1\t2\t3\t4\t5\t999",str_replace("\t80-85","80-85",$input),str_replace("\tZone 3","\t\tZone 3",$input),
] as $bad)weightCheck(!Selection::validate($bad,'GW')['ok'],'Invalid data accepted.');
// Nutzerentscheidung 09.11.2026: an unclear PLZ is free text; then all zones are text zones.
$text=Selection::validate(str_replace('74-75','wrong 74-75',$input),'GW');
weightCheck($text['ok']&&$text['schema']==='freight_weight_text_zones'&&!isset($text['metadata']['plz_rows'])&&str_contains($text['metadata']['zone_labels'][2],'wrong 74-75'),'Unclear PLZ not imported as free text.');
foreach(['freight_matrix_parcel_weight.tsv','freight_matrix_europallet.tsv','freight_matrix_country_parcel.tsv'] as $fixture)weightCheck(!Selection::validate(file_get_contents(__DIR__.'/fixtures/'.$fixture),'GW')['ok'],'Wrong format accepted as GW.');
echo "Weight matrix: 105 totals, 21 weights, 5 postal zones, formats and invalid input passed\n";

$extraInput=file_get_contents(__DIR__.'/fixtures/freight_matrix_weight_additional.tsv');
$extraLine="je weitere 100 kg\t10,25\t0,00\t12,35\t14,50\t20,99";
$extraMarkdown=implode("\n",array_map(static fn(string $line):string=>'| '.implode(' | ',explode("\t",$line)).' |',explode("\n",rtrim($extraInput,"\n"))));
foreach([$extraInput,str_replace("\t",';',$extraInput),$extraMarkdown,str_replace('je weitere 100 kg','JE  WEITERE 100 KG.',$extraInput),str_replace(' ',"\xc2\xa0",$extraInput)] as $variant){
    $r=Selection::validate($variant,'GW');
    weightCheck($r['ok'],implode('; ',$r['errors']));
    weightCheck($r['row_count']===22&&$r['price_count']===110,'Additional row/count lost.');
    $last=$r['rows'][21];
    weightCheck($last['label']==='je weitere 100 kg'&&$last['is_additional_weight']&&$last['weight_from_kg']===null&&$last['weight_to_kg']===null,'Additional label became a weight boundary.');
    weightCheck(array_values($last['prices'])===[10.25,0.0,12.35,14.5,20.99]&&$last['pallet_count']===1,'Additional prices were calculated.');
    foreach(array_slice($r['rows'],0,21) as $i=>$tier){
        $expected=Selection::validate($input,'GW')['rows'][$i];unset($tier['line'],$expected['line']);
        weightCheck($tier===$expected,'Existing tiers changed.');
    }
}
foreach([$extraInput.$extraLine,$extraInput."2100 kg\t1\t2\t3\t4\t5",implode("\n",array_slice($lines,0,4))."\n".$extraLine,str_replace('10,25','missing',$extraInput),str_replace('10,25','',$extraInput),str_replace('je weitere 100 kg','je weitere 200 kg',$extraInput),str_replace('je weitere 100 kg','<b>je weitere 100 kg</b>',$extraInput),rtrim($extraInput)."\t999"] as $bad){
    weightCheck(!Selection::validate($bad,'GW')['ok'],'Invalid additional row accepted.');
}
echo "Additional weight tariff: labels, unchanged prices incl. zero, formats, order, duplicates and errors passed\n";
