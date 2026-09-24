<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$scale=['id'=>10,'offer_id'=>7,'block_code'=>'surcharge.fuel','title'=>'Treibstoffzuschlag','sort_order'=>10,'content'=>'Es gilt die folgende gespeicherte Staffel.'];
$data=['scale_rows'=>[['bis 1,50 EUR','0 %',''],['ab 1,51 EUR','-2 %','Test & Hinweis']],
 'source_url'=>'https://example.invalid/staffel','adjustment_timing'=>'Monatlich','free_fields'=>['field_1'=>'Gespeicherter Stand'],'post_content'=>'Ende der Staffel.'];
$scale['data_json']=json_encode($data);
$scales=$stand;$scales['content']['offer_block_instances'][]=$scale;
$adapter=new App\Tenancy\TenantOfferPdfScale();$prepared=$adapter->prepare($scale,$data);
$html=$adapter->render($scale,$prepared);
documentAssert(str_contains($html,'border-bottom:0.2mm solid #999;margin-bottom:0;'),'Captured fuel PDF header divider missing');
documentAssert(str_contains($html,'Dieselpreis-Bereich')&&str_contains($html,'0 %')&&str_contains($html,'-2 %')&&str_contains($html,'Test &amp; Hinweis')&&str_contains($html,'Monatlich'),'Scale values missing');
$default=$scale;$default['library_default_data_json']=json_encode($data);
documentAssert($adapter->prepare($default,[])['scale_rows']===$data['scale_rows'],'Captured default scale missing');
$cleared=$adapter->prepare($default,['scale_rows_touched'=>1,'scale_rows'=>[]]);
documentAssert($cleared['scale_rows']===[]&&!str_contains($adapter->render($default,$cleared),'bis 1,50'),'Cleared scale restored defaults');
$legacy=$scale;$legacy['content']='Alt | 9 % | Hinweis';
$legacyData=$adapter->prepare($legacy,['scale_rows_touched'=>true,'scale_rows'=>[]]);
$empty=$scales;$empty['content']['offer_block_instances'][4]=$legacy;$empty['content']['offer_block_instances'][4]['data_json']=json_encode($legacyData);
documentAssert(!str_contains($composer->compose($empty)['body_html'],'Alt |'),'Cleared legacy scale reappeared as text');
foreach(['legacy','editor','extra','nested','flag','headers','info'] as $case){
 $bad=$data;
 if($case==='legacy')$bad['scale_rows']=['A | B | C'];
 if($case==='editor')$bad['scale_rows']=[[json_encode(['blocks'=>[]])]];
 if($case==='extra')$bad['scale_rows']=[['a','b','c','hidden']];
 if($case==='nested')$bad['scale_rows']=[[['nested']]];
 if($case==='flag')$bad['scale_rows_touched']='false';
 if($case==='headers')$bad['scale_headers']=['Bereich','', 'Hinweis'];
 if($case==='info')$bad['free_fields']=['field_1'=>['nested']];
 try{$adapter->render($scale,$adapter->prepare($scale,$bad));throw new RuntimeException('Invalid scale accepted: '.$case);}catch(DomainException){}
}
$body=$composer->compose($scales)['body_html'];
documentAssert(strpos($body,'folgende gespeicherte')<strpos($body,'Dieselpreis-Bereich')&&strpos($body,'Monatlich')<strpos($body,'Ende der Staffel'),'Scale/text order changed');
$pdf=$renderer->render($sign($scales));documentAssert(str_starts_with($pdf,'%PDF-'),'Scale PDF failed');
documentAssert($guard->calls===0,'Scale queried live data');
if($path=getenv('TENANT_SCALE_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured scales: defaults, explicit clearing, zero/negative values, fuel metadata, legacy rejection and zero live reads passed.\n";
