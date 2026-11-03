<?php
declare(strict_types=1);
require __DIR__.'/tenant_offer_pdf_document_test.php';

use App\Tenancy\TenantOfferPdfParties;

$out=getenv('WECONNECT_ACCEPTANCE_OUTPUT') ?: sys_get_temp_dir().'/weconnect-acceptance-test';
if(!is_dir($out))mkdir($out,0700,true);
$stand['content']['offer_block_instances'][]=[
    'id'=>8,'offer_id'=>7,'block_id'=>81,'block_code'=>'custom.acceptance_signature.annahme',
    'title'=>'Schriftliche Angebotsannahme','content'=>'','data_json'=>'{}','sort_order'=>100,
];
$stand['catalogs']['block'][81]=['id'=>81,'code'=>'custom.acceptance_signature.annahme','name'=>'Schriftliche Angebotsannahme','block_type'=>'content','group_code'=>'terms','config_json'=>'{"editor":"acceptance_signature"}'];
$stand['parties']['company']=['id'=>5,'name'=>'Muster Logistik GmbH'];

// Standalone block.
$html=$composer->compose($stand)['body_html'];
documentAssert(substr_count($html,'>Muster Logistik GmbH<')===1 && !str_contains($html,'acceptance-party">Mandant<'),'Standalone signature lacks the offering company name.');
documentAssert(str_contains($html,App\Views\OfferAcceptanceSignatureRenderer::html('Muster Logistik GmbH')),'Standalone signature differs from common layout.');

// Last child of the contact group.
$grouped=$stand;
$grouped['content']['offer_block_instances'][]=['id'=>9,'offer_id'=>7,'block_code'=>'wenzel.contact_group','title'=>'Kontakt','sort_order'=>90];
$grouped['content']['offer_block_instances'][4]['structure_parent_id']=9;
$grouped['catalogs']['block'][81]['structure_area_key']='contact_acceptance';
$grouped['contact_presentation']=['tenant_id'=>1,'offer_id'=>7,'default'=>[
 'suppressed'=>['company'=>true],
 'persons'=>[['id'=>1,'name'=>'Synthetischer Ansprechpartner','assignment_role'=>'processor','email'=>'test@example.test']],
 'booking'=>[['fallback_text'=>'Auftragskontakt Test']],
], 'blocks'=>[]];
$html=$composer->compose($grouped)['body_html'];
documentAssert(substr_count($html,'offer-acceptance-signature')===1 && substr_count($html,'>Muster Logistik GmbH<')===1,'Grouped signature lacks the offering company name.');
$pdf=$renderer->render($sign($grouped));
file_put_contents($out.'/party-tenant.pdf',$pdf);
documentAssert($guard->calls===0,'Signature name was read from a live database.');

// Stand-only resolution: offering company, then own tenant head office, never another tenant's data.
documentAssert(TenantOfferPdfParties::companyName($stand)==='Muster Logistik GmbH','Offering company not preferred.');
$fallback=['tenant_id'=>1,'parties'=>['company'=>['id'=>5,'name'=>' ']],'company_contact'=>['tenant_id'=>1,'central'=>['company_name'=>'Zentrale GmbH']]];
documentAssert(TenantOfferPdfParties::companyName($fallback)==='Zentrale GmbH','Head office fallback missing.');
$foreign=$fallback;$foreign['company_contact']['tenant_id']=2;
documentAssert(TenantOfferPdfParties::companyName($foreign)==='','Foreign tenant company used.');
$empty=$stand;unset($empty['parties']['company']);
documentAssert(str_contains($composer->compose($empty)['body_html'],'acceptance-party">Mandant<'),'Missing name must keep the previous label.');
echo "PASS: tenant PDF uses captured offering company name (standalone/grouped), head-office fallback, tenant isolation, no live reads.\n";
