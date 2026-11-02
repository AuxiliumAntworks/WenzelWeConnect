<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';
$stand['content']['offer_block_instances'][]=[
    'id'=>8,'offer_id'=>7,'block_id'=>81,'block_code'=>'custom.acceptance_signature.annahme',
    'title'=>'Schriftliche Angebotsannahme','content'=>'','data_json'=>'{}','sort_order'=>100,
];
$stand['catalogs']['block'][81]=['id'=>81,'code'=>'custom.acceptance_signature.annahme','name'=>'Schriftliche Angebotsannahme','block_type'=>'content','group_code'=>'terms','config_json'=>'{"editor":"acceptance_signature"}'];
$out=getenv('WECONNECT_ACCEPTANCE_OUTPUT') ?: sys_get_temp_dir().'/weconnect-acceptance-test';
if(!is_dir($out))mkdir($out,0700,true);
$stand['content']['offer_block_instances'][]=['id'=>9,'offer_id'=>7,'block_code'=>'wenzel.contact_group','title'=>'Kontakt','sort_order'=>90];
$stand['content']['offer_block_instances'][4]['structure_parent_id']=9;
$stand['catalogs']['block'][81]['structure_area_key']='contact_acceptance';
$stand['contact_presentation']=['tenant_id'=>1,'offer_id'=>7,'default'=>[
 'suppressed'=>['company'=>true],
 'persons'=>[['id'=>1,'name'=>'Synthetischer Ansprechpartner','assignment_role'=>'processor','email'=>'test@example.test']],
 'booking'=>[['fallback_text'=>'Auftragskontakt Test']],
], 'blocks'=>[]];
$composed=$composer->compose($stand);
documentAssert(substr_count($composed['body_html'],'offer-acceptance-signature')===1,'Grouped signature omitted or duplicated.');
documentAssert(strpos($composed['body_html'],'Schriftliche Angebotsannahme')>strpos($composed['body_html'],'Auftragskontakt'),'Grouped signature is not last.');
documentAssert(str_contains($composed['body_html'],App\Views\OfferAcceptanceSignatureRenderer::html()),'Captured tenant output differs from common signature layout.');
file_put_contents($out.'/offer-tenant.pdf',$renderer->render($sign($stand)));
documentAssert($guard->calls===0,'Signature renderer read a live database.');
$tocStand=$stand;
$tocStand['pdf_settings']=['tenant_id'=>1,'source'=>'wenzel_offer_settings','values'=>array_replace((new ReflectionClass(App\Tenancy\TenantOfferPdfSettings::class))->getConstant('DEFAULTS'),['pdf_toc_enabled'=>'1'])];
$tocHtml=$composer->compose($tocStand)['body_html'];
documentAssert(substr_count($tocHtml,'3.3 Schriftliche Angebotsannahme')===2,'Fallback contact heading and captured TOC differ.');
$stand['content']['offer_block_instances'][4]['is_enabled']=0;
documentAssert(!str_contains($composer->compose($stand)['body_html'],'offer-acceptance-signature'),'Disabled signature still rendered.');
$bad=$stand;$bad['content']['offer_block_instances'][4]['is_enabled']=1;$bad['content']['offer_block_instances'][4]['content']='<script>alert(1)</script>';
documentAssert(!str_contains($composer->compose($bad)['body_html'],'<script>'),'Unsafe signature markup was emitted.');
echo "PASS: captured tenant signature uses common layout, no live reads, disabled instance excluded.\n";
