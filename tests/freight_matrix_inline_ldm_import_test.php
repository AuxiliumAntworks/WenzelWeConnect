<?php
declare(strict_types=1);
require __DIR__.'/freight_matrix_parcel_import_test.php';
use App\Services\FreightMatrixImportSelection as Selection;
use App\Services\ZoneModelService;
function inlineLdmInput(): string { return file_get_contents(__DIR__.'/fixtures/freight_matrix_inline_ldm.tsv'); }
function inlineLdmPrices(): array { return [[46.01,65.02,100.74,129.10,161.44],[57.49,81.27,125.91,161.37,201.82],[76.85,109.32,169.26,217.09,271.45],[94.89,135.50,209.86,269.27,336.68],[113.41,164.18,254.29,326.34,408.21],[129.77,189.83,294.19,377.54,472.46],[146.16,216.43,335.23,430.48,538.84]]; }
$ldmInput=inlineLdmInput();$ldmLines=explode("\n",rtrim($ldmInput,"\n"));
$ldmVariants=[$ldmInput,str_replace("\t",';',$ldmInput),"\xEF\xBB\xBF".str_replace("\n","\r\n",$ldmInput),iconv('UTF-8','Windows-1252',$ldmInput),str_replace(' ',"\xc2\xa0",$ldmInput),implode("\n",array_map('rtrim',$ldmLines)),
    implode("\n",array_map(static fn(string $line):string=>'"'.str_replace("\t",'"'."\t".'"',$line).'"',$ldmLines)),
    "Ignored title DE\nFree heading".$ldmInput,
    str_replace(' LDM',' Lademeter',$ldmInput),str_replace(' LDM',' ldm',$ldmInput),str_replace('0,5 LDM','0.5 LDM',$ldmInput)];
foreach(['FP','VP'] as $basis)foreach($ldmVariants as $variant){
    $r=Selection::validate($variant,$basis);
    parcelAssert($r['ok'],implode('; ',$r['errors']));
    parcelAssert($r['row_count']===7&&$r['price_count']===35&&$r['schema']==='loading_measure','Wrong LDM dimensions/schema.');
    parcelAssert($r['country_code']===''&&$r['uses_selected_matrix_country'],'Source changed matrix country.');
    parcelAssert(empty($r['metadata']['is_parcel_shipping']),'LDM became parcel shipping.');
    foreach($r['rows'] as $i=>$row){
        $measure=(float)(($i+1)/2);
        parcelAssert((float)$row['measure_value']===$measure&&$row['measure_unit']==='LDM'&&$row['label']===str_replace('.',',',(string)$measure).' LDM','Decimal LDM label/value lost.');
        $expected=array_map(static fn(float $p):float=>round($p/($basis==='VP'?$measure:1),2),inlineLdmPrices()[$i]);
        parcelAssert(array_values($row['prices'])===$expected,'Prices shifted or divided by row number.');
    }
    $context=$r;$context['country_code']='AT';$payload=ZoneModelService::payloadFromValidation($context,'Synthetic origin');
    foreach(parcelRanges() as $zone=>$ranges){parcelAssert(array_map(static fn(array $v):array=>[$v['from'],$v['to']],$payload['zones'][$zone]['ranges'])===$ranges,'Wrong postal zone '.$zone);}
    parcelAssert(Selection::validate($r['raw'],$basis)===$r,'Repeated import changes price.');
}
foreach(['FP','VP'] as $basis){
    $r=Selection::validate($ldmInput,$basis);
    parcelAssert($r['rows'][0]['line']===13&&$r['rows'][6]['line']===19,'Original source lines changed.');
    $reference=Selection::validate('LDM'.$ldmInput,$basis);
    parcelAssert($reference['rows']===$r['rows'],'Inline LDM differs from established headed LDM.');
}
foreach(['0 LDM','-0,5 LDM','0,5 kg','1,5 EUP','bad 0,5 LDM','0,5,5 LDM','0,1234 LDM'] as $invalid){
    $r=Selection::validate(str_replace('0,5 LDM',$invalid,$ldmInput),'FP');
    parcelAssert(!$r['ok'],'Invalid or mixed unit accepted: '.$invalid);
}
$r=Selection::validate("Ignored title\n".str_replace('1,5 LDM','1,5 kg',$ldmInput),'FP');
parcelAssert(str_contains(implode('; ',$r['errors']),'Zeile 16:'),'Error line lost after ignored title.');
echo "freight_matrix_inline_ldm_import_test: exact input, 35 FP/VP prices, decimal measures/labels, source lines, all PLZ, formats and mixed-unit errors passed\n";
