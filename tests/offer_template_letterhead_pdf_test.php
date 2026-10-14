<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
use App\Services\OfferPdfGenerationService as Generation;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT); INSERT INTO offer_templates VALUES(101,"annual"),(102,"daily"); CREATE TABLE offer_template_letterheads(tenant_id INT,template_id INT,pdf_bytes BLOB,sha256 TEXT)');
$source=getenv('LETTERHEAD_EVIDENCE_DIR');
if($source && is_file($source.'/combined.pdf')){$bytes=file_get_contents($source.'/combined.pdf');}
else{$paper=new Mpdf\Mpdf();$paper->WriteHTML('<div style="position:absolute;left:15mm;top:5mm">JAHRESOFFERTE TESTBRIEFPAPIER</div>');$paper->AddPage();$paper->WriteHTML('<div style="position:absolute;left:15mm;top:5mm">FOLGESEITEN TESTBRIEFPAPIER</div>');$bytes=$paper->Output('','S');}
$q=$contactPdo->prepare('INSERT INTO offer_template_letterheads VALUES(1,101,?,?)');$q->execute([$bytes,hash('sha256',$bytes)]);
$offer=pdfGenerationTestOffer(['template_id'=>101,'tenant_id'=>1]);$rows=pdfGenerationTestRows('before_after');$rows['blocks'][]=pdfDocumentTestBlock('custom.more','Weitere Hinweise','free_text',['page_break_mode'=>'before'],['id'=>4,'offer_id'=>10,'display_number'=>'3','content'=>pdfGenerationTestText('Letzte Testseite.')]);$settings=['font_family'=>'dejavusans','font_size_base'=>10,'font_size_heading'=>16];
$out=getenv('LETTERHEAD_EVIDENCE_DIR')?:sys_get_temp_dir();
foreach(['annual'=>[101,true,true],'daily'=>[102,true,true],'cooperation'=>[101,false,true],'disabled'=>[101,true,false]] as $name=>[$id,$useTemplate,$usePaper]){
 if(isset($argv[1])&&$argv[1]!==$name)continue;
 $offer['template_id']=$id;
 $pdf=Generation::render($contactPdo,$offer,$rows,$settings+['template_letterhead'=>$useTemplate,'use_letterhead'=>$usePaper],null,104);
 file_put_contents($out.'/'.$name.'.pdf',$pdf);
 $reader=new Mpdf\Mpdf();orderingAssertSame(4,$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf)),'Background changed page count');
}
echo "PASS: actual generation service renders annual/daily/cooperation/disabled PDFs, preserving four-page contents.\n";
