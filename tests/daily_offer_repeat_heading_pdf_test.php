<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';

$output=getenv('WECONNECT_DAILY_REPEAT_OUTPUT') ?: sys_get_temp_dir().'/weconnect-daily-repeat';
if (!is_dir($output)) mkdir($output,0700,true);
$cover=['layout'=>'heading_top','left_mm'=>20,'top_mm'=>15,
    'heading_top_case'=>'upper','heading_top_number_font_size_pt'=>12,
    'title_presentation'=>'content_heading','repeat_heading_pages'=>'all_pages'];
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$insert=$contactPdo->prepare('INSERT INTO offer_templates VALUES(?,?,?,?,?)');
$insert->execute([105,'daily','separate',json_encode($cover),null]);
$insert->execute([106,'annual','separate',null,null]);
$offer['template_id']=105;
$offer['offer_number']='wel26-00682';
$offer['title']='Test Vorlagen';
$rows=pdfGenerationTestRows();
$rows['blocks'][0]['content']=pdfGenerationTestText(str_repeat('Langer synthetischer Tagespreistext. ',360).' ENDE');
$pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
file_put_contents($output.'/daily-legacy.pdf',$pdf);

$testStand=$stand;
$testStand['content']['offer']=$offer+['tenant_id'=>1];
$blocks=$rows['blocks'];
foreach($blocks as &$block){$block['config_json']=json_encode($block['config_json']);$block['sort_order']=$block['id'];}
unset($block);
$testStand['content']['offer_block_instances']=$blocks;
$testStand['catalogs']['template'][105]=['id'=>105,'pdf_layout_key'=>'daily','pdf_cover_intro_mode'=>'separate','pdf_cover_layout_json'=>json_encode($cover)];
unset($testStand['sha256']);
$testStand['sha256']=hash('sha256',json_encode($testStand,JSON_THROW_ON_ERROR));
$before=$contactPdo->queryCount;
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-daily-repeat-renderer'))->render($testStand);
file_put_contents($output.'/daily-tenant.pdf',$pdf);
contactRoleAssert($contactPdo->queryCount===$before,'Captured daily renderer read live data');

$noRepeat=$cover;
$noRepeat['repeat_heading_pages']='cover_only';
$contactPdo->prepare('UPDATE offer_templates SET pdf_cover_layout_json=? WHERE id=105')->execute([json_encode($noRepeat)]);
$pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,pdfGenerationTestRows(),$settings,null,null);
file_put_contents($output.'/daily-optout.pdf',$pdf);
contactRoleAssert(App\Services\OfferPdfPageHeading::fromCover($offer,$noRepeat,16,'daily')===null,'Daily opt-out ignored');
contactRoleAssert(App\Services\OfferPdfPageHeading::fromCover($offer,$cover,16,'daily')['number_size_pt']===12.0,'Daily heading does not use upper number size');
$annual=App\Services\OfferPdfPageHeading::fromCover($offer,array_replace($cover,['layout'=>'stacked','heading_case'=>'upper','number_font_size_pt'=>14]),16,'annual');
contactRoleAssert($annual['number_size_pt']===14.0,'Annual heading size changed');
echo "PASS: daily legacy/captured PDFs, opt-out and independent annual typography.\n";
