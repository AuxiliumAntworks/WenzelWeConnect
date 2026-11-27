<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$table=['id'=>10,'offer_id'=>7,'block_code'=>'custom.table','title'=>'Leistungsübersicht','sort_order'=>10,
 'content'=>'Die folgenden Werte sind im Angebot gespeichert.','data_json'=>json_encode(['table_headers'=>['Leistung','Menge','Preis EUR'],
 'table_rows'=>[['Test & Service',0,'0,00'],['Gutschrift',1,'-12,50'],['Optional']], 'post_content'=>'Ende der Übersicht.'])];
$tables=$stand;$tables['content']['offer_block_instances'][]=$table;
$html=$composer->compose($tables)['body_html'];
documentAssert(str_contains($html,'Test &amp; Service')&&str_contains($html,'<td>0</td>')&&str_contains($html,'-12,50'),'Table values changed');
documentAssert(strpos($html,'folgenden Werte')<strpos($html,'Test &amp; Service')&&strpos($html,'Test &amp; Service')<strpos($html,'Ende der Übersicht'),'Table text order changed');
$adapter=new App\Tenancy\TenantOfferPdfTable();$data=json_decode($table['data_json'],true);
$default=$table;$default['library_default_data_json']=json_encode($data);
documentAssert(str_contains($adapter->render($default,[]),'Test &amp; Service'),'Captured defaults missing');
$override=$data;$override['table_rows']=[['Eigener Stand',2,'5,00']];
documentAssert(!str_contains($adapter->render($default,$override),'Test &amp; Service'),'Template replaced saved rows');
// 27.11.2026 (Wenzel-Umschaltung): wie im bisherigen Weg werden überzählige Zellen nicht ausgegeben statt abzubrechen.
$extra=$data;$extra['table_rows']=[['a','b','c','hidden']];
$extraHtml=$adapter->render($table,$extra);
documentAssert(!str_contains($extraHtml,'hidden')&&str_contains($extraHtml,'>a<'),'Extra cell must be omitted like the existing path');
foreach(['object','headers','encoding','oversize'] as $case){
 $bad=$data;
 if($case==='object')$bad['table_rows']=[[['nested']]];
 if($case==='headers')$bad['table_headers']=[];
 if($case==='encoding')$bad['table_rows']=[["\xFF"]];
 if($case==='oversize')$bad['table_rows']=[[str_repeat('x',20001)]];
 try{$adapter->render($table,$bad);throw new RuntimeException('Invalid table accepted: '.$case);}catch(DomainException){}
}
$pdf=$renderer->render($sign($tables));documentAssert(str_starts_with($pdf,'%PDF-'),'No table PDF');
$long=$tables;$longData=$data;$longData['table_rows']=[];
for($i=1;$i<=120;$i++)$longData['table_rows'][]=['Leistung '.$i,$i,'1,00'];
$long['content']['offer_block_instances'][4]['data_json']=json_encode($longData);
$longPdf=$renderer->render($sign($long));
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($longPdf))>2,'Long table failed to paginate');
documentAssert($guard->calls===0,'Table performed live reads');
if($path=getenv('TENANT_TABLE_TEST_PDF'))file_put_contents($path,$pdf);
echo "Captured tables: saved/default values, zero/negative values, escaping, text order, invalid rows and zero live reads passed.\n";
