<?php
declare(strict_types=1);
require __DIR__.'/../app/bootstrap.php';
use App\Services\{FreightMatrixAiGrid as Grid,FreightMatrixAiValidation as Validation};
function quantityCheck(bool $ok,string $message):void{if(!$ok)throw new LogicException($message);}
function relabel(array $fixture,array $labels):array{
 [$source,$mapping,$basis]=$fixture;$rows=(new Grid($source))->cells;
 foreach($labels as $i=>$label){$cell=$mapping['tiers'][$i]['label_cell'];$rows[$cell['r']][$cell['c']]=$label;}
 $source=implode("\n",array_map(static fn($r)=>implode("\t",$r),$rows));
 $walk=static function($v)use(&$walk,$rows){if(!is_array($v))return $v;if(isset($v['r'],$v['c'],$v['t'])){$v['t']=$rows[$v['r']][$v['c']];return $v;}return array_map($walk,$v);};
 return [$source,$walk($mapping),$basis];
}
$fixtures=json_decode(file_get_contents(__DIR__.'/fixtures/freight_matrix_ai.json'),true);
[$euroSource,$euroMapping,$euroBasis]=$fixtures['pallet_vp'];$euroMapping['currency']='€';
quantityCheck((new Validation(new Grid($euroSource)))->validate($euroMapping,$euroBasis)['preview']['rows'][1]['prices'][1]===78.1,'Euro symbol rejected');
$euroMapping['currency']='USD';try{(new Validation(new Grid($euroSource)))->validate($euroMapping,$euroBasis);throw new LogicException('Foreign currency imported as EUR');}catch(RuntimeException){}
foreach(['Pal','EUP','EWP','Box','Kiste','ldm','Transportbehälter','Sonder-Colli'] as $unit)foreach(['','ab','bis'] as $prefix)foreach(['FP','VP'] as $basis){
 [$source,$mapping]=relabel($fixtures['pallet_vp'],['1 '.$unit,trim($prefix.' 2 '.$unit)]);
 $mapping['tiers'][1]['kind']=match($prefix){'ab'=>'quantity_from','bis'=>'quantity_up_to',default=>'quantity'};
 $result=(new Validation(new Grid($source)))->validate($mapping,$basis);
 quantityCheck($result['preview']['rows'][1]['prices'][1]===78.1,'Unit/prefix changed amount: '.$unit);
 if($prefix!=='')quantityCheck(str_starts_with($result['preview']['rows'][1]['label'],$prefix.' '),'Lost quantity prefix');
}
[$source,$mapping]=relabel($fixtures['pallet_vp'],['1 kg','2 kg']);
try{(new Validation(new Grid($source)))->validate($mapping,'VP');throw new LogicException('kg treated as colli quantity');}catch(RuntimeException){}
[$source,$mapping]=relabel($fixtures['pallet_vp'],['1kg','2kg']);
try{(new Validation(new Grid($source)))->validate($mapping,'VP');throw new LogicException('kg without space treated as colli quantity');}catch(RuntimeException){}
foreach([['kg 50','kg 100','je weitere 100 kg'],['50 kg','bis 100 kg','pro weitere angefangene 100 kg']] as $labels){
 [$source,$mapping]=relabel($fixtures['weight'],$labels);$result=(new Validation(new Grid($source)))->validate($mapping,'GW');
 quantityCheck($result['preview']['rows'][0]['weight_to_kg']===50.0,'Lost kg tier');
 quantityCheck($result['preview']['rows'][2]['is_additional_weight']===true,'Lost additional 100kg tier');
 quantityCheck($result['preview']['rows'][2]['prices'][1]===12.0,'Additional price changed');
}
[$source,$mapping]=$fixtures['weight'];$mapping['tiers'][2]['weight_to_kg']=100;
quantityCheck((new Validation(new Grid($source)))->validate($mapping,'GW')['preview']['rows'][2]['is_additional_weight']===true,'Literal 100kg increment rejected');
$mapping['tiers'][2]['weight_to_kg']=99;try{(new Validation(new Grid($source)))->validate($mapping,'GW');throw new LogicException('Wrong increment accepted');}catch(RuntimeException){}
// Decimal quantities use the existing decimal storage path regardless of their caption.
foreach(['ldm','Box','Kiste'] as $unit){
 [$source,$mapping]=relabel($fixtures['ldm'],['0,5 '.$unit,'bis 1,2 '.$unit]);
 $result=(new Validation(new Grid($source)))->validate($mapping,'VP');
 quantityCheck($result['preview']['rows'][0]['measure_value']===0.5&&str_starts_with($result['preview']['rows'][1]['label'],'bis '),'Decimal quantity or prefix lost');
}
echo "Quantity semantics: free colli captions, ab/bis/exact, FP/VP prices, decimal quantities, kg before/after value, additional 100kg and kg/quantity separation passed\n";
