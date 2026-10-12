<?php
declare(strict_types=1);
require __DIR__.'/offer_additional_transit_group_pdf_test.php';
use App\Services\OfferAdditionalTransitService as Transit;
use App\Services\OfferBlockDataService as Data;
use App\Services\OfferPdfPresentationService as Presentation;
use App\Services\OfferPdfGenerationService as Generation;
use App\Views\OfferServiceOptionsRenderer as Renderer;
use App\Views\OfferPdfDocumentRenderer as Document;
use App\Views\OfferContentRenderer as Content;
contactRoleAssert(!Transit::pageBreakFromPost($child,[],[]),'Default page break changed.');
contactRoleAssert(Transit::pageBreakFromPost($child,['additional_transit_page_break_before'=>true],[]),'Old form cleared saved break.');
contactRoleAssert(!Transit::pageBreakFromPost($child,['additional_transit_page_break_before'=>true],['additional_transit_page_break_before'=>'0']),'Break cannot be disabled.');
foreach ([[], 'before', '2'] as $invalid) {
    try { Transit::pageBreakFromPost($child,[],['additional_transit_page_break_before'=>$invalid]);throw new LogicException('Invalid value accepted'); } catch (RuntimeException $expected) {}
}
$data['additional_transit_page_break_before']=Transit::pageBreakFromPost($child,[],['additional_transit_page_break_before'=>'1']);
$contactPdo->exec('CREATE TABLE transit_page_break_roundtrip (data_json TEXT)');
$contactPdo->prepare('INSERT INTO transit_page_break_roundtrip VALUES (?)')->execute([json_encode($data,JSON_THROW_ON_ERROR)]);
$breakChild=$child;$breakChild['data_json']=$contactPdo->query('SELECT data_json FROM transit_page_break_roundtrip')->fetchColumn();
contactRoleAssert(Data::effectiveInstanceData($breakChild)['additional_transit_page_break_before']===true,'Stored option lost during normalization.');
$breakRows=Presentation::prepareRows($contactPdo,['blocks'=>[$parent,$breakChild],'freight'=>[]],10);
$breakHtml=Document::bodyHtml($offer,$breakRows,[],104);
contactRoleAssert(substr_count($breakHtml,Content::pageBreakHtml())===substr_count($html,Content::pageBreakHtml())+1,'Group renderer lost the internal page break.');
$before=substr($breakHtml,0,strpos($breakHtml,'Weitere Laufzeiten'));
contactRoleAssert(str_contains($before,Content::pageBreakHtml()) && !str_contains($before,'Ladehilfe') && strpos($breakHtml,'Weitere Laufzeiten')<strpos($breakHtml,'Ladehilfe'),'Saved page break must remain before transit, followed by additional services.');
$nativeBlock=Transit::resolvePdfDescriptions($breakRows['blocks'][1],$offer,104);
$pages=Renderer::plainPages($nativeBlock,$nativeBlock['_serviceItems']);
contactRoleAssert(count($pages)===2 && $pages[0]==='' && strpos($pages[1],'Weitere Laufzeiten')<strpos($pages[1],'Ladehilfe'),'Native page boundary differs.');
foreach ([[],[$item],[['title'=>'Only additional','description'=>'','price_value'=>'10','countries'=>[]]]] as $onlyItems) {
    contactRoleAssert(!str_contains(Renderer::pdfHtml($breakChild,$onlyItems),Content::pageBreakHtml()),'Empty section produces blank page.');
    contactRoleAssert(count(Renderer::plainPages($breakChild,$onlyItems))<=1,'Native empty section produces blank page.');
}
$pageCount=static function(string $binary): int {$reader=new Mpdf\Mpdf();return $reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($binary));};
$offPdf=Generation::render($contactPdo,$offer,$rows,['font_family'=>'dejavusans'],null,104);
$onPdf=Generation::render($contactPdo,$offer,$breakRows,['font_family'=>'dejavusans'],null,104);
contactRoleAssert($pageCount($onPdf)===$pageCount($offPdf)+1,'Real mPDF page count did not increase by one.');
$native=new App\Pdf\SimplePdf();
$native->addPage();$native->heading('Zusatzleistungen');$native->paragraph('Bestehende Bausteineinleitung');
foreach($pages as $index=>$text){if($index)$native->pageBreak();$native->paragraph($text);}
contactRoleAssert($pageCount($native->output())===2,'Native PDF did not produce separate pages.');
if(isset($argv[1])){file_put_contents($argv[1],$onPdf);file_put_contents($argv[1].'.off.pdf',$offPdf);file_put_contents($argv[1].'.native.pdf',$native->output());}
echo "Transit page break: defaults, old forms, toggle, SQLite roundtrip, grouped PDF, empty sections and real mPDF/native pages passed.\n";
