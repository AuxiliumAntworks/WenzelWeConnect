<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
use App\Services\OfferPdfGenerationService as Generation;
use App\Views\OfferPdfDocumentRenderer as Document;
$output=getenv('SPLIT_VARIABLE_EVIDENCE_DIR')?:sys_get_temp_dir().'/weconnect-split-variable-pdfs';
if(!is_dir($output))mkdir($output,0700,true);
$contactPdo->exec("UPDATE wenzel_contacts SET name='Anna Beispiel',function_title='Disposition & Beratung',email='processor@example.test' WHERE id=1");
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$cover=App\Services\OfferPdfCoverLayout::values(['layout'=>'stacked']);
$intro=App\Services\OfferPdfIntroLayout::values(['layout'=>'metadata','contact_layout'=>'grouped','title_display'=>'hide','sales_contact_display'=>'hide','text_divider'=>'line']);
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?,?)');
$q->execute([101,'annual','separate',json_encode($cover),json_encode($intro)]);
$q->execute([102,'daily','combined',null,null]);
contactTestSettings(['pdf_font_size_footer'=>'8','pdf_toc_enabled'=>'0']);
$settings=['font_family'=>'Helvetica','font_size_base'=>10,'font_size_heading'=>16];
$offer=pdfGenerationTestOffer(['valid_from'=>'2026-08-01','valid_until'=>'2026-12-31']);
$text='{customer_salutation}<br>anbei wie persönlich besprochen die neuen Preise ab 01. August 2026.<br>Wir freuen uns auf eine weiterhin gute Zusammenarbeit!<br>{mandant_innendienst_name}<br><small>{mandant_innendienst_funktion}</small><br><small>{mandant_innendienst_email}</small>';
$split=str_replace(['{mandant_innendienst_funktion}','{mandant_innendienst_email}'],['{mandan</small><small>t_innendienst_funktion}','{mandant_inne</small><small>ndienst_email}'],$text);
foreach(['annual'=>101,'daily'=>102] as $kind=>$id){
 $offer['template_id']=$id;$offer['title']=$kind==='annual'?'Jahresofferte':'Tagespreisofferte';
 $resolved=$settings+['intro_layout'=>App\Services\OfferPdfIntroLayout::forOffer($contactPdo,$offer),'cover_layout'=>App\Services\OfferPdfCoverLayout::forOffer($contactPdo,$offer),'cover_intro_mode'=>$kind==='annual'?'separate':'combined','pdf_template_kind'=>$kind];
 Generation::render($contactPdo,$offer,pdfGenerationTestRows(),$settings,null,null);
 $reference=null;
 foreach(['expected'=>$text,'actual'=>$split] as $variant=>$content){
  $rows=pdfGenerationTestRows();$rows['blocks'][0]['content']=pdfGenerationTestText($content);
  $html=Document::bodyHtml($offer,$rows,$resolved,null);
  if($reference===null)$reference=$html;else orderingAssertSame($reference,$html,'Full document changed beyond the corrected variable recognition.');
  file_put_contents($output.'/'.$kind.'-'.$variant.'.pdf',Generation::render($contactPdo,$offer,$rows,$settings,null,null));
 }
}
echo "Split variable PDFs: full annual/daily document HTML matches intact-token reference; four real PDFs written.\n";
