<?php
declare(strict_types=1);
require __DIR__.'/annual_offer_cover_sections_pdf_test.php';
use App\Services\OfferPdfCoverLayout as LogoCover;
$zeroHtml=$capturedHtml;
$originalStand=$testStand;
@mkdir(dirname(__DIR__).'/storage/customers/logos',0700,true);
$logoFile=dirname(__DIR__).'/storage/customers/logos/test-logo-gap.svg';file_put_contents($logoFile,$svg);
try {
 foreach(['gap-15'=>15,'gap-0'=>0,'gap-custom'=>7.5,'long-logo'=>15,'no-logo'=>15] as $case=>$gap) {
  $caseStand=$originalStand;$caseConfig=$config+['customer_logo_gap_mm'=>$gap];
  $caseOffer=array_replace($offer,['template_id'=>101,'title'=>'Logistik & Transport','project_name'=>'Regressionsprüfung']);
  if($case==='long-logo')$caseOffer=array_replace($caseOffer,['customer_name'=>str_repeat('Internationales Musterunternehmen ',5),'street_addition'=>'Gebäude 12 / Empfang Warenannahme']);
  $caseStand['content']['offer']=array_replace($caseStand['content']['offer'],$caseOffer);
  $caseStand['parties']['recipient']['name']=$caseOffer['customer_name'];
  $caseStand['parties']['recipient']['street_addition']=$caseOffer['street_addition'];
  $caseStand['catalogs']['template'][101]['pdf_cover_layout_json']=json_encode($caseConfig);
  if($case==='no-logo')unset($caseStand['assets']['images']['customer_logo']);
  unset($caseStand['sha256']);$caseStand['sha256']=hash('sha256',json_encode($caseStand,JSON_THROW_ON_ERROR));
  $beforeQueries=$contactPdo->queryCount;
  $pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-logo-gap'))->render($caseStand);
  contactRoleAssert($contactPdo->queryCount===$beforeQueries,'Logo gap reads live data');
  if($out)file_put_contents($out.'/'.$case.'.pdf',$pdf);
  $contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=101')->execute([json_encode($caseConfig)]);
  $caseOffer['customer_logo_path']=$case==='no-logo'?'':'storage/customers/logos/test-logo-gap.svg';
  $legacyPdf=App\Services\OfferPdfGenerationService::render($contactPdo,$caseOffer,pdfGenerationTestRows(),$settings,null,null);
  if($out)file_put_contents($out.'/legacy-'.$case.'.pdf',$legacyPdf);
 }
 $oldHtml=(new App\Tenancy\TenantOfferPdfCover())->render($originalStand,'',true);
 contactRoleAssert($oldHtml===$zeroHtml,'Historic captured stand changed with current setting');
 contactRoleAssert(!array_key_exists('customer_logo_gap_mm',LogoCover::values(null)),'Old values contract changed');
 foreach([-1,51,'INF','1mm',[],null] as $bad) {
  try {LogoCover::values($config+['customer_logo_gap_mm'=>$bad]);throw new RuntimeException('Invalid logo gap accepted');}
  catch(InvalidArgumentException){}
 }
 contactRoleAssert(LogoCover::values($config+['customer_logo_gap_mm'=>'15,25'])['customer_logo_gap_mm']===15.25,'Decimal parsing');
 echo "PASS: configurable logo gap in real legacy/captured PDFs; long and missing-logo cases; historic data, no live reads and strict numeric validation.\n";
} finally {unlink($logoFile);}
