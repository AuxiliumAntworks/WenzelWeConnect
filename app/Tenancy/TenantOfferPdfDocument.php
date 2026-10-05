<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferBlockPageFlowService;
use App\Services\OfferPdfDocumentService;
use App\Views\OfferContentRenderer;
use DomainException;

/** Internal document composition. Unsupported material aborts the whole document before PDF output. */
final class TenantOfferPdfDocument
{
    public function compose(array $stand): array
    {
        $layout=(new TenantOfferPdfLayout())->build($stand);
        $structure=(new TenantOfferPdfStructure())->build($stand);
        $structureLayout=new \App\Services\OfferStructureLayout(array_column($stand['structure_rules'],null,'area_key'));
        $selected=(new TenantOfferPdfMatrixSelection())->select($stand,$structure['freight_block_ids']);
        $matrixHtml=(new TenantOfferPdfMatrices())->render($selected);$byBlock=[];
        foreach($matrixHtml as $matrix)$byBlock[$matrix['block_instance_id']]=$matrix['html'];
        $legacyAdapter=new TenantOfferPdfLegacyContent();$legacy=$legacyAdapter->prepare($stand,$selected);
        $text=new TenantOfferPdfRichText();$html='';$introContentHtml='';$introSeparate=false;$tocCandidates=[];
        foreach($structure['blocks'] as $block){
            $id=(int)$block['id'];$code=(string)($block['block_code']??$block['library_code']??'');
            $content=(string)($block['content']??'');
            if($code==='cover.customer'){
                if(trim($content)!=='')throw new DomainException('Zusätzlicher Deckblattinhalt ist noch nicht angeschlossen.');
                continue;
            }
            $kind=OfferBlockEditorRegistry::kind($block);$matrix=isset($byBlock[$id]);
            if(!$matrix&&!in_array($kind,['free_text','logistics_group','table','scale','destination','service_options','contact_placeholder','contact_group','freight_spot','sea_freight','warehouse_logistics','intermodal_route'],true))throw new DomainException('PDF-Spezialbaustein noch nicht angeschlossen: '.$id);
            $data=[];
            if(($block['data_json']??'')!==''){
                try{$data=json_decode($block['data_json'],true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Bausteindaten.',0,$error);}
                if(!is_array($data))throw new DomainException('Ungültige PDF-Bausteindaten.');
            }
            if($kind==='scale')$data=(new TenantOfferPdfScale())->prepare($block,$data);
            if($kind==='destination')$data=(new TenantOfferPdfDestinations())->data($block,$data);
            if($kind==='freight_spot')$data=(new TenantOfferPdfFreightSpot())->prepare($block,$data);
            if($kind==='sea_freight')$data=(new TenantOfferPdfSeaFreight())->prepare($block,$data);
            if($kind==='warehouse_logistics')$data=(new TenantOfferPdfWarehouse())->prepare($block,$data,$stand);
            if($kind==='intermodal_route')$data=(new TenantOfferPdfIntermodal())->prepare($block,$data,$stand);
            $serviceItems=$kind==='service_options'?(new TenantOfferPdfServices())->items($block,$data):[];
            $mode=OfferBlockPageFlowService::mode($block,$data);
            $isIntro=OfferPdfDocumentService::isIntroBlock($block);
            if($isIntro && $mode!=='none')$introSeparate=true;
            $blockStart=strlen($html);
            if(!$isIntro && in_array($mode,['before','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
            if(!$isIntro && OfferPdfDocumentService::showBlockTitle($block)){
                $title=OfferPdfDocumentService::blockTitle($block);
                if($title!=='')$html.='<h3>'.htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</h3>';
            }
            $align=(string)($data['text_align']??$block['default_text_align']??'left');
            if(!in_array($align,['left','center','right','justify'],true))throw new DomainException('Ungültige PDF-Textausrichtung.');
            $isTerms=\App\Services\OfferPaymentTermsService::usesTermsPdfTypography($block,$structureLayout);
            $termsFont=$isTerms?TenantOfferPdfSettings::termsFontSize($stand):null;
            $listIconSize=TenantOfferPdfSettings::listIconSize($stand,$isTerms);
            if(!$matrix&&($isTerms||\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block))){
                if(\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block))$content=\App\Services\OfferPaymentTermsService::contentTemplate();
                $content=\App\Services\OfferPaymentTermsService::contentWithCustomerPaymentTerms(trim($content),$block,$structureLayout);
            }
            if($kind!=='scale'||!\App\Services\OfferBlockDataService::scaleContentLooksLikeOnlyRows($content)){
                $contentHtml=$text->render($content,$stand,$termsFont,$listIconSize);
                if($termsFont!==null){
                    $contentHtml=OfferContentRenderer::applyTextAlign($contentHtml,$align);
                    if($contentHtml!=='')$html.=OfferContentRenderer::wrapHtmlBlock($contentHtml,'offer-text-block offer-terms-block','text-align:'.$align.';font-size:'.number_format($termsFont,2,'.','').'pt;');
                }else $html.=$isIntro?$contentHtml:OfferContentRenderer::wrapHtmlBlock($contentHtml,'offer-text','text-align:'.$align.';');
            }
            $structuredStart=strlen($html);
            if($matrix)$html.=$byBlock[$id];
            elseif($kind==='contact_placeholder')$html.=(\App\Services\OfferContactBlockService::placeholderSource($block,$data)==='company_contact' ? new TenantOfferPdfCompanyContact() : new TenantOfferPdfPersons())->render($stand,$block,$data);
            elseif($kind==='service_options')$html.=(new TenantOfferPdfServices())->render($stand,$block,$serviceItems);
            elseif($kind==='destination')$html.=(new TenantOfferPdfDestinations())->render($stand,$data);
            elseif($kind==='scale')$html.=(new TenantOfferPdfScale())->render($block,$data);
            elseif($kind==='table')$html.=(new TenantOfferPdfTable())->render($block,$data);
            elseif($kind==='freight_spot')$html.=(new TenantOfferPdfFreightSpot())->render($stand,$data);
            elseif($kind==='sea_freight')$html.=(new TenantOfferPdfSeaFreight())->render($stand,$data);
            elseif($kind==='warehouse_logistics')$html.=(new TenantOfferPdfWarehouse())->render($stand,$data);
            elseif($kind==='intermodal_route')$html.=(new TenantOfferPdfIntermodal())->render($stand,$data);
            $tocCandidates[]=['block'=>$block,'data'=>$data,'has_structured'=>strlen($html)>$structuredStart];
            if($isIntro){
                $part=substr($html,$blockStart);$html=substr($html,0,$blockStart);
                if($part!=='')$introContentHtml.=OfferContentRenderer::wrapHtmlBlock($part,'offer-intro-content','text-align:'.$align.';');
                continue;
            }
            if(!empty($data['post_content'])){
                $postHtml=$text->render((string)$data['post_content'],$stand,$termsFont,$listIconSize);
                if($termsFont!==null){
                    $postHtml=OfferContentRenderer::applyTextAlign($postHtml,$align);
                    if($postHtml!=='')$html.=OfferContentRenderer::wrapHtmlBlock($postHtml,'offer-text-block offer-text-block-after offer-terms-block','text-align:'.$align.';font-size:'.number_format($termsFont,2,'.','').'pt;');
                }else $html.=OfferContentRenderer::wrapHtmlBlock($postHtml,'offer-text','text-align:'.$align.';');
            }
            if(in_array($mode,['after','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
        }
        $toc=(new TenantOfferPdfToc())->render($stand,$tocCandidates);
        $html=(new TenantOfferPdfCover())->render($stand,$introContentHtml,$introSeparate).($toc!==''?$toc.OfferContentRenderer::pageBreakHtml():'').$html;
        $html.=$legacyAdapter->render($stand,$legacy);
        // No trailing explicit break: it would create an otherwise empty final page.
        $html=OfferContentRenderer::normalizePageBreakHtml($html);
        $html=preg_replace('~(?:\s*<!--WENZEL_PDF_PAGEBREAK-->\s*)+$~','',$html)??$html;
        $loadSecuring=(new TenantOfferPdfLoadSecuring())->render($stand);
        if($loadSecuring!=='')$html.=OfferContentRenderer::pageBreakHtml().$loadSecuring;
        return $layout+['body_html'=>$html];
    }
}
