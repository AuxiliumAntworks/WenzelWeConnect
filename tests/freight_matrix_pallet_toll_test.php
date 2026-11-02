<?php
declare(strict_types=1);
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) require_once dirname(__DIR__).'/app/'.str_replace('\\','/',substr($class,4)).'.php';
});
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\FreightMatrixPalletToll as Toll;
function tollCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$source=file_get_contents(__DIR__.'/fixtures/freight_matrix_pallet_toll.tsv');
$expected=[[21.58,0.26,21.84],[31.83,0.51,32.34],[41.54,0.77,42.31],[48.01,1.03,49.04],[50.49,1.28,51.77],[55.56,1.53,57.09],[62.58,1.78,64.36]];
$table=array_map(static fn(string $line): array => explode("\t",$line),explode("\n",trim($source)));
$markdown=implode("\n",array_map(static fn(array $row): string=>'| '.implode(' | ',$row).' |',$table));
$flat='';foreach($table as $row)foreach($row as $cell)$flat.="| &#x20;&#x20;&#x20; |\n| ------------------ |\n**".$cell."**\n\n";
foreach ([$source,str_replace("\t",';',$source),$markdown,$flat,"\xef\xbb\xbf".str_replace("\n","\r\n",$source),iconv('UTF-8','Windows-1252',$source),str_replace('€ ',"€\xc2\xa0",$source)] as $input) {
    foreach([null,'FP'] as $basis) {
        $v=Selection::validate($input,$basis);tollCheck($v['ok'],implode(' ',$v['errors']));
        tollCheck($v['schema']===Toll::SCHEMA&&$v['row_count']===7&&$v['price_count']===14,'Incorrect dimensions.');
        foreach($expected as $i=>[$freight,$toll,$total])tollCheck($v['rows'][$i]['prices']===[1=>$freight,2=>$toll]&&$v['rows'][$i]['total']===$total,'Price or total changed.');
        tollCheck(count($v['warnings'])===2,'Missing corrected-total warnings.');
        tollCheck($v['country_code']===''&&!isset($v['metadata']['zone_labels']),'Geography invented.');
        $ai=(new App\Services\FreightMatrixAiService(static function(){throw new RuntimeException('Provider must not be called for this exact text format.');}))->extract($input,'FP');
        tollCheck($ai['preview']===$v,'Reviewed text differs from deterministic import.');
    }
}
foreach(['VP','PP','GW'] as $basis)tollCheck(!Selection::validate($source,$basis)['ok'],'Wrong basis accepted.');
foreach([
    str_replace('€ 0,26','',$source), str_replace('€ 0,26','-0,26',$source), str_replace('€ 0,26','0,260',$source),
    str_replace('€ 0,26','=1+2',$source), str_replace('€ 0,26','1.250',$source), str_replace('€ 0,26','100000000',$source),
    str_replace('2 Pal.','1 Pal.',$source), str_replace('2 Pal.','0 Pal.',$source), str_replace('2 Pal.','bis 2 Pal.',$source),
    str_replace('Maut Inl.','Maut Ausland',$source), $source."8 Pal.\t2,00\t1,00\t3,00\textra\n",
] as $invalid)tollCheck(!Selection::validate($invalid,'FP')['ok'],'Malformed source accepted.');
$zero=Selection::validate("Pal.\tFracht\tMaut Inl.\tGesamt\n1 Pal.\t0\t0\t0",'FP');tollCheck($zero['ok']&&$zero['rows'][0]['total']==0,'Zero rejected.');
echo "Pallet toll parser: TSV, CSV, Markdown, flat chat, encoding, all 21 expected values, recomputation, basis and malformed inputs passed\n";

$complete=file_get_contents(__DIR__.'/fixtures/freight_matrix_pallet_toll_complete.tsv');
foreach (['komplett','Komplett','KOMPLETT','Komplettladung'] as $label) {
    $v=Selection::validate(str_replace('komplett',$label,$complete),'FP');
    tollCheck($v['ok'] && $v['row_count']===14 && $v['price_count']===28,'Complete source rejected.');
    $last=$v['rows'][13];
    tollCheck($last['label']==='Komplettladung' && $last['pallet_count']===0 && $last['prices']===[1=>107.89,2=>7.67] && $last['total']===115.56,'Full load misinterpreted.');
    tollCheck($v['rows'][11]['total']===87.27 && count($v['warnings'])===3,'Third correction missing.');
    tollCheck(App\Services\OfferFreightLoadingUnits::rowLabel($last['label'],[],Toll::BASIS)==='Komplettladung','Loading-unit display changed full load.');
}
foreach ([$complete."Komplettladung\t1\t2\t3\n",str_replace('komplett','0 Pal.',$complete),str_replace('komplett','ab komplett',$complete)] as $invalid) tollCheck(!Selection::validate($invalid,'FP')['ok'],'Duplicate/ambiguous full load accepted.');
$ai=(new App\Services\FreightMatrixAiService(static function(){throw new RuntimeException('No provider expected.');}))->extract($complete,'FP');
tollCheck($ai['preview']['row_count']===14,'Reviewed complete matrix lost a row.');
echo "Full source: 14 rows, 28 components, full-load label/amounts, three corrected totals, duplicates and reviewed import passed\n";

$layout=['version'=>3,'kind'=>'pallet_toll','components'=>Toll::COLUMNS,'price_basis'=>'FP'];
foreach(['custom','', 'PALLET_TOLL'] as $type) tollCheck(Toll::isMatrix(['tariff_basis'=>$type,'parcel_country_layout'=>json_encode($layout)]),'Stored identity lost.');
foreach(['', '{', '{}', json_encode(['kind'=>'pallet_toll'])] as $raw) {
    tollCheck(!Toll::isMatrix(['tariff_basis'=>'custom','parcel_country_layout'=>$raw]),'Unproven custom matrix reinterpreted.');
}
