<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_intro_parity_test.php';
use App\Services\OfferPdfTemplateLayout as Layout;
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_cover_intro_mode TEXT)');
$contactPdo->exec("INSERT INTO offer_templates VALUES(101,'separate'),(102,NULL),(103,'combined')");
$output=getenv('WECONNECT_PDF_LAYOUT_OUTPUT')?:null;if($output&&!is_dir($output))mkdir($output,0700,true);
$baseStand=$stand;
foreach(['inherit','separate','combined'] as $layoutMode)foreach(['none','before','after','before_after'] as $flow){
 $rows=pdfGenerationTestRows($flow);$blocks=$rows['blocks'];foreach($blocks as &$b){$b['config_json']=json_encode($b['config_json'],JSON_THROW_ON_ERROR);$b['sort_order']=$b['id'];}unset($b);
 $testOffer=$offer+['tenant_id'=>1];$testOffer['template_id']=501;
 $testStand=$baseStand;$testStand['content']['offer']=$testOffer;$testStand['content']['offer_block_instances']=$blocks;
 $testStand['catalogs']['template'][501]=['id'=>501,'name'=>'Beliebig umbenannte Vorlage','pdf_cover_intro_mode'=>$layoutMode];
 $legacy=App\Views\OfferPdfDocumentRenderer::bodyHtml($testOffer,$rows,$settings+['cover_intro_mode'=>$layoutMode],null);
 $tenant=(new App\Tenancy\TenantOfferPdfDocument())->compose($testStand)['body_html'];
 $separate=$layoutMode==='separate'||($layoutMode==='inherit'&&$flow!=='none');
 foreach([$legacy,$tenant] as $html){contactRoleAssert(str_contains($html,$separate?'cover-bottom':'cover-combined-intro'),'Template mode did not control layout');contactRoleAssert(substr_count($html,'Grüße aus Österreich')===1,'Intro lost/duplicated');}
 $reference=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,pdfGenerationTestRows($separate?'before':'none'),$settings,null);
 contactRoleAssert($legacy===$reference,'Existing cover composition altered');
}
foreach([101=>'annual',102=>'daily',103=>'combined'] as $id=>$name){
 $testOffer=$offer;$testOffer['template_id']=$id;$rows=pdfGenerationTestRows();
 $pdf=App\Services\OfferPdfGenerationService::render($contactPdo,$testOffer,$rows,$settings,null,null);
 $reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-layout-test']);$pages=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));contactRoleAssert($pages===($id===101?3:2),'Stored template mode not used in real renderer');
 if($output)file_put_contents($output.'/'.$name.'.pdf',$pdf);
}
// Empty and long introductions continue through the same existing composition.
foreach(['empty'=>'','long'=>str_repeat('Langer Einleitungstext mit vollständigem Inhalt. ',130)] as $name=>$intro){
 $rows=pdfGenerationTestRows();$rows['blocks'][0]['content']=$intro===''?'':pdfGenerationTestText($intro);
 $pdf=App\Services\OfferPdfGenerationService::render($contactPdo,array_replace($offer,['template_id'=>101]),$rows,$settings,null,null);
 if($output)file_put_contents($output.'/'.$name.'.pdf',$pdf);
}
$before=$contactPdo->queryCount;$stand=$baseStand;$stand['content']['offer']['template_id']=101;$stand['catalogs']['template'][101]=['id'=>101,'pdf_cover_intro_mode'=>'separate'];
unset($stand['sha256']);$stand['sha256']=hash('sha256',json_encode($stand,JSON_THROW_ON_ERROR));
$pdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-layout-tenant'))->render($stand);contactRoleAssert($contactPdo->queryCount===$before,'Tenant render reads live DB');if($output)file_put_contents($output.'/tenant-annual.pdf',$pdf);
echo "PASS: configurable template layout across both renderers, all 12 template/block combinations, stored real-PDF settings, no name-based rules, unchanged daily/legacy body, empty/long content and no tenant live reads.\n";
