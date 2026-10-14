<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_contact_group_parity_test.php';
use App\Services\OfferPdfContactVisibility as Visibility;
use App\Services\OfferPdfGenerationService as Generation;
$out=getenv('WECONNECT_CONTACT_OUTPUT');if(!$out)throw new RuntimeException('Output directory required');if(!is_dir($out))mkdir($out,0700,true);
$contactPdo->exec('CREATE TABLE offer_templates(id INTEGER PRIMARY KEY,pdf_contact_blocks_mode TEXT)');
$contactPdo->exec("INSERT INTO offer_templates VALUES(201,NULL),(202,'hide'),(203,'show')");
$sourceRows=$rows;$savedRows=$test['content'];
$baseRows=pdfGenerationTestRows();
// Keep the actual contact group/children, with ordinary content before and after it.
$rows['blocks']=array_merge($baseRows['blocks'],$rows['blocks']);
$visible=Generation::render($contactPdo,array_replace($offer,['template_id'=>201]),$rows,$settings,null,null);
$hidden=Generation::render($contactPdo,array_replace($offer,['template_id'=>202]),$rows,$settings,null,null);
$shown=Generation::render($contactPdo,array_replace($offer,['template_id'=>203]),$rows,$settings,null,null);
foreach(['legacy'=>$visible,'hidden'=>$hidden,'shown'=>$shown] as $name=>$bytes)file_put_contents($out.'/contacts-'.$name.'.pdf',$bytes);
$expectedRows=$rows;$expectedRows['blocks']=Visibility::blocks($rows['blocks'],'hide');
$expected=Generation::render($contactPdo,array_replace($offer,['template_id'=>201]),$expectedRows,$settings,null,null);
file_put_contents($out.'/contacts-expected.pdf',$expected);
$standSource=$test;unset($test['sha256']);$test['content']['offer']['template_id']=202;$test['catalogs']['template'][202]=['id'=>202,'pdf_contact_blocks_mode'=>'hide'];
$beforeQueries=$contactPdo->queryCount;
$composed=(new App\Tenancy\TenantOfferPdfDocument())->compose($test);
contactRoleAssert($contactPdo->queryCount===$beforeQueries,'Captured visibility reads live DB');
foreach(['contact-persons','contact-booking','Kontakt','changed@example.test'] as $word)contactRoleAssert(!str_contains($composed['body_html'],$word),'Contact output survived: '.$word);
contactRoleAssert($test['content']['offer_block_instances']===$savedRows['offer_block_instances'],'Captured source blocks modified');
$test['sha256']=hash('sha256',json_encode($test,JSON_THROW_ON_ERROR));
file_put_contents($out.'/contacts-tenant-hidden.pdf',(new App\Tenancy\TenantOfferPdfRenderer($out.'/mpdf'))->render($test));
contactRoleAssert(Visibility::blocks($rows['blocks'],'show')===$rows['blocks'],'Explicit show alters blocks');
contactRoleAssert(Visibility::mode([])==='show','Old snapshots change behavior');
$standalone=array_values(array_filter($sourceRows['blocks'],fn($b)=>!App\Services\OfferContactBlockService::isGroup($b)));
contactRoleAssert(Visibility::blocks($standalone,'hide')===[],'Standalone contact blocks remain');
foreach([[],false,1,'unknown'] as $invalid){try{Visibility::mode(['pdf_contact_blocks_mode'=>$invalid]);throw new RuntimeException('Invalid mode accepted');}catch(DomainException){}}
// A renamed template with explicit show still prints contacts; a name alone never selects behavior.
$test['catalogs']['template'][202]=['id'=>202,'name'=>'Tagespreisofferte','pdf_contact_blocks_mode'=>'show'];unset($test['sha256']);
contactRoleAssert(str_contains((new App\Tenancy\TenantOfferPdfDocument())->compose($test)['body_html'],'Kontakt'),'Show does not restore captured contacts');
echo "PASS: mPDF and captured render hide groups/children without source changes; explicit show and old snapshots retain contacts.\n";
