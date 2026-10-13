<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_inline_ldm_import_test.php';
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function ibcLdmInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_ibc_ldm.tsv'); }
function ibcLdmPrices(): array { return [[515.68,609.18],[650.52,764.19]]; }
$input=ibcLdmInput();
$variants=[$input,str_replace("\t",';',$input),"\xEF\xBB\xBF".str_replace("\n","\r\n",$input),iconv('UTF-8','Windows-1252',$input),str_replace(' ',"\xc2\xa0",$input),str_replace('120x100x100','120 × 100 × 100',$input),str_replace('ldm','Lademeter',$input),str_replace('13,6','13.6',$input),implode("\n",array_map(static fn($line)=>'"'.str_replace("\t",'";"',$line).'"',explode("\n",trim($input)))),"Ignored title\n".$input];
foreach(['FP','VP'] as $basis) foreach($variants as $variant){
 $r=Selection::validate($variant,$basis);
 parcelAssert($r['ok'],implode('; ',$r['errors']));
 parcelAssert($r['row_count']===2&&$r['price_count']===4&&$r['schema']==='loading_measure','IBC matrix shape changed.');
 parcelAssert($r['country_code']===''&&$r['uses_selected_matrix_country']&&!isset($r['metadata']['lm'])&&!isset($r['metadata']['höhe']),'Title overrides selected matrix.');
 foreach([6.0,13.6] as $i=>$measure){
  $row=$r['rows'][$i];
  parcelAssert((float)$row['measure_value']===$measure&&$row['label']===(['6 LDM','13,6 LDM'][$i]),'Measure or label lost.');
  parcelAssert(array_values($row['prices'])===array_map(static fn($p)=>round($p/($basis==='VP'?$measure:1),2),ibcLdmPrices()[$i]),'IBC price differs.');
 }
 parcelAssert(Selection::validate($r['raw'],$basis)===$r,'Repeated import changes parsed values.');
 $r['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($r,'Synthetic origin');
 foreach([1=>'3151',2=>'5280'] as $zone=>$zip){parcelAssert(array_map(static fn($range)=>[$range['from'],$range['to']],$payload['zones'][$zone]['ranges'])===[[$zip,$zip]],'Exact postcode lost.');}
}
foreach(['6,0 kg','bad 6,0 ldm','0 ldm','-6,0 ldm','6,0,0 ldm'] as $bad){parcelAssert(!Selection::validate(str_replace('6,0 ldm',$bad,$input),'FP')['ok'],'Malformed measure accepted: '.$bad);}
foreach(['€ 515,68'=>'bad','Zone2'=>'Zone 1'] as $from=>$to){parcelAssert(!Selection::validate(str_replace($from,$to,$input),'FP')['ok'],'Malformed matrix accepted: '.$from);}
$sparse=Selection::validate(str_replace('€ 609,18','',$input),'FP');
parcelAssert($sparse['ok']&&$sparse['price_count']===3,'Existing sparse price contract changed.');
$late="IBC\tZone 1\tZone 2\n6,0 ldm\t515,68\t609,18\nmax. 120x100x100cm\tPLZ 3151\tPLZ 5280\n13,6 ldm\t650,52\t764,19";
parcelAssert(!Selection::validate($late,'FP')['ok'],'Metadata embedded in data rows accepted.');
$r=Selection::validate("Ignored title\n".str_replace('6,0 ldm','6,0 kg',$input),'FP');
parcelAssert(str_contains(implode('; ',$r['errors']),'Zeile 4:'),'Source error line lost.');
parcelAssert(array_column(Selection::validate($input,'FP')['rows'],'line')===[3,4],'Source row lines lost.');
echo "IBC LDM: exact four prices, both price bases, postcodes, dimensions header, format variants and malformed input passed\n";
