<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_einwegpalette_import_test.php';
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function freeHeaderInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_free_header.tsv'); }
function freeHeaderPrices(): array { return [[54.97,58.04,68.84,83.43,104.30,119.94],[45.34,52.65,62.18,75.68,94.59,113.50],[39.66,52.49,55.90,75.46,94.32,113.18],[34.00,49.95,53.40,71.80,89.75,107.71],[28.51,49.90,52.96,71.73,89.66,107.59],[26.18,42.88,50.01,61.64,77.05,92.46]]; }
$free=freeHeaderInput();$lines=explode("\n",rtrim($free,"\n"));
$variants=[$free,str_replace("\t",';',$free),"\xEF\xBB\xBF".str_replace("\n","\r\n",$free),iconv('UTF-8','Windows-1252',$free),str_replace('€ ',"€\xc2\xa0",$free),implode("\n",array_map('rtrim',$lines))];
$variants[]=implode("\n",array_map(static fn(string $line):string=>'|'.str_replace("\t",'|',$line).'|',$lines));
$variants[]=implode("\n",array_map(static fn(string $line):string=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$lines));
foreach(['','anything','Preise pro Europalette','Preise pro Einwegpalette','AT','Land','Paletten','123','Preis je IBC'] as $prefix)$variants[]=str_replace('dfgdfgfd',$prefix,$free);
$variants[]="Irrelevant\tTitle\nLand\tDE\nLademittel\tIBC\nGewicht\t999999\n".implode("\n",array_slice($lines,2));
$variants[]=implode("\n",array_slice($lines,2));
foreach(['FP','VP'] as $basis)foreach($variants as $variant){
 $r=Selection::validate($variant,$basis);
 euroAssert($r['ok'],implode('; ',$r['errors']));
 euroAssert($r['country_code']===''&&$r['uses_selected_matrix_country'],'Title supplied country.');
 euroAssert($r['zone_numbers']===range(1,6)&&$r['row_count']===6&&$r['price_count']===36,'Dimensions differ.');
 foreach(['lm','gewicht','hoehe','land','source_title'] as $key)euroAssert(!isset($r['metadata'][$key]),'Ignored preamble leaked: '.$key);
 foreach($r['rows'] as $i=>$row){
  $expected=array_map(static fn(float $p):float=>round($p/($basis==='VP'?$i+1:1),2),freeHeaderPrices()[$i]);
  euroAssert(array_values($row['prices'])===$expected,'Price changed or shifted: '.$basis.' row '.$i);
 }
 $r['country_code']='AT';
 euroAssert(ZoneModelService::payloadFromValidation($r,'Synthetic origin')['zones']===ZoneModelService::payloadFromValidation(Selection::validate(euroInput()),'Synthetic origin')['zones'],'Postal mapping differs.');
 $repeat=Selection::validate($r['raw'],$basis);
 euroAssert($repeat['rows']===$r['rows'],'Repeat conversion differs.');
}
foreach([str_replace('Zone 6','Zone 5',$free),str_replace('€ 54,97','',$free),str_replace('€ 54,97','bad 54,97',$free),str_replace('PLZ 65-69','',$free),str_replace("2\tPal.","2\tkg",$free),$free."7\tPal.\t1\t2\t3\t4\t5\t6\t99"] as $invalid){euroAssert(!Selection::validate($invalid,'FP')['ok'],'Invalid input accepted.');}
foreach(['','unknown',[],null] as $bad){try{Selection::fromRequest(['matrix_import_price_basis'=>$bad]);throw new LogicException('Invalid basis accepted.');}catch(RuntimeException $e){}}
euroAssert(Selection::fromRequest([])===null,'Open old form broken.');
foreach(['FP','VP'] as $basis){
 euroAssert(Selection::fromRequest(['matrix_import_price_basis'=>$basis])===$basis,'Request basis lost.');
 foreach(['FP','VP'] as $sourceMode){
  $r=Selection::validate("Zonen\tAT\t1\t2\n3\t$sourceMode\t100,00\t60,00",$basis);
  euroAssert($r['ok']&&$r['rows'][0]['prices'][1]===($basis==='VP'?33.33:100.0),'Explicit basis not applied exactly once to legacy source.');
 }
 $r=Selection::validate("Ignored title\nDE\tZone 1\tZone 2\nPLZ\t80-85\t60-69\n2 EUP\t100,00\t60,00",$basis);
 euroAssert($r['ok']&&$r['country_code']===''&&$r['rows'][0]['prices'][1]===($basis==='VP'?50.0:100.0),'Simple schema selection differs.');
}
euroAssert(Selection::validate(euroInput())===App\Services\FreightMatrixParser::validate(euroInput()),'Legacy callers changed.');
echo "freight_matrix_import_selection_test: explicit bases, 36 prices, preamble ignored, layouts, zones, old forms and invalid inputs passed\n";
foreach(['FP','VP'] as $basis){
 $r=Selection::validate("Ignored title\nLDM\tZone 1\n0,4\t100,00\n0,8\t200,00",$basis);
 euroAssert($r['ok']&&$r['rows'][1]['prices'][1]===($basis==='VP'?250.0:200.0),'LDM shipment price divided by row number.');
 $r=Selection::validate("Ignored title\nAT\tGewicht\tGewicht\tZone 1\nAnzahl\tvon\tbis\tPreis\n2\t10\t20\t100,00",$basis);
 euroAssert($r['ok']&&$r['rows'][0]['weight_from_kg']===10.0&&$r['rows'][0]['weight_to_kg']===20.0&&$r['rows'][0]['prices'][1]===($basis==='VP'?50.0:100.0),'Technical weight columns changed.');
}
echo "freight_matrix_import_selection_test: existing LDM and weight-column data preserved with explicit basis\n";
