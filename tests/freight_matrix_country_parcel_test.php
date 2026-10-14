<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void { if(str_starts_with($class,'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php'; });
use App\Services\FreightMatrixImportSelection as Selection;
function countryParcelCheck(bool $condition,string $message): void { if(!$condition) throw new RuntimeException($message); }
$input=file_get_contents(__DIR__.'/fixtures/freight_matrix_country_parcel.tsv');
$expected=Selection::validate($input,'PP');
countryParcelCheck($expected['ok'],implode(';',$expected['errors']));
countryParcelCheck($expected['row_count']===34 && $expected['price_count']===263,'Source dimensions changed.');
$layout=$expected['metadata']['parcel_country_layout'];
countryParcelCheck(array_column($layout['columns'],'weight_to_kg')===[3.0,5.0,10.0,15.0,20.0,25.0,31.5,31.5],'Weights changed.');
countryParcelCheck($layout['columns'][8]['kind']==='collection' && $layout['columns'][7]['kind']==='shipping','Collection confused with shipping.');
countryParcelCheck(array_keys(array_filter($layout['countries'],fn($c)=>$c['island_surcharge']))===['DE','DK','EE','FI','FR','HR','NL','SE','NO'],'Island country mapping changed.');
$rows=array_column($expected['rows'],null,'country_code');
countryParcelCheck($rows['AT']['prices']===[1=>8.25,10.69,12.62,15.53,20.02,24.38,28.47,28.47],'AT prices changed.');
countryParcelCheck($rows['DE']['prices'][8]===55.09 && $rows['BG']['prices'][8]===null && $rows['NO']['prices'][8]===null,'Collection availability/price changed.');
countryParcelCheck($rows['LV']['prices'][7]===577.46 && $rows['GB']['prices'][8]===58.66 && isset($rows['LI'],$rows['BA']),'Country aliases or final cells lost.');
$lines=explode("\n",rtrim($input));
$markdown=implode("\n",array_map(fn($l)=>'|'.str_replace("\t",'|',$l).'|',$lines));
$variants=[$input,str_replace("\t",';',$input),$markdown,"\xEF\xBB\xBF".str_replace("\n","\r\n",$input),iconv('UTF-8','Windows-1252',$input),str_replace(' ',"\xc2\xa0",$input),preg_replace('/(?<=\t)([0-9]+,[0-9]+)/u','€ $1',$input),str_replace("\t-","\t€            -   ",$input)];
foreach($variants as $v)foreach([null,'PP'] as $basis){$p=Selection::validate($v,$basis);countryParcelCheck($p['ok'],implode(';',$p['errors'])); countryParcelCheck($p['rows']===$expected['rows'],'Variant changes prices/countries.');}
foreach([str_replace('Rückholer','',$input),str_replace('bis 5 kg','bis 3 kg',$input),str_replace('8,25','',$input),str_replace('8,25','8,2xx',$input),$input."Österreich\t1\t2\t3\t4\t5\t6\t7\t8",str_replace('Belgien','Atlantis',$input),str_replace('8,25','-1,00',$input)] as $bad) countryParcelCheck(!Selection::validate($bad,'PP')['ok'],'Invalid source accepted.');
foreach(['FP','VP'] as $basis) countryParcelCheck(!Selection::validate($input,$basis)['ok'],'Wrong basis accepted.');
$header=implode("\n",array_slice($lines,0,2))."\n";
$values="\t1,25\t2,50\t3,75\t4,00\t5,25\t6,50\t7,75\t-\n";
$variable=$header.'Japan**'.$values.'Kanada'.$values.'AT'.$values.'Neuseeland**'.$values;
$parsed=Selection::validate($variable,'PP');
countryParcelCheck($parsed['ok'],implode(';',$parsed['errors']));
countryParcelCheck(array_column($parsed['rows'],'country_code')===['JP','CA','AT','NZ'],'Variable country order/subset changed.');
countryParcelCheck(array_keys(array_filter($parsed['metadata']['parcel_country_layout']['countries'],fn($c)=>$c['island_surcharge']))===['JP','NZ'],'Island markers still depend on original countries.');
countryParcelCheck($parsed['rows'][0]['info']==='** Inselzuschlag (PLZ-Liste auf Anfrage)'&&$parsed['rows'][1]['info']==='','Postcode note lost or added to unmarked country.');
foreach(App\Services\ShippingnetAddressFormatService::COUNTRY_NAMES as $code=>$label){
    foreach([$code,$label] as $name){
        $single=Selection::validate($header.$name.$values,'PP');
        countryParcelCheck($single['ok']&&$single['rows'][0]['country_code']===$code,'Central catalog country rejected: '.$name);
    }
}
foreach(['** > Inselzuschlag (PLZ-Liste auf Anfrage)','** Inselzuschlag (PLZ-Liste auf Anfrage)'] as $note){
    $withNote=Selection::validate($variable.$note,'PP');
    countryParcelCheck($withNote['ok']&&$withNote['rows']===$parsed['rows'],'Footnote treated as tariff row.');
}
foreach([$variable.'JP'.$values,$header.'Atlantis'.$values,$header.'ZZ'.$values,$variable.'** > Inselzuschlag (PLZ-Liste auf Anfrage)'.$values] as $bad){
    countryParcelCheck(!Selection::validate($bad,'PP')['ok'],'Unknown/duplicate country or tariff data disguised as note accepted.');
}
echo "country parcel: 34 countries, 263 prices, 9 unavailable cells, 9 island markers and formats passed\n";
echo "Variable country catalog, order, subset, single country, aliases and postcode-list footnote passed\n";
