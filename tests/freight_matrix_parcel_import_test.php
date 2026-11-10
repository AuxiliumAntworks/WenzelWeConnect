<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php'; }
});
use App\Services\FreightMatrixParser as Parser;
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function parcelAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function parcelInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_parcel_weight.tsv'); }
function parcelPrices(): array { return [10.64,12.45,14.25,16.29,20.06,23.21,26.64]; }
function parcelWeights(): array { return [3.0,5.0,10.0,15.0,20.0,25.0,31.5]; }
function parcelRanges(): array { return [
    1=>[['8000','8199']], 2=>[['7400','7599'],['8200','8599']],
    3=>[['1000','1999'],['2200','3299'],['3400','3499'],['4000','4099'],['4300','4699'],['4800','4999'],['5300','5399'],['5500','5699'],['7000','7399'],['8600','9599']],
    4=>[['2000','2199'],['3300','3399'],['3500','3999'],['4100','4299'],['4700','4799'],['5000','5299'],['5400','5499'],['5700','5799'],['6200','6399'],['9600','9899']],
    5=>[['6000','6199'],['6400','6999'],['9900','9999']],
]; }
$input=parcelInput();$lines=explode("\n",rtrim($input,"\n"));
$markdown=implode("\n",array_map(static fn(string $line):string=>'| '.implode(' | ',explode("\t",$line)).' |',$lines));
$markdown=preg_replace('/\n/',"\n| --- | --- | --- | --- | --- | --- |\n",$markdown,1);
$alignedLines=$lines;foreach(range(1,11) as $i){$alignedLines[$i]="\t".rtrim($lines[$i],"\t");}
$aligned=implode("\n",$alignedLines);
$variants=[$input,$aligned,$markdown,str_replace("\t",';',$input),implode("\n",array_map('rtrim',$lines)),"\xEF\xBB\xBF".str_replace("\n","\r\n",$input),iconv('UTF-8','Windows-1252',$input),str_replace(' ',"\xc2\xa0",$input),str_replace('xx-', 'xx–', $input),"Ignored title DE\n".$input,
    implode("\n",array_map(static fn(string $line):string=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$lines))];
foreach($variants as $variant)foreach([null,'PP'] as $basis){
    $r=Selection::validate($variant,$basis);
    parcelAssert($r['ok'],implode('; ',$r['errors']));
    parcelAssert($r['row_count']===7&&$r['price_count']===35&&$r['zone_numbers']===range(1,5),'Wrong dimensions.');
    parcelAssert($r['country_code']===''&&$r['price_basis']==='PP'&&$r['metadata']['is_parcel_shipping']===1,'Context/parcel metadata lost.');
    foreach($r['rows'] as $i=>$row){
        parcelAssert($row['pallet_count']===1&&$row['mode']==='FP'&&$row['weight_from_kg']===null&&$row['weight_to_kg']===parcelWeights()[$i],'Weight used as quantity or lower bound invented.');
        parcelAssert(array_values($row['prices'])===array_fill(0,5,parcelPrices()[$i]),'Package price changed.');
    }
    $context=$r;$context['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($context,'Synthetic origin');
    foreach(parcelRanges() as $zone=>$ranges){
        $actual=array_map(static fn(array $range):array=>[$range['from'],$range['to']],$payload['zones'][$zone]['ranges']);
        parcelAssert($actual===$ranges,'Postal mapping differs: zone '.$zone.' '.json_encode($actual));
    }
    parcelAssert(Selection::validate($r['raw'],$basis)===$r,'Repeat import differs.');
}
parcelAssert(Selection::fromRequest(['matrix_import_price_basis'=>'PP'])==='PP','Request option rejected.');
foreach(['FP','VP'] as $basis){parcelAssert(!Selection::validate($input,$basis)['ok'],'Conflicting price basis accepted.');}
foreach([
    str_replace('Zone 5','Zone 4',$input),str_replace('80xx-81xx','',$input),str_replace('80xx-81xx','81xx-80xx',$input),
    str_replace('bis 5 kg','bis 3 kg',$input),str_replace('bis 5 kg','bis 2 kg',$input),str_replace('bis 3 kg','bis 0 kg',$input),str_replace('bis 5 kg','bis 5 lb',$input),str_replace('bis 5 kg','bis 5,1234 kg',$input),
    str_replace('12,45 €','',$input),str_replace('12,45 €','bad 12,45 €',$input),str_replace('12,45 €','12,45,00 €',$input),str_replace('12,45 €','1EUR2,45',$input),
    $input."bis 40 kg\t1\t2\t3\t4\t5\t999",$input."\n80xx-81xx",str_replace("80xx-81xx\t", "80xx-81xx\t\t", $input),
] as $invalid){parcelAssert(!Selection::validate($invalid,'PP')['ok'],'Invalid parcel input accepted: '.$invalid);}
// Nutzerentscheidung 09.11.2026: an unclear PLZ is free text; then all zones are text zones.
$text=Selection::validate(str_replace('60xx-61xx','wrong 60xx-61xx',$input),'PP');
parcelAssert($text['ok']&&$text['schema']==='parcel_weight_zones'&&!empty($text['metadata']['text_zones'])&&!isset($text['metadata']['plz_rows'])&&str_contains(implode('|',$text['metadata']['zone_labels']??[]),'wrong 60xx-61xx'),'Unclear parcel PLZ not free text.');
$text['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($text,'Synthetic origin');
parcelAssert(!empty($payload['text_zones'])&&!array_filter(array_column($payload['zones'],'ranges')),'Free-text parcel zones got postal ranges.');
foreach(['0,00'=>0.0,'-1,50'=>-1.5,'1.450,00'=>1450.0,'1.450'=>1450.0,'1 450,00'=>1450.0] as $raw=>$expected){
    $r=Selection::validate(str_replace('10,64',$raw,$input),'PP');parcelAssert($r['ok']&&$r['rows'][0]['prices'][1]===$expected,'Price notation differs.');
}
// Existing column-based weight matrices also support the explicit package basis.
$r=Selection::validate("AT\tGewicht\tGewicht\tZone 1\nAnzahl\tvon\tbis\tPreis\n1\t\t31,5\t26,64",'PP');
parcelAssert($r['ok']&&$r['rows'][0]['prices'][1]===26.64&&$r['rows'][0]['weight_to_kg']===31.5&&$r['price_basis']==='PP','Existing package matrix broken.');
$r=Selection::validate("Zonen\tAT\t1\n2\tVP\t26,64",'PP');
parcelAssert($r['ok']&&$r['rows'][0]['prices'][1]===26.64,'Explicit unit package price divided.');
echo "freight_matrix_parcel_import_test: 35 prices, weights, all postal ranges, layouts, PP, repeat and invalid inputs passed\n";
