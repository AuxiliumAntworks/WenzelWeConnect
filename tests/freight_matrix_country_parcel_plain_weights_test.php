<?php
declare(strict_types=1);
// Nutzerentscheidung 09.11.2026: Paket-Ländermatrix mit „5 kg“-Überschriften (= bis 5 kg),
// optionaler Rückholer-Spalte, ignorierter Kopfzeile „Paket“, Ländern „Name (Name)“ und England → GB.
spl_autoload_register(static function(string $class): void { if(str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; });
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ParcelCountryMatrixPresentation;
function plainWeightCheck(bool $condition, string $message): void { if(!$condition) throw new RuntimeException($message); }

$input=file_get_contents(__DIR__.'/fixtures/freight_matrix_country_parcel_plain_weights.tsv');
foreach([null,'PP'] as $basis){
    $p=Selection::validate($input,$basis);
    plainWeightCheck($p['ok'],implode(';',$p['errors']));
    plainWeightCheck(($p['schema']??'')==='parcel_country_weights','Not recognised as country parcel matrix.');
    plainWeightCheck($p['row_count']===28 && $p['price_count']===196,'Dimensions changed: '.$p['row_count'].'/'.$p['price_count']);
}
$p=Selection::validate($input,'PP');
$layout=$p['metadata']['parcel_country_layout'];
plainWeightCheck(array_column($layout['columns'],'weight_to_kg')===[5.0,10.0,15.0,20.0,25.0,30.0,40.0],'Weights changed.');
plainWeightCheck(array_unique(array_column($layout['columns'],'kind'))===['shipping'],'Collection column invented.');
plainWeightCheck(array_column($layout['columns'],'label')[0]===App\Services\FreightMatrixCatalogService::weightTierLabel(null,5.0),'Label differs from „bis“ import.');
$rows=array_column($p['rows'],null,'country_code');
plainWeightCheck(count($rows)===28 && isset($rows['GB'],$rows['TR'],$rows['NO'],$rows['CH']),'Country mapping lost.');
plainWeightCheck($rows['BE']['prices']===[1=>17.57,20.70,22.65,24.08,26.69,28.12,37.64],'BE prices changed.');
plainWeightCheck($rows['GR']['prices'][7]===304.73 && $rows['HU']['prices'][1]===15.65,'Last/first cells lost.');
plainWeightCheck($layout['countries']['GB']['source_label']==='England (England)' && !$layout['countries']['BE']['island_surcharge'],'Source label or island flag wrong.');

// Same table with „bis“ headers gives identical rows and layout.
$bis=preg_replace('/\t(\d+) kg/u',"\tbis $1 kg",$input);
$b=Selection::validate($bis,'PP');
plainWeightCheck($b['ok'] && $b['rows']===$p['rows'] && $b['metadata']['parcel_country_layout']===$layout,'„bis“ variant differs.');
// Without the „Paket“ title row, as Markdown, CRLF and with plain names.
$lines=explode("\n",rtrim($input));
$noTitle=implode("\n",array_slice($lines,1));
$markdown=implode("\n",array_map(fn($l)=>'|'.str_replace("\t",'|',$l).'|',$lines));
$plainNames=preg_replace('/^(\S+) \(\1\)/mu','$1',$input);
foreach([$noTitle,$markdown,str_replace("\n","\r\n",$input),$plainNames] as $variant){
    $v=Selection::validate($variant,'PP');
    plainWeightCheck($v['ok'] && array_column($v['rows'],'prices','country_code')===array_column($p['rows'],'prices','country_code'),'Variant rejected or changed: '.implode(';',$v['errors']));
}
// Presentation (Angebot/PDF) accepts a layout without collection column.
$group=['zones'=>[],'rows'=>[]];
$presented=ParcelCountryMatrixPresentation::apply($group,json_encode($layout,JSON_THROW_ON_ERROR));
plainWeightCheck(count($presented['zones'])===7 && !str_contains(implode(' ',array_column($presented['zones'],'label')),'Rückholer'),'Presentation rejected or added Rückholer.');
$bad=$layout; $bad['columns'][3]['kind']='collection';
try { ParcelCountryMatrixPresentation::apply($group,json_encode($bad,JSON_THROW_ON_ERROR)); plainWeightCheck(false,'Collection in the middle accepted.'); } catch (DomainException) {}

// Rejections.
$invalid=[
    'descending weights'=>str_replace("\t15 kg","\t3 kg",$input),
    'unknown country'=>str_replace('Belgien (Belgien)','Atlantis (Atlantis)',$input),
    'conflicting parenthesis'=>str_replace('Belgien (Belgien)','Belgien (Polen)',$input),
    'duplicate country'=>$input."Belgien\t€ 1,00\t€ 1,00\t€ 1,00\t€ 1,00\t€ 1,00\t€ 1,00\t€ 1,00\n",
    'missing price'=>str_replace("€ 17,57\t","\t",$input),
    'wrong basis FP'=>['FP',$input],
    'wrong basis VP'=>['VP',$input],
    'single weight column'=>"\t5 kg\t10 kg\nBelgien\t€ 1,00\n",
];
foreach($invalid as $name=>$case){
    [$basis,$text]=is_array($case)?$case:['PP',$case];
    plainWeightCheck(!Selection::validate($text,$basis)['ok'],'Invalid source accepted: '.$name);
}
// Collection column still allowed, but only as last column.
$withReturn="\t\t\tRückholer\n\t5 kg\t10 kg\t10 kg\nBelgien\t1,00\t2,00\t3,00\n";
$r=Selection::validate($withReturn,'PP');
plainWeightCheck($r['ok'] && $r['metadata']['parcel_country_layout']['columns'][3]['kind']==='collection',implode(';',$r['errors']));
plainWeightCheck(!Selection::validate("\t\tRückholer\t\n\t5 kg\t10 kg\t20 kg\nBelgien\t1,00\t2,00\t3,00\n",'PP')['ok'],'Collection column in the middle accepted.');
// Data rows with a weight in column 2 (region weight tariffs) are not hijacked.
plainWeightCheck(!App\Services\FreightMatrixCountryParcelParser::matches(App\Services\FreightMatrixParser::splitLines(file_get_contents(__DIR__.'/fixtures/freight_matrix_weight_regions.tsv'))),'Region weight tariff hijacked.');
echo "Plain weight country parcel: 28 countries, 196 prices, optional Rückholer, title row, „Name (Name)“, England → GB, variants, presentation and rejections passed\n";
