<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\OfferBlockDataService as Data;
use App\Views\OfferBlockRenderer as Renderer;

$table=pdfDocumentTestBlock('custom.table','Tabelle','table');
$data=['table_headers'=>['Größe & Menge','Preis <netto>'],'table_rows'=>[['Dąbek & Åström','EUR 100','Nur Klartext'],['Einzelwert'],null]];
$html=Renderer::structuredHtml($table,$data);
$dom=new DOMDocument();$dom->loadHTML('<?xml encoding="UTF-8">'.$html,LIBXML_NOERROR|LIBXML_NOWARNING);
$xpath=new DOMXPath($dom);
orderingAssertSame(2,$xpath->query('//tbody/tr')->length,'Table rendered a malformed row.');
orderingAssertSame(4,$xpath->query('//tbody/tr/td')->length,'Table did not use the header column count.');
orderingAssertSame('Dąbek & Åström',$xpath->query('//td')->item(0)->textContent,'Visible table text lost Unicode or escaping.');
orderingAssertSame('Preis <netto>',$xpath->query('//th')->item(1)->textContent,'Header escaped into markup.');
orderingAssertSame("Größe & Menge | Preis <netto>\nDąbek & Åström | EUR 100 | Nur Klartext\nEinzelwert",Renderer::structuredPlain($table,$data),'Historical plain-table columns/newlines changed.');
foreach ([[],['table_headers'=>'bad','table_rows'=>[]],['table_headers'=>['A'],'table_rows'=>'bad']] as $bad) {
    orderingAssertSame('',Renderer::structuredHtml($table,$bad),'Invalid table produced HTML.');
    orderingAssertSame('',Renderer::structuredPlain($table,$bad),'Invalid table produced plain text.');
}

$fuel=pdfDocumentTestBlock('surcharge.fuel','Treibstoffzuschlag','scale');
$scale=pdfDocumentTestBlock('custom.scale','Staffel','scale');
orderingAssertSame(['Dieselpreis-Bereich','Zuschlag','Hinweis'],Data::scaleHeadersForOutput([],$fuel),'Fuel headers lost their fallback.');
orderingAssertSame(['Staffel','Wert','Hinweis'],Data::scaleHeadersForOutput(['scale_headers'=>''],$fuel),'Historical empty-string header precedence changed.');
orderingAssertSame(['A','B','C','D','E','F'],Data::scaleHeadersForOutput(['scale_headers'=>' A | B | C | D | E | F | G ']),'Pipe header trim/limit changed.');
$mixed=[['  €  1,20  ','<b>0%</b>',''],"€ 1,30 | 2% | Grüße",[pdfGenerationTestText('€ 1,40 | 3% | Åland')],null,['','','']];
orderingAssertSame([['€ 1,20','0%',''],['€ 1,30','2%','Grüße'],['€ 1,40','3%','Åland']],Data::normalizeScaleRowsForOutput($mixed),'Mixed legacy/Editor.js scale rows changed.');
$fuelData=['scale_rows'=>[['€ 1,20','0%','']],'source_url'=>'https://example.test/?a=1&b=2','adjustment_timing'=>'Monatlich','free_fields'=>['field_1'=>'Dąbek <Åström>','field_2'=>'0']];
$fuelHtml=Renderer::structuredHtml($fuel,$fuelData);
contactRoleAssert(str_contains($fuelHtml, 'border-bottom:0.2mm solid #999;margin-bottom:0;'), 'Fuel header divider must be on the table for mPDF simpleTables.');
contactRoleAssert(str_contains($fuelHtml, '</thead></table><table class="data" style="margin-top:0;">'), 'Fuel divider must follow the headings without extra spacing.');
contactRoleAssert(!str_contains(Renderer::structuredHtml($scale,$fuelData), 'margin-bottom:0;'), 'Fuel header layout must not change other scales.');
contactRoleAssert(str_contains($fuelHtml,'Dieselpreis-Bereich') && str_contains($fuelHtml,'Dąbek &lt;Åström&gt;') && str_contains($fuelHtml,'?a=1&amp;b=2'),'Fuel table lost metadata or escaping.');
orderingAssertSame("Dieselpreis-Bereich | Zuschlag | Hinweis\n€ 1,20 | 0%\n\nQuelle: https://example.test/?a=1&b=2\nPreisanpassung: Monatlich\nZusatzinfo 1: Dąbek <Åström>\nZusatzinfo 2: 0",Renderer::structuredPlain($fuel,$fuelData),'Fuel text lost prices, zero or metadata spacing.');
contactRoleAssert(!str_contains(Renderer::structuredHtml($scale,$fuelData),'offer-block-additional-info'),'Fuel-only metadata leaked into an ordinary scale.');
orderingAssertSame('',Renderer::structuredHtml($fuel,['scale_rows'=>[]]+$fuelData),'Empty fuel scale acquired fallback rows or orphan metadata.');
orderingAssertSame('',Renderer::structuredPlain($fuel,['scale_rows'=>[]]+$fuelData),'Empty fuel scale acquired plain fallback data.');
orderingAssertSame([],Data::additionalInfoItems(['free_fields'=>'invalid']),'Malformed metadata was rendered.');

foreach ([$fuel,$scale] as $block) {
    orderingAssertSame(false,Renderer::contentShouldRenderInPdf(['content'=>"1 | 2\n3 | 4"]+$block,['scale_rows'=>[['1','2']]]),'Imported scale content was duplicated before its table.');
    orderingAssertSame(true,Renderer::contentShouldRenderInPdf(['content'=>'Die Staffel gilt ab September.']+$block,[]),'Introductory scale text was suppressed.');
}
orderingAssertSame(false,Renderer::contentShouldRenderInPdf(pdfDocumentTestBlock('contact.persons','Kontakt','contact_placeholder'),[]),'Contact placeholder acquired duplicate free text.');
orderingAssertSame(true,Renderer::contentShouldRenderInPdf(pdfDocumentTestBlock('custom.text','Text'),[]),'Free-text eligibility changed.');

// Exercise delegation with a real specialized renderer and unchanged arguments.
$destination=pdfDocumentTestBlock('custom.destination','Ziel','destination');
$addresses=['destinations'=>['delivery'=>['name'=>'Dąbek & Åström','city'=>'Graz','country'=>'AT']]];
orderingAssertSame(App\Views\OfferDestinationRenderer::pdfHtml($addresses),Renderer::structuredHtml($destination,$addresses),'Destination HTML delegation changed.');
orderingAssertSame(App\Views\OfferDestinationRenderer::plain($addresses),Renderer::structuredPlain($destination,$addresses),'Destination plain delegation changed.');
orderingAssertSame('',Renderer::structuredPlain(pdfDocumentTestBlock('custom.spot','Spot','freight_spot'),[]),'Extraction changed the historical unsupported native Spot output.');
echo "offer block renderer test passed\n";
