<?php
declare(strict_types=1);
require __DIR__.'/offer_freight_bulkiness_pdf_test.php';
use App\Views\OfferFreightBulkinessRenderer as Renderer;
$customJson=json_encode([['kg'=>'250.5','unit'=>'Europalette'],['kg'=>'9999999.999','unit'=>str_repeat('Langwort',3)],['kg'=>'9999999.999','unit'=>str_repeat('W',30)]],JSON_THROW_ON_ERROR);
$customHtml=Renderer::html($customJson);
$customPdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>'dejavusans','default_font_size'=>10]);
$customPdf->WriteHTML($customHtml.'<p>Unveränderter Folgetext</p>');$customPdf->Output($out.'/custom-mpdf.pdf','F');
$native=new App\Pdf\SimplePdf();Renderer::simplePdf($native,$customJson);$native->paragraph('Unveränderter Folgetext',10,13);file_put_contents($out.'/custom-native.pdf',$native->output());
foreach(['native','mpdf'] as $engine) {
 $lines=[];exec('pdftotext -bbox '.escapeshellarg($out.'/custom-'.$engine.'.pdf').' -',$lines,$code);
 contactRoleAssert($code===0,'PDF extraction failed');
 $dom=new DOMDocument();$dom->loadXML(implode("\n",$lines));
 $text='';foreach($dom->getElementsByTagName('word') as $word){
  contactRoleAssert((float)$word->getAttribute('xMax')<580 && (float)$word->getAttribute('yMax')<800,'Custom unit crosses PDF margin');
  $text.=$word->textContent.' ';
 }
 contactRoleAssert(str_contains($text,'250,5 kg je Europalette') && str_contains($text,'Folgetext'),'Custom unit or following text missing');
 contactRoleAssert(str_contains(str_replace(' ','',$text),str_repeat('Langwort',3)),'Long custom unit missing');
 contactRoleAssert(str_contains(str_replace(' ','',$text),str_repeat('W',30)),'Maximum width unit missing');
}
echo "Custom bulkiness units: native/mPDF wording and long unbroken unit within margins passed\n";
