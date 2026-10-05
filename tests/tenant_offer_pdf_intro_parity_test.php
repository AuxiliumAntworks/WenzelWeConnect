<?php
declare(strict_types=1);
require __DIR__.'/support/offer_pdf_generation_bootstrap.php';

// Real PDF renderers, exclusively the existing in-memory SQLite fixture.
$offer=pdfGenerationTestOffer(['customer_contact_id'=>null,'contact_email'=>'','contact_title'=>'','contact_first_name'=>'','contact_last_name'=>'']);
$design=App\Tenancy\TenantDesignCatalog::defaults();
$design['pdf_font_size_footer']='8';
$design['pdf_footer_left_template']='{offer_number} / {customer_name} / {offer_date}';
contactTestSettings(['pdf_font_size_footer'=>'8','pdf_toc_enabled'=>'0']);
$settings=['font_family'=>'Helvetica','font_size_base'=>10,'font_size_heading'=>16];
$output=getenv('WECONNECT_PDF_PARITY_OUTPUT')?:null;
if($output && !is_dir($output))mkdir($output,0700,true);
// Initialize legacy lazy contact/schema defaults in this disposable fixture before taking either reference.
App\Services\OfferPdfGenerationService::render($contactPdo,$offer,pdfGenerationTestRows(),$settings,null,null);
$results=[];
foreach(['none','before','after','before_after'] as $mode){
    $rows=pdfGenerationTestRows($mode);
    $legacyPdf=App\Services\OfferPdfGenerationService::render($contactPdo,$offer,$rows,$settings,null,null);
    $blocks=$rows['blocks'];
    foreach($blocks as &$block){$block['config_json']=json_encode($block['config_json'],JSON_THROW_ON_ERROR);$block['sort_order']=$block['id'];}unset($block);
    $stand=['tenant_id'=>1,'offer_id'=>10,'design'=>['tenant_id'=>1,'values'=>$design],
        'structure_rules'=>App\Services\OfferStructureService::defaultRules(),
        'parties'=>['recipient'=>['id'=>10,'name'=>$offer['customer_name'],'name_addition'=>$offer['customer_name_addition'],
            'street'=>$offer['street'],'street_addition'=>$offer['street_addition'],'zip'=>$offer['zip'],'city'=>$offer['city'],'country_code'=>'AT'],
            'recipient_country_name'=>'Österreich','customer_contacts'=>[],'internal_contacts'=>[]],
        'assets'=>['letterhead'=>null,'maps'=>[],'images'=>['customer_logo'=>null]],
        'content'=>['offer'=>$offer+['tenant_id'=>1],'offer_block_instances'=>$blocks,'offer_freight_matrices'=>[],'offer_freight_matrix_rows'=>[],'offer_freight_matrix_cells'=>[]]];
    // The legacy render initializes its synthetic defaults; capture exactly that resulting fixture.
    $legacy=App\Views\OfferPdfDocumentRenderer::bodyHtml($offer,$rows,$settings,null);
    foreach(App\Services\OfferCustomerContactService::forOffer($contactPdo,10) as $contact){
        $stand['parties']['customer_contacts'][(int)$contact['id']]=$contact;
        $stand['content']['offer_customer_contacts'][]=['offer_id'=>10,'customer_contact_id'=>(int)$contact['id'],'sort_order'=>count($stand['content']['offer_customer_contacts']??[])];
    }
    foreach(array_combine(['processor','sales'],App\Services\OfferPdfDataService::coverContacts($offer)) as $role=>$contact){
        if(!$contact)continue;
        $stand['parties']['internal_contacts'][(int)$contact['id']]=$contact;
        $stand['content']['offer_contact_assignments'][]=['contact_id'=>(int)$contact['id'],'assignment_role'=>$role,'show_on_pdf'=>1];
    }
    $document=(new App\Tenancy\TenantOfferPdfDocument())->compose($stand);
    $actual=$document['body_html'];$separate=$mode!=='none';
    foreach([$legacy,$actual] as $html){
        contactRoleAssert(substr_count($html,'Grüße aus Österreich')===1,'Intro missing/duplicated for '.$mode);
        contactRoleAssert(str_contains($html,$separate?'cover-bottom':'cover-combined-intro'),'Cover composition mismatch for '.$mode);
        contactRoleAssert(substr_count($html,App\Views\OfferContentRenderer::pageBreakHtml())===($separate?2:1),'Cover/intro boundaries mismatch for '.$mode);
        contactRoleAssert(strpos($html,'Grüße aus Österreich')<strpos($html,'Leistungen'),'Intro moved behind ordinary blocks');
    }
    $coverText=static function(string $html):string {
        $first=explode(App\Views\OfferContentRenderer::pageBreakHtml(),$html)[0];
        return trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($first),ENT_QUOTES|ENT_HTML5,'UTF-8')));
    };
    contactRoleAssert($coverText($legacy)===$coverText($actual),'Cover lost contact or introduction content '.$mode);
    // Legacy presentation may read only the synthetic database; tenant rendering must not read it at all.
    $stand['sha256']=hash('sha256',json_encode($stand,JSON_THROW_ON_ERROR));
    $before=$contactPdo->queryCount;
    $tenantPdf=(new App\Tenancy\TenantOfferPdfRenderer(sys_get_temp_dir().'/weconnect-intro-parity'))->render($stand);
    contactRoleAssert($contactPdo->queryCount===$before,'Tenant composition read live data');
    $counts=[];
    foreach(['legacy'=>$legacyPdf,'tenant'=>$tenantPdf] as $name=>$pdf){
        $reader=new Mpdf\Mpdf(['tempDir'=>sys_get_temp_dir().'/weconnect-intro-parity-reader']);
        $counts[$name]=$reader->setSourceFile(setasign\Fpdi\PdfParser\StreamReader::createByString($pdf));
        contactRoleAssert($counts[$name]===($separate?3:2),'Real PDF pagination mismatch '.$mode.'/'.$name);
        if($output)file_put_contents($output.'/'.$mode.'-'.$name.'.pdf',$pdf);
    }
    $results[$mode]=['pages'=>$counts,'intro_occurrences'=>1,'live_reads'=>0];
}
// Signature extraction uses the same pure shared routine as the established cover.
$signature='<p>Intro</p><div class="offer-signature"><p>Signature marker</p></div>';
$cover=(new App\Tenancy\TenantOfferPdfCover())->render($stand,$signature,false);
contactRoleAssert(str_contains($cover,'cover-combined-signature') && substr_count($cover,'Signature marker')===1,'Signature lost or duplicated');
$cover=(new App\Tenancy\TenantOfferPdfCover())->render($stand,$signature,true);
contactRoleAssert(!str_contains($cover,'cover-combined-signature') && substr_count($cover,'Signature marker')===1,'Separate intro signature moved');
if($output)file_put_contents($output.'/results.json',json_encode($results,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo "PASS: real legacy/tenant PDFs preserve combined and separate cover/intro, all four flow modes, page counts, single text/signature and no live tenant reads.\n";
