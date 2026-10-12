<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
use App\Services\PdfFooterTemplateService as Footer;
$dir=getenv('PDF_FOOTER_TEST_OUTPUT')?:sys_get_temp_dir().'/weconnect-footer-render';
if(!is_dir($dir))mkdir($dir,0700,true);
$case=$argv[1]??'two';
$template=match($case){
 'empty'=>'{"blocks":[]}',
 'wide'=>str_repeat('W',200).'<br>{{customer_name}}',
 'single'=>'{{offer_number}} / {{customer_name}} / {{offer_date}}',
 'two'=>'Alle Angaben je Lademittel in Euro, netto zzgl. 20% USt.<br>{{offer_number}} / {{offer_date}} / {{customer_name}}',
 'long'=>implode('<br>',array_map(static fn($i)=>'Fußzeile '.$i.': '.str_repeat('Langer Hinweistext ',9),range(1,8))).'<br>{{offer_number}} / {{customer_name}}',
 default=>throw new RuntimeException('Unknown fixture'),
};
contactTestSettings(['pdf_footer_left_template'=>Footer::editorValue($template),'pdf_font_size_footer'=>'7.5','pdf_footer_enabled'=>'1']);
$offer=pdfGenerationTestOffer();$rows=pdfGenerationTestRows();
$rows['blocks'][1]['content']=pdfGenerationTestText(implode('<br>',array_map(static fn($i)=>'Inhalt '.$i.' – synthetische PDF-Prüfung',range(1,120))));
$settings=['margin_left'=>20,'margin_right'=>20,'margin_top'=>35,'margin_bottom'=>25,'font_family'=>'Helvetica','font_size_base'=>10];
$bytes=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,104);
file_put_contents($dir.'/'.$case.'-mpdf.pdf',$bytes);
$native=new App\Pdf\SimplePdf(20,20,35,25);
$native->setFooter(App\Views\OfferPdfDocumentRenderer::footerPlainLeft($offer),7.5);
for($i=1;$i<=120;$i++)$native->paragraph('Inhalt '.$i.' – synthetische PDF-Prüfung');
file_put_contents($dir.'/'.$case.'-native.pdf',$native->output());
echo 'PASS rendered '.$case."\n";
