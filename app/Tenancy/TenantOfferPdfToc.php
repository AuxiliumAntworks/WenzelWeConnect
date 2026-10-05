<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferPaymentTermsService;
use App\Services\OfferPdfDocumentService;
use App\Views\OfferBlockRenderer;
use App\Views\OfferPdfDocumentRenderer;

/** Existing TOC presentation, using only blocks and visibility from the captured document. */
final class TenantOfferPdfToc
{
    public function render(array $stand, array $candidates): string
    {
        $settings=TenantOfferPdfSettings::legacyValues($stand);
        if(($settings['pdf_toc_enabled']??'0')!=='1')return '';
        $entries=[];$seen=[];
        foreach($candidates as $candidate){
            $block=$candidate['block'];
            if(($block['block_code']??'')==='cover.customer'||OfferPdfDocumentService::isIntroBlock($block)||OfferPaymentTermsService::isPaymentTermsBlock($block))continue;
            if(!OfferBlockRenderer::contentShouldRenderInPdf($block,$candidate['data'])&&!$candidate['has_structured']&&!OfferBlockEditorRegistry::isFreightMatrix($block))continue;
            $title=trim(OfferPdfDocumentService::blockTitle($block));
            if($title==='')$title=trim((string)($block['block_name']??$block['name']??''));
            if($title==='')continue;
            $key=mb_strtolower($title);
            if(isset($seen[$key]))continue;
            $seen[$key]=true;$entries[]=$title;
        }
        return OfferPdfDocumentRenderer::tocHtml($entries);
    }
}
