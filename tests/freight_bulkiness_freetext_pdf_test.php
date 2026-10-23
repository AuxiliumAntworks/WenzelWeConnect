<?php
declare(strict_types=1);
require __DIR__.'/freight_bulkiness_units_pdf_test.php';
$texts=['bis 1.750 kg / Stellplatz – nach Vereinbarung',str_repeat('W',500),str_repeat('Langer Text mit Sondermaßen und Zusatzvereinbarung. ',9),'<b>Keine Formatierung</b> & mehr'];
$texts=[...$texts,...array_fill(0,8,str_repeat('Mehrseitiger Freitext mit Sondermaßen. ',12))];
$json=json_encode(array_map(static fn($text)=>['text'=>$text],$texts),JSON_THROW_ON_ERROR);
$pdf=new Mpdf\Mpdf(['tempDir'=>$out.'/mpdf','default_font'=>'dejavusans','default_font_size'=>10]);
$pdf->WriteHTML(App\Views\OfferFreightBulkinessRenderer::html($json).'<p>Unveränderter Folgetext</p>');$pdf->Output($out.'/freetext-mpdf.pdf','F');
$native=new App\Pdf\SimplePdf();App\Views\OfferFreightBulkinessRenderer::simplePdf($native,$json);$native->paragraph('Unveränderter Folgetext',10,13);file_put_contents($out.'/freetext-native.pdf',$native->output());
foreach(['native','mpdf'] as $engine) {
 $lines=[];exec('pdftotext -bbox '.escapeshellarg($out.'/freetext-'.$engine.'.pdf').' -',$lines,$code);
 contactRoleAssert($code===0,'PDF extraction failed');
 $dom=new DOMDocument();$dom->loadXML(implode("\n",$lines));$text='';
 foreach($dom->getElementsByTagName('word') as $word) {
  contactRoleAssert((float)$word->getAttribute('xMax')<580 && (float)$word->getAttribute('yMax')<800,'Free text crosses PDF margin');
  $text.=$word->textContent.' ';
 }
 contactRoleAssert($dom->getElementsByTagName('page')->length>1,'Multipage fixture did not cross a page');
 contactRoleAssert(substr_count($text,'Mehrseitiger')===96,'Multipage text lost');
 contactRoleAssert(str_contains($text,'nach Vereinbarung') && str_contains($text,'Folgetext') && !str_contains($text,'kg je'),'Free text missing or suffix added');
 contactRoleAssert(str_contains(str_replace([' ','Sperrigkeit:'],'',$text),str_repeat('W',500)),'Unbroken long text truncated');
 contactRoleAssert(str_contains($text,'<b>Keine Formatierung</b> & mehr'),'Markup changed plain text');
}
echo "Free text: native/mPDF complete content, wrapping, margins, escaping and following text passed\n";
