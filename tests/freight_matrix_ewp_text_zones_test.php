<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) { require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; }
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function ewpAssert(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }
function ewpInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_ewp_text_zones.tsv'); }
function ewpPrices(): array { return [[24.78,33.10,34.74,42.62,45.92,53.83],[27.98,37.38,39.21,48.11,51.82,60.79]]; }
function ewpRegions(): array { return [1=>'Graz',2=>'Stmk., südl.Bgld.',3=>'Wien, nördl.Bgld. Ktn.',4=>'Sbg., NÖ, OÖ',5=>'Tirol, Osttirol',6=>'Vorarlberg']; }
$input=ewpInput();$lines=explode("\n",rtrim($input,"\n"));
$markdown=implode("\n",array_map(static fn(string $line):string=>'| '.implode(' | ',explode("\t",$line)).' |',$lines));
$markdown=preg_replace('/\n/',"\n| --- | --- | --- | --- | --- | --- | --- |\n",$markdown,1);
$variants=[$input,$markdown,str_replace("\t",';',$input),str_replace("\n\tGraz","\nGraz",$input),"\xEF\xBB\xBF".str_replace("\n","\r\n",$input),iconv('UTF-8','Windows-1252',$input),str_replace(' ',"\xc2\xa0",$input),str_replace(' - ', ' – ', $input),"Freier Titel\n".$input,
    implode("\n",array_map(static fn(string $line):string=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$lines)),str_replace(['ZONE 1','Graz','EWP - 100kg'],['**ZONE 1**','**Graz**','**EWP - 100kg**'],$markdown)];
foreach($variants as $variant)foreach([null,'FP'] as $basis){
    $r=Selection::validate($variant,$basis);
    ewpAssert($r['ok'],implode('; ',$r['errors']));
    ewpAssert($r['row_count']===2&&$r['price_count']===12&&$r['zone_numbers']===range(1,6),'Wrong dimensions.');
    ewpAssert($r['country_code']===''&&$r['price_basis']==='FP'&&empty($r['metadata']['is_parcel_shipping']),'Context or price basis changed.');
    ewpAssert($r['metadata']['zone_labels']===ewpRegions(),'Region labels differ.');
    foreach($r['rows'] as $i=>$row){
        ewpAssert($row['pallet_count']===1&&$row['mode']==='FP'&&$row['weight_from_kg']===null&&$row['weight_to_kg']===[100.0,150.0][$i],'Weight used as quantity or lower bound invented.');
        ewpAssert(array_values($row['prices'])===ewpPrices()[$i],'Unit prices changed.');
    }
    $context=$r;$context['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($context,'Synthetic origin');
    ewpAssert($payload['text_zones']===true&&array_column($payload['zones'],'name')===array_values(ewpRegions()),'Text zone payload lost.');
    ewpAssert(!array_filter(array_column($payload['zones'],'ranges')),'Postal ranges invented.');
    ewpAssert(Selection::validate($r['raw'],$basis)===$r,'Repeated parsing differs.');
}
foreach(['VP','PP'] as $basis) ewpAssert(!Selection::validate($input,$basis)['ok'],'Wrong basis accepted.');
foreach([
 str_replace('ZONE 6','ZONE 5',$input),str_replace('Graz','',$input),str_replace('Graz',str_repeat('X',121),$input),str_replace('Graz','<script>alert(1)</script>',$input),
 str_replace('EWP - 150kg','EWP - 100kg',$input),str_replace('EWP - 150kg','EWP - 90kg',$input),str_replace('EWP - 100kg','EWP - 0kg',$input),str_replace('EWP - 150kg','EWP - 150lb',$input),
 str_replace('24,78 €','',$input),str_replace('24,78 €','bad 24,78 €',$input),str_replace('24,78 €','24,78,00 €',$input),str_replace('24,78 €','99999999999 €',$input),
 str_replace("\tGraz\t", "\tGraz\t\t", $input),$input."EWP - 200kg\t1\t2\t3\t4\t5\t6\t999",str_replace($lines[1]."\n",'',$input),$input."wrong row\n",
] as $invalid) ewpAssert(!Selection::validate($invalid,'FP')['ok'],'Invalid input accepted: '.$invalid);
foreach(['0,00'=>0.0,'1.450,00'=>1450.0,'1.450'=>1450.0,'1 450,00'=>1450.0] as $raw=>$expected){
 $r=Selection::validate(str_replace('24,78',$raw,$input),'FP');ewpAssert($r['ok']&&$r['rows'][0]['prices'][1]===$expected,'Price notation differs.');
}
$other=$payload;$other['zones'][1]['name']='Other region';
ewpAssert(ZoneModelService::zoneSignature($payload)!==ZoneModelService::zoneSignature($other),'Different text zones collide.');
$other=$payload;$other['zones'][1]['ranges']=[['from'=>'8000','to'=>'8199']];
ewpAssert(ZoneModelService::zoneSignature($payload)!==ZoneModelService::zoneSignature($other),'Text and postal zones collide.');
echo "EWP text zones: 12 prices, 2 upper weights, 6 regions, formats, repeat and rejection tests passed\n";
