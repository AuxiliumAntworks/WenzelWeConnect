<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';

use App\Tenancy\TenantOfferPdfScale;
use App\Tenancy\TenantOfferPdfTable;
use App\Views\OfferBlockRenderer;

$headers=['von','bis','Tarif'];
$rows=[['2,40 m','3,00 m','25,00 EUR'],['3,01 m','4,00 m','50,00 EUR']];
$divider='border-bottom:0.2mm solid #999;margin-bottom:0;';
$costs=['id'=>10,'offer_id'=>7,'block_code'=>'surcharge.length','title'=>'Längenzuschläge','sort_order'=>10];
foreach(['table','scale'] as $kind){
    $block=$costs+['config_json'=>json_encode(['editor'=>$kind])];
    $data=[$kind.'_headers'=>$headers,$kind.'_rows'=>$rows];
    $adapter=$kind==='table'?new TenantOfferPdfTable():new TenantOfferPdfScale();
    $captured=$kind==='table'?$data:$adapter->prepare($block,$data);
    foreach([OfferBlockRenderer::structuredHtml($block,$data),$adapter->render($block,$captured)] as $html){
        $dom=new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);
        $xpath=new DOMXPath($dom);
        documentAssert($xpath->query('//table')->length===2,'Header divider must separate header and body tables for mPDF.');
        documentAssert(str_contains($xpath->query('//table')->item(0)->getAttribute('style'),$divider),'Längenzuschläge header divider missing.');
        documentAssert($xpath->query('//table[1]//th')->length===3&&$xpath->query('//table[1]//td')->length===0,'Divider is not directly below von/bis/Tarif.');
        foreach($headers as $i=>$header)documentAssert($xpath->query('//th')->item($i)->textContent===$header,'Header changed.');
        foreach($rows as $r=>$row)foreach($row as $c=>$value)documentAssert($xpath->query('//td')->item($r*3+$c)->textContent===$value,'Length surcharge value changed.');
        documentAssert($xpath->query('//th')->item(0)->getAttribute('style')===$xpath->query('//td')->item(0)->getAttribute('style'),'Header/body column alignment differs.');
    }
    $other=['block_code'=>'custom.'.$kind,'title'=>'Andere Tabelle','config_json'=>$block['config_json']];
    documentAssert(!str_contains(OfferBlockRenderer::structuredHtml($other,$data),$divider),'Unrelated legacy table acquired a divider.');
    documentAssert(!str_contains($adapter->render($other,$captured),$divider),'Unrelated captured table acquired a divider.');
}
// The stable catalog code keeps the divider when the block is renamed.
foreach(['block_code','code'] as $key){
    $identity=[$key=>'surcharge.length','title'=>'Überlängen','config_json'=>'{"editor":"table"}'];
    documentAssert(str_contains(OfferBlockRenderer::structuredHtml($identity,['table_headers'=>$headers,'table_rows'=>$rows]),$divider),'Renamed length surcharge lost divider.');
}
$costs['config_json']='{"editor":"table"}';
$costs['data_json']=json_encode(['table_headers'=>$headers,'table_rows'=>$rows]);
$withCosts=$stand;$withCosts['content']['offer_block_instances'][]=$costs;
$pdf=$renderer->render($sign($withCosts));
documentAssert(str_starts_with($pdf,'%PDF-'),'Length surcharge PDF failed.');
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf))===2,'Divider introduced an additional page.');
documentAssert($guard->calls===0,'Length surcharge rendering performed live reads.');
if($path=getenv('LENGTH_SURCHARGE_TEST_PDF'))file_put_contents($path,$pdf);
echo "Length surcharge PDF: header divider, preserved values, column alignment, both output paths, unrelated tables and pagination passed.\n";
