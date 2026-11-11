<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixShipmentTierService as Tier;
function tierAssert(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
function tierInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_pallet_tiers.tsv'); }
function tierPrices(): array { return [[30.41,31.90,44.69,54.84,59.06,69.30],[72.07,100.90,129.23,172.99,223.45,295.53],[86.35,120.89,168.26,207.27,267.71,354.07],[130.43,182.60,208.69,313.04,404.32,534.76],[164.55,230.37,263.28,394.91,510.10,674.64],[189.04,264.67,302.49,453.73,586.07,775.14],[224.64,314.52,359.44,539.16,696.40,921.04],[269.59,377.43,431.32,646.98,835.69,1105.28],[278.02,389.23,444.83,667.25,861.85,1139.89]]; }
function tierRegions(): array { return [1=>'Graz',2=>'Stmk., südl.Bgld.',3=>'Wien, nördl.Bgld. Ktn.',4=>'Sbg., NÖ, OÖ',5=>'Tirol, Osttirol',6=>'Vorarlberg']; }
function tierLabels(): array { return ['1 Pal.','bis 3 Pal.','bis 5 Pal.','bis 10 Pal.','bis 15 Pal.','bis 20 Pal.','bis 25 Pal.','bis 30 Pal.','Komplettladung']; }
$input=tierInput();$lines=explode("\n",rtrim($input,"\n"));
$markdown=implode("\n",array_map(static fn(string $line):string=>'| '.implode(' | ',explode("\t",$line)).' |',$lines));
$markdown=preg_replace('/\n/',"\n| --- | --- | --- | --- | --- | --- | --- |\n",$markdown,1);
$variants=[$input,$markdown,str_replace("\t",';',$input),str_replace("\n\tGraz","\nGraz",$input),"\xEF\xBB\xBF".str_replace("\n","\r\n",$input),iconv('UTF-8','Windows-1252',$input),str_replace(' ',"\xc2\xa0",$input),"Freier Titel\n".$input,implode("\n",array_map(static fn(string $line):string=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$lines)),str_replace(['ZONE 1','Graz','bis 3 Pal.'],['**ZONE 1**','**Graz**','**bis 3 Pal.**'],$markdown)];
foreach($variants as $variant) foreach([null,'VP'] as $basis){
 $r=Selection::validate($variant,$basis);tierAssert($r['ok'],implode('; ',$r['errors']));
 tierAssert($r['row_count']===9&&$r['price_count']===54&&$r['zone_numbers']===range(1,6),'Dimensions.');
 tierAssert($r['metadata']['zone_labels']===tierRegions(),'Regions.');
 foreach($r['rows'] as $i=>$row){
  tierAssert($row['pallet_count']===[1,3,5,10,15,20,25,30,0][$i]&&$row['label']===tierLabels()[$i],'Quantity/bound/full load lost.');
  tierAssert(array_values($row['prices'])===tierPrices()[$i],'Shipment price converted.');
  tierAssert($row['weight_to_kg']===null&&$row['weight_from_kg']===null,'Invented weight.');
 }
 tierAssert(Selection::validate($r['raw'],$basis)===$r,'Repeat differs.');
}
foreach(['FP','PP','GW'] as $basis)tierAssert(!Selection::validate($input,$basis)['ok'],'Wrong basis accepted.');
foreach([
 str_replace('ZONE 6','ZONE 5',$input),str_replace('Graz','',$input),str_replace('Graz',str_repeat('X',121),$input),str_replace('Graz','<script>x</script>',$input),
 str_replace('bis 5 Pal.','bis 3 Pal.',$input),str_replace('bis 5 Pal.','bis 2 Pal.',$input),str_replace('bis 3 Pal.','bis 0 Pal.',$input),str_replace('bis 3 Pal.','bis 100000 Pal.',$input),
 str_replace('30,41','',$input),str_replace('30,41','bad 30,41',$input),str_replace('30,41','30,41,00',$input),str_replace('30,41','99999999999',$input),
 str_replace("\tGraz\t","\tGraz\t\t",$input),$input.$lines[10],str_replace($lines[1]."\n",'',$input),$input."wrong row\n",$input."bis 40 Pal.\t1\t2\t3\t4\t5\t6\n",str_replace('bis 3 Pal.','Komplett',$input),
] as $invalid)tierAssert(!Selection::validate($invalid,'VP')['ok'],'Invalid input accepted.');
foreach(['0,00'=>0.0,'1.450,00'=>1450.0,'1.450'=>1450.0,'1 450,00'=>1450.0,'30,41 €'=>30.41] as $raw=>$expected){$r=Selection::validate(str_replace('30,41',$raw,$input),'VP');tierAssert($r['ok']&&$r['rows'][0]['prices'][1]===$expected,'Price notation.');}
$r=Selection::validate(str_replace('Graz','Anderer Ort – Werk Süd',$input),'VP');tierAssert($r['ok']&&$r['metadata']['zone_labels'][1]==='Anderer Ort – Werk Süd','Locations fixed.');
tierAssert(Tier::total(Tier::definition('bis 3 Pal.'),72.07)===72.07,'Existing up-to calculation not used.');
tierAssert(Tier::total(Tier::definition('Komplett'),278.02)===278.02,'Full-load total.');
// Nutzerentscheidung 09.11.2026: „Eup“ wie „Pal.“; Folgezeilen der Zonenbezeichnung mit Komma verbinden.
$eup="\tZone 1\tZone 2\tZone 3\tZone 4\tZone 5\n\tBilla 2355 Wr.Neudorf\tBilla 4694 Ohlsdorf\tSpar 4600 Wels\tSpar 3100 St.Pölten\tSpar Ebergassing\n\t\t\tSpar 4614 Marchtrenk\t\t\nbis 33 Eup\t€ 545,00\t€ 685,00\t€ 685,00\t€ 595,00\t€ 545,00\n";
foreach([null,'VP'] as $basis){
 $r=Selection::validate($eup,$basis);tierAssert($r['ok']&&$r['schema']==='pallet_tier_text_zones',implode('; ',$r['errors']));
 tierAssert($r['metadata']['zone_labels']===[1=>'Billa 2355 Wr.Neudorf',2=>'Billa 4694 Ohlsdorf',3=>'Spar 4600 Wels, Spar 4614 Marchtrenk',4=>'Spar 3100 St.Pölten',5=>'Spar Ebergassing'],'Multi-line labels.');
 tierAssert(count($r['rows'])===1&&$r['rows'][0]['label']==='bis 33 Pal.'&&$r['rows'][0]['pallet_count']===33&&$r['rows'][0]['prices']===[1=>545.0,2=>685.0,3=>685.0,4=>595.0,5=>545.0],'Eup tier.');
}
foreach(['bis 33 EUP','bis 33 Eup.','bis 33 Europaletten'] as $unit)tierAssert(Selection::validate(str_replace('bis 33 Eup',$unit,$eup),'VP')['rows'][0]['label']==='bis 33 Pal.','Eup variant '.$unit);
foreach([str_replace("\t\t\tSpar 4614 Marchtrenk","\t\t\t".str_repeat('X',110),$eup),str_replace('Spar 4614 Marchtrenk','<b>x</b>',$eup),$eup."\t\t\tNachzügler\t\t\n",str_replace("\t\t\tSpar 4614 Marchtrenk\t\t","\t\t\tSpar 4614 Marchtrenk\t\t\tX",$eup)] as $invalid)tierAssert(!Selection::validate($invalid,'VP')['ok'],'Invalid multi-line label accepted.');
// Nutzerentscheidung 09.11.2026: Palettenpreise (FP) are unchanged prices per load unit, also with text zones.
$fp=Selection::validate($eup,'FP');tierAssert($fp['ok']&&$fp['rows'][0]['label']==='bis 33 Pal.'&&$fp['rows'][0]['mode']==='FP'&&$fp['rows'][0]['prices'][1]===545.0,'FP Eup tier not kept per load unit.');
tierAssert(!Selection::validate($eup,'PP')['ok'],'Wrong basis accepted for Eup.');
echo "Pallet tiers: 54 exact totals, 9 tiers, 6 variable text zones, shared Stückgut calculation, formats and rejection passed\n";

// Nutzerentscheidung 10.11.2026: „x Lademittel“ ist in Staffeltabellen für jede Menge zulässig
// (genau diese Menge); Sendungspreise bleiben unverändert, kein Info-Text.
$exact=Selection::validate(str_replace('bis 3 Pal.','3 Pal.',$input),'VP');
tierAssert($exact['ok'],'Exact quantity rejected: '.implode('; ',$exact['errors']));
tierAssert($exact['rows'][1]['label']==='3 Pal.'&&$exact['rows'][1]['pallet_count']===3&&$exact['rows'][1]['info']==='','Exact quantity row.');
tierAssert(array_values($exact['rows'][1]['prices'])===tierPrices()[1],'Exact quantity shipment price multiplied.');
tierAssert(!Tier::isBound('3 Pal.')&&Tier::definition('3 Pal.')===null,'Stored label semantics changed.');
echo "OK exact quantities\n";
