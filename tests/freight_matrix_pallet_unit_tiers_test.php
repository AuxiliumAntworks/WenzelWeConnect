<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class):void{if(str_starts_with($class,'App\\'))require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';});
function unitTierCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
use App\Services\FreightMatrixImportSelection as Selection;
$source=file_get_contents(__DIR__.'/fixtures/freight_matrix_pallet_unit_tiers.tsv');
$markdown=implode("\n",array_map(fn($line)=>'| '.implode(' | ',explode("\t",$line)).' |',explode("\n",rtrim($source,"\n"))));
$variants=[$source,str_replace('Paletten','Pal.',$source),str_replace('Paletten','Palette',$source),str_replace("\t",';',$source),$markdown,"\xEF\xBB\xBF".str_replace("\n","\r\n",$source),str_replace(' ',"\xc2\xa0",$source),"Titel\n".$source];
foreach($variants as $input){
 $v=Selection::validate($input,'FP');unitTierCheck($v['ok'],json_encode($v['errors']));
 unitTierCheck($v['schema']==='pallet_tier_postal_zones'&&$v['price_basis']==='FP','Wrong schema/basis');
 unitTierCheck(array_column($v['rows'],'pallet_count')===[15,33]&&array_column($v['rows'],'label')===['bis 15 Pal.','bis 33 Pal.'],'Upper limits');
 unitTierCheck(array_map(fn($r)=>$r['prices'][1],$v['rows'])===[167.81,341.41]&&array_column($v['rows'],'mode')===['FP','FP'],'Prices converted');
 $v['country_code']='AT';$geo=App\Services\ZoneModelService::payloadFromValidation($v,'AT 8141 Test');unitTierCheck($geo['zones'][1]['ranges']===[['from'=>'1000','to'=>'9999','label'=>'PLZ 1000-9999']],'Wrong postal area');
}
foreach([str_replace('33','15',$source),str_replace('33','14',$source),str_replace('15 Paletten','0 Paletten',$source),str_replace('15 Paletten','100000 Paletten',$source),str_replace('167,81','bad 167,81',$source),str_replace('167,81','',$source),str_replace('1xxx-9xxx','',$source),$source."Komplett\t500\n",$source."bis 40 Paletten\t5\t99\n"] as $invalid){unitTierCheck(!Selection::validate($invalid,'FP')['ok'],'Invalid input accepted: '.$invalid);}
// Nutzerentscheidung 09.11.2026: a region name instead of PLZ is a text zone with unchanged FP unit prices.
$text=Selection::validate(str_replace('1xxx-9xxx','Graz',$source),'FP');unitTierCheck($text['ok']&&$text['schema']==='pallet_tier_text_zones'&&array_map(fn($r)=>$r['prices'][1],$text['rows'])===[167.81,341.41],'FP text zone');
$unclear=Selection::validate(str_replace('1xxx-9xxx','1xxx-bad',$source),'FP');unitTierCheck($unclear['ok']&&$unclear['metadata']['zone_labels']===[1=>'1xxx-bad'],'Unclear PLZ is free text');
foreach(['PP','GW'] as $basis)unitTierCheck(!Selection::validate($source,$basis)['ok'],'Wrong basis accepted');
$v=Selection::validate(str_replace(["\tZone 1","\t1xxx-9xxx","167,81","341,41"],["\tZone 1\tZone 2","\t1xxx-4xxx\t5xxx-9xxx","167,81\t123,45","341,41\t234,56"],$source),'FP');unitTierCheck($v['ok']&&$v['price_count']===4,'Multiple postal zones');
echo "Pallet unit tier parser: exact user input, 8 formats, unchanged unit prices/upper bounds/postal ranges, invalid cases and 2 zones passed\n";
