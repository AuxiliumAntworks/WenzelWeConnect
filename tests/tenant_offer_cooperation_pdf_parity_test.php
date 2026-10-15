<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

use App\Services\CooperationPdfService;
use App\Services\OfferPdfGenerationService;
use App\Tenancy\TenantDesignCatalog;
use App\Tenancy\TenantOfferPdfDocument;
use App\Tenancy\TenantOfferPdfRenderer;
use App\Views\CooperationPdfRenderer;
use App\Views\OfferContentRenderer;

$offer=pdfGenerationTestOffer(['customer_contact_id'=>null,'contact_email'=>'','contact_title'=>'',
    'contact_first_name'=>'','contact_last_name'=>'']);
$rows=pdfGenerationTestRows();
$agreement=['offer_id'=>10,'agreement_number'=>'WKV26-00001',
    'original_offer_number'=>(string)$offer['offer_number'],
    'intro_text'=>pdfGenerationTestText('Gespeicherte KV-Einleitung.'),
    'customer_signatory_name'=>'Kunde Muster','wenzel_signatory_name'=>'Interne Person'];
$legacySettings=CooperationPdfService::settings($contactPdo,$agreement,$offer);
$legacySettings['intro_override_html']=OfferContentRenderer::htmlForPdf($agreement['intro_text'],$offer,10,null,null,null);
$legacyPdf=OfferPdfGenerationService::render($contactPdo,$offer,$rows,$legacySettings,null,null);
$legacyHtml=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$legacySettings,null)
    .CooperationPdfRenderer::signature($agreement,$offer);

$blocks=$rows['blocks'];
foreach($blocks as &$block){$block['config_json']=json_encode($block['config_json'],JSON_THROW_ON_ERROR);$block['sort_order']=$block['id'];}unset($block);
$design=TenantDesignCatalog::defaults();
$stand=['tenant_id'=>1,'offer_id'=>10,'design'=>['tenant_id'=>1,'values'=>$design],
    'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
    'parties'=>['recipient'=>['id'=>10,'name'=>$offer['customer_name'],
        'name_addition'=>$offer['customer_name_addition'],'street'=>$offer['street'],
        'street_addition'=>$offer['street_addition'],'zip'=>$offer['zip'],'city'=>$offer['city'],
        'country_code'=>'AT'],'customer'=>['id'=>10,'name'=>$offer['customer_name']],
        'recipient_country_name'=>'Österreich','customer_contacts'=>[],'internal_contacts'=>[]],
    'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
    'content'=>['offer'=>$offer+['tenant_id'=>1],'offer_block_instances'=>$blocks,
        'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]],
    'cooperation'=>['agreement'=>$agreement,'company_name'=>'Wenzel Logistics GmbH']];
foreach(App\Services\OfferCustomerContactService::forOffer($contactPdo,10) as $contact){
    $stand['parties']['customer_contacts'][(int)$contact['id']]=$contact;
    $stand['content']['offer_customer_contacts'][]=['offer_id'=>10,'customer_contact_id'=>(int)$contact['id'],
        'sort_order'=>count($stand['content']['offer_customer_contacts']??[])];
}
foreach(array_combine(['processor','sales'],App\Services\OfferPdfDataService::coverContacts($offer)) as $role=>$contact){
    if(!$contact)continue;
    $stand['parties']['internal_contacts'][(int)$contact['id']]=$contact;
    $stand['content']['offer_contact_assignments'][]=['contact_id'=>(int)$contact['id'],
        'assignment_role'=>$role,'show_on_pdf'=>1];
}
$document=(new TenantOfferPdfDocument())->compose($stand);
$actual=$document['body_html'];
foreach([$legacyHtml,$actual] as $html){
    contactRoleAssert(substr_count($html,'Gespeicherte KV-Einleitung.')===1,'Saved KV intro missing or duplicated');
    contactRoleAssert(!str_contains($html,'Guten Tag, Grüße aus Österreich.'),'Offer intro was not replaced');
    contactRoleAssert(substr_count($html,'Wenzel Logistics GmbH')===1,'Wenzel signature company changed');
    contactRoleAssert(str_contains($html,'WKV26-00001'),'KV number missing from cover');
    contactRoleAssert(str_contains($html,'Kunde Muster'),'Customer signature missing');
}
$plain=static fn(string $html):string=>trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8')));
$first=static fn(string $html):string=>explode(OfferContentRenderer::pageBreakHtml(),$html)[0];
contactRoleAssert($plain($first($actual))===$plain($first($legacyHtml)),'KV cover/intro text differs from existing PDF');
$emptyAgreement=$agreement;$emptyAgreement['intro_text']='';
$emptyLegacySettings=CooperationPdfService::settings($contactPdo,$emptyAgreement,$offer);
$emptyLegacySettings['intro_override_html']='';
$emptyLegacyHtml=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$emptyLegacySettings,null)
    .CooperationPdfRenderer::signature($emptyAgreement,$offer);
$emptyStand=$stand;$emptyStand['cooperation']['agreement']=$emptyAgreement;
$emptyHtml=(new TenantOfferPdfDocument())->compose($emptyStand)['body_html'];
contactRoleAssert($plain($first($emptyHtml))===$plain($first($emptyLegacyHtml)),
    'Empty saved KV intro changed existing offer-intro fallback');
$before=$contactPdo->queryCount;
$stand['sha256']=hash('sha256',json_encode($stand,JSON_THROW_ON_ERROR));
$tenantPdf=(new TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-cooperation-parity'))->render($stand);
contactRoleAssert($contactPdo->queryCount===$before,'Tenant KV PDF read live global settings or contacts');
$reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-cooperation-reader']);
$legacyPages=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($legacyPdf));
$reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-cooperation-reader']);
$tenantPages=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($tenantPdf));
contactRoleAssert($legacyPages===$tenantPages,'KV PDF page count differs from existing output');
$other=$stand;unset($other['sha256']);$other['tenant_id']=2;$other['offer_id']=10;
$other['content']['offer']['tenant_id']=2;$other['design']['tenant_id']=2;
$other['cooperation']['company_name']='Beispiel Transport GmbH';
$otherHtml=(new TenantOfferPdfDocument())->compose($other)['body_html'];
contactRoleAssert(str_contains($otherHtml,'Beispiel Transport GmbH')&&!str_contains($otherHtml,'Wenzel Logistics GmbH'),
    'Other tenant inherited Wenzel signature company');
contactRoleAssert($plain($first($actual))===$plain($first($otherHtml)),'Other tenant changed KV cover content');
$other['sha256']=hash('sha256',json_encode($other,JSON_THROW_ON_ERROR));
$otherPdf=(new TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-cooperation-parity'))->render($other);
contactRoleAssert(str_starts_with($otherPdf,'%PDF-'),'Other tenant KV PDF could not be rendered');
$bad=$stand;$bad['cooperation']['agreement']['offer_id']=99;
try{(new TenantOfferPdfDocument())->compose($bad);throw new RuntimeException('Foreign agreement accepted');}
catch(DomainException){}
$out=getenv('WECONNECT_PDF_PARITY_OUTPUT');
if($out){if(!is_dir($out))mkdir($out,0700,true);file_put_contents($out.'/cooperation-legacy.pdf',$legacyPdf);file_put_contents($out.'/cooperation-tenant.pdf',$tenantPdf);file_put_contents($out.'/cooperation-other-tenant.pdf',$otherPdf);}
echo "PASS: KV PDF cover, saved intro, signature, Wenzel/other-tenant company isolation, page count and pure rendering.\n";
