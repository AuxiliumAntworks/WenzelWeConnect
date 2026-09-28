<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';

use App\Tenancy\TenantOfferPdfScale;
use App\Tenancy\TenantOfferPdfTable;
use App\Views\OfferBlockRenderer;

$headers=['Art','Ladezeit','Tarif'];
$rows=[['Motorwagen','60 Minuten frei','75,00 EUR / Stunde'],['Sattelzug & Anhänger','90 Minuten frei','95,00 EUR / Stunde']];
$divider='border-bottom:0.2mm solid #999;margin-bottom:0;';
$costs=['id'=>10,'offer_id'=>7,'block_code'=>'surcharge.additional_costs','title'=>'Mehrkosten','sort_order'=>10];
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
        documentAssert(str_contains($xpath->query('//table')->item(0)->getAttribute('style'),$divider),'Mehrkosten header divider missing.');
        documentAssert($xpath->query('//table[1]//th')->length===3&&$xpath->query('//table[1]//td')->length===0,'Divider is not directly below Art/Ladezeit/Tarif.');
        foreach($headers as $i=>$header)documentAssert($xpath->query('//th')->item($i)->textContent===$header,'Header changed.');
        foreach($rows as $r=>$row)foreach($row as $c=>$value)documentAssert($xpath->query('//td')->item($r*3+$c)->textContent===$value,'Additional cost value changed.');
        documentAssert($xpath->query('//th')->item(0)->getAttribute('style')===$xpath->query('//td')->item(0)->getAttribute('style'),'Header/body column alignment differs.');
    }
    $other=['block_code'=>'custom.'.$kind,'title'=>'Andere Tabelle','config_json'=>$block['config_json']];
    documentAssert(!str_contains(OfferBlockRenderer::structuredHtml($other,$data),$divider),'Unrelated legacy table acquired a divider.');
    documentAssert(!str_contains($adapter->render($other,$captured),$divider),'Unrelated captured table acquired a divider.');
}
// Reuse the existing structure classification for renamed and older catalog blocks.
foreach([
    ['block_code'=>'surcharge.additional_costs','title'=>'Wartekosten'],
    ['block_code'=>'custom.table','group_code'=>'costs_additional'],
    ['block_code'=>'custom.table','title'=>'Mehrkosten'],
    ['block_code'=>'custom.table','structure_area'=>'charges_extra'],
] as $identity){
    documentAssert(str_contains(OfferBlockRenderer::structuredHtml($identity+['config_json'=>'{"editor":"table"}'],['table_headers'=>$headers,'table_rows'=>$rows]),$divider),'Existing Mehrkosten identity lost divider.');
}
$costs['config_json']='{"editor":"table"}';
$costs['data_json']=json_encode(['table_headers'=>$headers,'table_rows'=>$rows]);
$withCosts=$stand;$withCosts['content']['offer_block_instances'][]=$costs;
$pdf=$renderer->render($sign($withCosts));
documentAssert(str_starts_with($pdf,'%PDF-'),'Additional costs PDF failed.');
documentAssert($reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf))===2,'Divider introduced an additional page.');
documentAssert($guard->calls===0,'Additional costs rendering performed live reads.');
if($path=getenv('ADDITIONAL_COSTS_TEST_PDF'))file_put_contents($path,$pdf);
echo "Additional costs PDF: header divider, preserved values, column alignment, both output paths, unrelated tables and pagination passed.\n";
