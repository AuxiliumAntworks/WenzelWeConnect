<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';
require __DIR__.'/support/offer_acceptance_contact_fixture.php';
$pdo=$contactPdo;$offer=pdfGenerationTestOffer();$id=10;
$pdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_layout_key TEXT,pdf_cover_intro_mode TEXT,pdf_cover_layout_json TEXT,pdf_intro_layout_json TEXT)');
$pdo->exec("INSERT INTO offer_templates VALUES(101,'annual','separate',NULL,NULL),(102,'daily','combined',NULL,NULL)");
$out=getenv('WECONNECT_ACCEPTANCE_OUTPUT') ?: sys_get_temp_dir().'/weconnect-acceptance-test';
if(!is_dir($out))mkdir($out,0700,true);
foreach([101=>'annual',102=>'daily'] as $template=>$name){
    $offer['template_id']=$template;
    $GLOBALS['acceptanceRows']=acceptanceContactRows();
    $settings=['margin_left'=>15,'margin_right'=>15,'margin_top'=>20,'margin_bottom'=>20,'font_family'=>'Helvetica','font_size_base'=>10,'font_size_heading'=>16];
    $pdf=App\Services\OfferPdfGenerationService::render($pdo,$offer,$GLOBALS['acceptanceRows'],$settings,null,104);
    contactRoleAssert(str_starts_with($pdf,'%PDF-'),'Actual mPDF output failed.');
    file_put_contents($out.'/offer-'.$name.'.pdf',$pdf);
}
echo "PASS: actual annual/daily mPDF offer generation with optional signature block.\n";
