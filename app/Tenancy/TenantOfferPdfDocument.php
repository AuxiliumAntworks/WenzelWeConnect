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
        // Separate legacy positions are not yet represented by the block renderer.
        foreach(['offer_items','offer_sections','offer_freight_tariff_lines','offer_freight_price_adjustments','offer_locations'] as $table)if(!empty($stand['content'][$table]))throw new DomainException('Separate Angebotspositionen sind noch nicht an die PDF-Ausgabe angeschlossen.');
        $selected=(new TenantOfferPdfMatrixSelection())->select($stand,$structure['freight_block_ids']);
        $matrixHtml=(new TenantOfferPdfMatrices())->render($selected);$byBlock=[];
        foreach($matrixHtml as $matrix)$byBlock[$matrix['block_instance_id']]=$matrix['html'];
        $text=new TenantOfferPdfRichText();$html=(new TenantOfferPdfCover())->render($stand);
        foreach($structure['blocks'] as $block){
            $id=(int)$block['id'];$code=(string)($block['block_code']??$block['library_code']??'');
            $content=(string)($block['content']??'');
            if($code==='cover.customer'){
                if(trim($content)!=='')throw new DomainException('Zusätzlicher Deckblattinhalt ist noch nicht angeschlossen.');
                continue;
            }
            $kind=OfferBlockEditorRegistry::kind($block);$matrix=isset($byBlock[$id]);
            if(!$matrix&&!in_array($kind,['free_text','logistics_group','table','scale','destination','service_options','contact_placeholder','contact_group'],true))throw new DomainException('PDF-Spezialbaustein noch nicht angeschlossen: '.$id);
            $data=[];
            if(($block['data_json']??'')!==''){
                try{$data=json_decode($block['data_json'],true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Bausteindaten.',0,$error);}
                if(!is_array($data))throw new DomainException('Ungültige PDF-Bausteindaten.');
            }
            if($kind==='scale')$data=(new TenantOfferPdfScale())->prepare($block,$data);
            if($kind==='destination')$data=(new TenantOfferPdfDestinations())->data($block,$data);
            $serviceItems=$kind==='service_options'?(new TenantOfferPdfServices())->items($block,$data):[];
            $mode=OfferBlockPageFlowService::mode($block,$data);
            if(in_array($mode,['before','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
            if(OfferPdfDocumentService::showBlockTitle($block)){
                $title=OfferPdfDocumentService::blockTitle($block);
                if($title!=='')$html.='<h3>'.htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</h3>';
            }
            $align=(string)($data['text_align']??$block['default_text_align']??'left');
            if(!in_array($align,['left','center','right','justify'],true))throw new DomainException('Ungültige PDF-Textausrichtung.');
            if($kind!=='scale'||!\App\Services\OfferBlockDataService::scaleContentLooksLikeOnlyRows($content))$html.=OfferContentRenderer::wrapHtmlBlock($text->render($content,$stand),'offer-text','text-align:'.$align.';');
            if($matrix)$html.=$byBlock[$id];
            elseif($kind==='contact_placeholder')$html.=(\App\Services\OfferContactBlockService::placeholderSource($block,$data)==='company_contact' ? new TenantOfferPdfCompanyContact() : new TenantOfferPdfPersons())->render($stand,$block,$data);
            elseif($kind==='service_options')$html.=(new TenantOfferPdfServices())->render($stand,$block,$serviceItems);
            elseif($kind==='destination')$html.=(new TenantOfferPdfDestinations())->render($stand,$data);
            elseif($kind==='scale')$html.=(new TenantOfferPdfScale())->render($block,$data);
            elseif($kind==='table')$html.=(new TenantOfferPdfTable())->render($block,$data);
            if(!empty($data['post_content']))$html.=OfferContentRenderer::wrapHtmlBlock($text->render((string)$data['post_content'],$stand),'offer-text','text-align:'.$align.';');
            if(in_array($mode,['after','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
        }
        // No trailing explicit break: it would create an otherwise empty final page.
        $html=OfferContentRenderer::normalizePageBreakHtml($html);
        $html=preg_replace('~(?:\s*<!--WENZEL_PDF_PAGEBREAK-->\s*)+$~','',$html)??$html;
        return $layout+['body_html'=>$html];
    }
}
