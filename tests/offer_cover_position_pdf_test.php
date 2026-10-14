<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\OfferPdfCoverLayout as Cover;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT)');
$config=['layout'=>'stacked','left_mm'=>20,'top_mm'=>15,'title_gap_mm'=>50,'recipient_gap_mm'=>50];
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?)');$q->execute([101,'separate',json_encode($config)]);$q->execute([102,'separate',null]);
$out=getenv('WECONNECT_COVER_OUTPUT');if($out&&!is_dir($out))mkdir($out,0700,true);
$baseStand=$stand;
foreach(['standard'=>[], 'no-project'=>['project_name'=>''], 'long'=>['title'=>str_repeat('Europaweite Transportleistungen ',4),'project_name'=>str_repeat('Projektname mit langem Inhalt ',3),'customer_name'=>str_repeat('Internationales Musterunternehmen ',3)],'escaped'=>['title'=>'<script>alert(1)</script> & Test']] as $case=>$overrides){
 $testOffer=array_replace($offer,['template_id'=>101],$overrides);$rows=pdfGenerationTestRows();
 $html=App\Views\OfferPdfDocumentRenderer::bodyHtml($testOffer,$rows,$settings+['cover_intro_mode'=>'separate','cover_layout'=>$config],null);
 $first=explode(App\Views\OfferContentRenderer::pageBreakHtml(),$html)[0];
 foreach(['Kunde:','Adresse:','Angebotsdatum:','Gültig bis:','Innendienst:','Kundenbetreuer:','cover-divider'] as $removed)contactRoleAssert(!str_contains($first,$removed),'Unrequested cover content '.$removed);
 contactRoleAssert(!str_contains($first,'<script>'),'Cover injection');
 $pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$testOffer,$rows,$settings,null,null);
 if($out)file_put_contents($out.'/'.$case.'.pdf',$pdf);
}
$testOffer=array_replace($offer,['template_id'=>102]);
$legacy=App\Views\OfferPdfDocumentRenderer::bodyHtml($testOffer,pdfGenerationTestRows(),$settings+['cover_intro_mode'=>'separate'],null);
$daily=App\Views\OfferPdfDocumentRenderer::bodyHtml($testOffer,pdfGenerationTestRows(),$settings+['cover_intro_mode'=>'separate','cover_layout'=>Cover::forOffer($contactPdo,$testOffer)],null);
contactRoleAssert($daily===$legacy,'Unconfigured/daily PDF body changed');
$testStand=$baseStand;$testStand['content']['offer']['template_id']=101;$testStand['catalogs']['template'][101]=['id'=>101,'pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>json_encode($config)];
$testStand['content']['offer']['title']='Logistik & Transport';
$testStand['content']['offer']['project_name']='Regressionsprüfung';
// Synthetic SVG is captured just like an already authorized customer logo.
$svg='<svg xmlns="http://www.w3.org/2000/svg" width="240" height="60"><rect width="240" height="60" fill="#173456"/><text x="15" y="40" font-size="28" fill="white">MUSTER</text></svg>';
$testStand['assets']['images']['customer_logo']=['content_base64'=>base64_encode($svg),'size'=>strlen($svg),'sha256'=>hash('sha256',$svg),'mime_type'=>'image/svg+xml'];
unset($testStand['sha256']);$testStand['sha256']=hash('sha256',json_encode($testStand,JSON_THROW_ON_ERROR));$before=$contactPdo->queryCount;
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-position-tenant'))->render($testStand);
contactRoleAssert($contactPdo->queryCount===$before,'Captured renderer reads live data');if($out)file_put_contents($out.'/tenant-logo.pdf',$pdf);
$native=new App\Pdf\SimplePdf();App\Services\OfferPdfStackedCover::native($native,$offer,Cover::values($config),15,16);if($out)file_put_contents($out.'/native.pdf',$native->output());
echo "PASS: annual geometry, unchanged unconfigured/daily body, escaping, optional/long fields, captured logo and no live reads, native cover.\n";
