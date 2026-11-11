<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function regionAssert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function regionInput():string{return file_get_contents(__DIR__.'/fixtures/freight_matrix_weight_regions.tsv');}
function regionPrices():array{return [[10.36,13.09,20.91,24.14,26.98],[19.77,20.30,33.34,40.69,43.68]];}
// Nutzerentscheidung 10.11.2026: mehrzeilige Zonentexte einheitlich mit „, “ verbinden.
function regionNames():array{return [1=>'Graz',2=>'Steiermark Rest',3=>'Kärnten, Burgenland, Wien',4=>'NÖ, OÖ, SBG',5=>'Tirol, Vorarlberg'];}
$input=regionInput();$lines=explode("\n",rtrim($input,"\n"));
$markdown=implode("\n",array_map(static fn($l)=>'| '.implode(' | ',explode("\t",$l)).' |',$lines));
$markdown=preg_replace('/\n/',"\n| --- | --- | --- | --- | --- | --- | --- |\n",$markdown,1);
$variants=[$input,$markdown,str_replace("\t",';',$input),"\xEF\xBB\xBF".str_replace("\n","\r\n",$input),iconv('UTF-8','Windows-1252',$input),str_replace(' ',"\xc2\xa0",$input),"Freier Titel\n".$input,
implode("\n",array_map(static fn($l)=>'"'.str_replace("\t",'"'."\t".'"',$l).'"',$lines)),
str_replace(['Zone 1','Graz','100 kg'],['**Zone 1**','**Graz**','**100 kg**'],$markdown),
implode("\n",array_map(static fn($l)=>rtrim($l,"\t"),$lines)),
str_replace('1/2 Pal.','Ignoriertes Lademittel',$input),
implode("\n",array_map(static fn($l)=>implode("\t",array_slice(explode("\t",$l),1)),$lines))];
foreach($variants as $variant){
 $r=Selection::validate($variant,'GW');regionAssert($r['ok'],implode('; ',$r['errors']));
 regionAssert($r['schema']==='freight_weight_text_zones'&&$r['row_count']===2&&$r['price_count']===10&&$r['zone_numbers']===range(1,5),'Wrong schema/dimensions');
 regionAssert($r['metadata']['zone_labels']===regionNames()&&!isset($r['metadata']['lm'])&&$r['country_code']==='','Source changed context');
 foreach($r['rows'] as $i=>$row){regionAssert($row['pallet_count']===1&&$row['info']===''&&$row['weight_from_kg']===null&&$row['weight_to_kg']===[100.0,200.0][$i]&&$row['label']==='bis '.([100,200][$i]).' kg','Pallet/weight changed');regionAssert(array_values($row['prices'])===regionPrices()[$i],'Prices changed');}
 $context=$r;$context['country_code']='DE';$payload=ZoneModelService::payloadFromValidation($context,'Synthetic origin');
 regionAssert($payload['text_zones']===true&&array_column($payload['zones'],'name')===array_values(regionNames())&&!array_filter(array_column($payload['zones'],'ranges')),'Text zones lost or postal ranges invented');
 regionAssert(Selection::validate($r['raw'],'GW')===$r,'Repeat differs');
}
foreach([
 str_replace('Zone 5','Zone 4',$input),str_replace('Graz','',$input),str_replace('Graz',str_repeat('X',121),$input),str_replace('Graz','<script>alert(1)</script>',$input),
 str_replace('100 kg','0 kg',$input),str_replace('200 kg','100 kg',$input),str_replace('200 kg','90 kg',$input),str_replace('200 kg','200 lb',$input),
 str_replace('10,36','',$input),str_replace('10,36','missing',$input),str_replace('10,36','1,2,3',$input),str_replace('10,36','9999999999',$input),
 $input."\t\tZusätzliche Region\n",$input."1/2 Pal.\t300 kg\t1\t2\t3\t4\t5\t6\n",
 str_replace("\tGraz\t","\tGraz\t\t",$input),str_replace("\t\tZone 1","\t\t\tZone 1",$input),
] as $bad)regionAssert(!Selection::validate($bad,'GW')['ok'],'Invalid accepted: '.$bad);
// Nutzerentscheidung 09.11.2026: mixed PLZ and region names make all zones free text.
$mixed=Selection::validate(str_replace('Graz','80-85',$input),'GW');
regionAssert($mixed['ok']&&$mixed['schema']==='freight_weight_text_zones'&&in_array('80-85',$mixed['metadata']['zone_labels'],true),'Mixed PLZ/region not imported as free text.');
foreach(['0,00'=>0.0,'1.450,00'=>1450.0,'1.450'=>1450.0,'1 450,00'=>1450.0] as $raw=>$price){$r=Selection::validate(str_replace('10,36',$raw,$input),'GW');regionAssert($r['ok']&&$r['rows'][0]['prices'][1]===$price,'Price notation differs');}
$extra=$input."\tje weitere 100 kg\t1\t2\t3\t4\t5\n";$r=Selection::validate($extra,'GW');regionAssert($r['ok']&&$r['row_count']===3&&$r['rows'][2]['weight_to_kg']===null,'Existing additional row not supported');
echo "Region weight import: 10 unchanged prices, five text zones, ignored source load unit, formats, repeat and rejection tests passed\n";
