<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
$out=getenv('WECONNECT_VALIDITY_OUTPUT');
if(!$out)throw new RuntimeException('Synthetic PDF output directory required');
if(!is_dir($out))mkdir($out,0700,true);
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT)');
$config=['layout'=>'heading_top','left_mm'=>20,'top_mm'=>15,'title_presentation'=>'content_heading','heading_top_number_font_size_pt'=>12];
$q=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?)');
foreach([201=>$config,202=>$config+['validity_display'=>'range'],203=>['layout'=>'stacked']] as $id=>$layout)$q->execute([$id,$id===203?'separate':'combined',json_encode($layout)]);
$settings['margin_top']=35;$settings['margin_left']=20;
$baseStand=$stand;
$cases=['standard'=>['valid_from'=>'2026-10-14','valid_until'=>'2026-10-28'], 'leap'=>['valid_from'=>'2028-02-29','valid_until'=>'2029-12-31'], 'missing-start'=>['valid_from'=>null,'valid_until'=>'2026-10-28'], 'missing-end'=>['valid_from'=>'2026-10-14','valid_until'=>null], 'missing-both'=>['valid_from'=>null,'valid_until'=>null], 'long'=>['valid_from'=>'2026-10-14','valid_until'=>'2026-10-28','title'=>str_repeat('Europaweiter Transport ',5),'customer_name'=>str_repeat('Internationales Unternehmen ',3)]];
foreach($cases as $case=>$override) {
 foreach(['before'=>201,'after'=>202,'annual'=>203] as $version=>$id) {
  $testOffer=array_replace($offer,['template_id'=>$id],$override);$rows=pdfGenerationTestRows();
  $layout=$id===203?['layout'=>'stacked']:($id===202?$config+['validity_display'=>'range']:$config);
  $html=App\Views\OfferPdfDocumentRenderer::bodyHtml($testOffer,$rows,$settings+['cover_intro_mode'=>$id===203?'separate':'combined','cover_layout'=>$layout],null);
  if($id===202) {
   if (($override['valid_from'] ?? null) === null) {
    $until=$override['valid_until']??null;
    contactRoleAssert($until===null ? !str_contains($html,'<th>Gültig bis:</th>') : str_contains($html,'<th>Gültig bis:</th><td>'.$until.'</td>'),'Wrong daily end date '.$case);
    contactRoleAssert(!str_contains($html,'<th>Gültigkeit:</th>'),'Missing start printed '.$case);
   } else {
    $expected=$override['valid_from'].' bis '.($override['valid_until']??'-');
    contactRoleAssert(str_contains($html,'<th>Gültigkeit:</th><td>'.$expected.'</td>'),'Wrong daily date row '.$case);
    contactRoleAssert(!str_contains($html,'<th>Gültig bis:</th>'),'Duplicate old row');
   }
  } elseif($id===201)contactRoleAssert(str_contains($html,'<th>Gültig bis:</th>'),'Legacy label changed');
  file_put_contents($out.'/'.$case.'-'.$version.'.pdf',App\Services\OfferPdfGenerationService::render($contactPdo,$testOffer,$rows,$settings,null,null));
 }
}
foreach(['combined','separate'] as $mode)foreach(['before'=>$config,'after'=>$config+['validity_display'=>'range']] as $version=>$layout) {
 $testStand=$baseStand;$testStand['content']['offer']=array_replace($offer,['template_id'=>202,'tenant_id'=>1],$cases['standard']);
 $testStand['catalogs']['template'][202]=['id'=>202,'pdf_cover_intro_mode'=>$mode,'pdf_cover_layout_json'=>json_encode($layout)];
 unset($testStand['sha256']);$testStand['sha256']=hash('sha256',json_encode($testStand,JSON_THROW_ON_ERROR));
 $before=$contactPdo->queryCount;
 file_put_contents($out.'/tenant-'.$mode.'-'.$version.'.pdf',(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-validity'))->render($testStand));
 contactRoleAssert($before===$contactPdo->queryCount,'Frozen PDF reads live values');
}
foreach(['2026-02-30','<script>',[],false] as $bad) {
 try {App\Services\OfferPdfCoverLayout::validityRow(['valid_from'=>$bad,'valid_until'=>'2026-10-28'],['validity_display'=>'range']);throw new RuntimeException('Invalid date accepted');}catch(DomainException){}
}
contactRoleAssert(App\Services\OfferPdfCoverLayout::validityRow(['valid_until'=>'2026-10-28'],[])===['Gültig bis','2026-10-28'],'Old snapshot changed');
contactRoleAssert(App\Services\OfferPdfCoverLayout::validityRow(['valid_from'=>null,'valid_until'=>'2026-10-28'],['validity_display'=>'range'])===['Gültig bis','2026-10-28'],'Missing start date still shown');
contactRoleAssert(App\Services\OfferPdfCoverLayout::validityRow(['valid_from'=>null,'valid_until'=>null],['validity_display'=>'range'])===null,'Empty validity row still shown');
echo "PASS: full date range, missing dates, leap year, long content, unchanged legacy row, captured dates without live queries and invalid dates rejected.\n";
