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
        $cooperation=$stand['cooperation']??null;
        if($cooperation!==null && (!is_array($cooperation)||!is_array($cooperation['agreement']??null)
            ||(int)($cooperation['agreement']['offer_id']??0)!==(int)($stand['offer_id']??0)
            ||!is_string($cooperation['company_name']??null)||trim($cooperation['company_name'])==='')){
            throw new DomainException('Inkonsistenter Kooperationsstand.');
        }
        $agreementIntro=$cooperation===null?'':trim((string)($cooperation['agreement']['intro_text']??''));
        $introOverrideUsed=false;
        $layout=(new TenantOfferPdfLayout())->build($stand);
        $structure=(new TenantOfferPdfStructure())->build($stand);
        $structure['blocks']=\App\Services\OfferPdfContactVisibility::blocks($structure['blocks'],\App\Services\OfferPdfContactVisibility::fromStand($stand));
        $structureLayout=new \App\Services\OfferStructureLayout(array_column($stand['structure_rules'],null,'area_key'));
        $selected=(new TenantOfferPdfMatrixSelection())->select($stand,$structure['freight_block_ids']);
        $matrixHtml=(new TenantOfferPdfMatrices())->render($selected);$byBlock=[];
        foreach($matrixHtml as $matrix)$byBlock[$matrix['block_instance_id']]=$matrix['html'];
        // Same as the existing PDF (OfferFreightPdfRenderer): a freight block without saved matrix prints the shared notice.
        foreach($structure['freight_block_ids'] as $freightId)if(!isset($byBlock[(int)$freightId]))$byBlock[(int)$freightId]=(new \App\Views\ViewRenderer())->render('offers/freight/empty-pdf');
        $legacyAdapter=new TenantOfferPdfLegacyContent();$legacy=$legacyAdapter->prepare($stand,$selected);
        $acceptanceTitles=[];
        $contacts=new TenantOfferPdfContactOutput();$contactRows=$contacts->prepare($stand,$structure['blocks']);
        $contactBlocks=$contactRows===null?[]:array_column($contactRows['blocks'],null,'id');$contactChildren=[];
        foreach($structure['blocks'] as $parent){
            if(!\App\Services\OfferContactBlockService::isGroup($parent))continue;
            if($contactRows===null)throw new DomainException('Erfasster Kontaktgruppenstand fehlt.');
            $sections=\App\Services\OfferBlockOrderingService::filterSectionsByParentNumber(
                \App\Services\OfferContactBlockService::groupSections($contactRows['blocks'],$parent,$structureLayout),$parent);
            foreach($sections as $children)foreach($children as $child)$contactChildren[(int)$child['id']]=true;
        }
        // Structure already has the shared visible numbering and authorized parent/child order.
        $logistics=new TenantOfferPdfLogisticsSections();$groupParents=[];$groupChildren=[];$groupEnds=[];
        foreach($structure['units'] as $unit){
            if(!OfferBlockEditorRegistry::isLogisticsGroup($unit['parent']))continue;
            $parent=$unit['parent'];$parentId=(int)$parent['id'];$children=$unit['children'];
            $groupParents[$parentId]=$children;
            foreach($children as $child)$groupChildren[(int)$child['id']]=$parentId;
            if($children)$groupEnds[(int)$children[array_key_last($children)]['id']]=$parent;
        }
        $text=new TenantOfferPdfRichText();$html='';$introContentHtml='';$introSeparate=false;$tocCandidates=[];$contactEndBreak=false;
        foreach($structure['blocks'] as $block){
            $id=(int)$block['id'];$code=(string)($block['block_code']??$block['library_code']??'');
            $content=trim((string)($block['content']??''));
            if($code==='cover.customer'){
                if(!self::coverContentIsEmpty($content))throw new DomainException('Zusätzlicher Deckblattinhalt ist noch nicht angeschlossen.');
                continue;
            }
            $kind=OfferBlockEditorRegistry::kind($block);$matrix=isset($byBlock[$id]);
            if(!$matrix&&!in_array($kind,['acceptance_signature','free_text','logistics_group','table','scale','destination','service_options','contact_placeholder','contact_group','freight_spot','ftl_price_list','sea_freight','special_transport','warehouse_logistics','intermodal_route','interleaf'],true))throw new DomainException('PDF-Spezialbaustein noch nicht angeschlossen: '.$id);
            $data=[];
            if(($block['data_json']??'')!==''){
                try{$data=json_decode($block['data_json'],true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Bausteindaten.',0,$error);}
                if(!is_array($data))throw new DomainException('Ungültige PDF-Bausteindaten.');
            }
            if($kind==='scale')$data=(new TenantOfferPdfScale())->prepare($block,$data);
            if($kind==='destination')$data=(new TenantOfferPdfDestinations())->data($block,$data);
            if($kind==='freight_spot')$data=(new TenantOfferPdfFreightSpot())->prepare($block,$data);
            if($kind==='ftl_price_list')$data=(new TenantOfferPdfFtlPriceList())->prepare($block,$data);
            if($kind==='sea_freight')$data=(new TenantOfferPdfSeaFreight())->prepare($block,$data);
            if($kind==='special_transport')$data=(new TenantOfferPdfSpecialTransport())->prepare($block,$data);
            if($kind==='warehouse_logistics')$data=(new TenantOfferPdfWarehouse())->prepare($block,$data,$stand);
            if($kind==='intermodal_route')$data=(new TenantOfferPdfIntermodal())->prepare($block,$data,$stand);
            $serviceItems=$kind==='service_options'?(new TenantOfferPdfServices())->items($block,$data):[];
            if($serviceItems&&\App\Services\IntermodalServiceSurcharge::anyPerRelation($serviceItems)){
                $serviceItems=\App\Services\IntermodalServiceSurcharge::enrich($serviceItems,$this->intermodalRelations($groupParents[$groupChildren[$id]??0]??[]));
            }
            // Nutzerauftrag 25.11.2026: Abholadress-Variablen in Leistungsbeschreibungen aus dem erfassten Destinationenstand.
            if($serviceItems&&\App\Services\OfferServiceDestinationVariables::itemsUse($serviceItems)){
                $countries=$stand['destination_countries']??[];
                $serviceItems=\App\Services\OfferServiceDestinationVariables::resolve($serviceItems,
                    \App\Services\OfferServiceDestinationVariables::pickupFor($structure['blocks'],$id,fn(array $source):array=>$this->destinationData($source),
                        static fn(int $blockId):int=>(int)($groupChildren[$blockId]??0)),
                    static fn(string $code):string=>is_array($countries)&&is_string($countries[$code]??null)?trim($countries[$code]):'');
            }
            if($kind==='interleaf'){
                // Nutzerauftrag 10.11.2026: Zwischenblatt immer auf eigener Seite, ohne Nummer; gleicher Renderer wie im Wenzel-PDF.
                $contactEndBreak=false;$pageSettings=$layout['settings'];
                $interleafHtml=OfferContentRenderer::applyTextAlign($text->render($content,$stand,null,TenantOfferPdfSettings::listIconSize($stand,false)),'center');
                $html.=OfferContentRenderer::pageBreakHtml().\App\Views\OfferInterleafPdfRenderer::html(OfferPdfDocumentService::blockTitle($block),$interleafHtml,
                    $interleafTitleSize??=\App\Services\OfferPdfInterleafLayout::fromStand($stand),
                    \App\Services\OfferPdfInterleafLayout::contentHeightMm((float)$pageSettings['margin_top'],(float)$pageSettings['margin_bottom']),
                    210.0-(float)$pageSettings['margin_left']-(float)$pageSettings['margin_right'],$content).OfferContentRenderer::pageBreakHtml();
                $tocCandidates[]=['block'=>$block,'data'=>$data,'has_structured'=>false];
                continue;
            }
            if(isset($contactChildren[$id])){
                $tocCandidates[]=['block'=>$block,'data'=>$data,'has_structured'=>$contacts->block($contactBlocks[$id])!==''];
                continue;
            }
            $contactEndBreak=false;
            $mode=OfferBlockPageFlowService::mode($block,$data);
            $isIntro=OfferPdfDocumentService::isIntroBlock($block);
            if($isIntro && $agreementIntro!=='' && !$introOverrideUsed){
                $content=$agreementIntro;$introOverrideUsed=true;
            }
            $isGrouped=isset($groupChildren[$id]);
            if($isIntro && $mode!=='none')$introSeparate=true;
            $blockStart=strlen($html);
            if(!$isIntro && !$isGrouped && in_array($mode,['before','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
            if(!$isIntro && !$isGrouped && OfferPdfDocumentService::showBlockTitle($block)){
                $title=OfferPdfDocumentService::blockTitle($block);
                if($title!=='')$html.='<h3 class="pdf-block-title">'.htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</h3>';
            }
            if($kind==='contact_group'){
                $html.=$contacts->group($contactRows,$block,$structureLayout,$acceptanceTitles);
                $contactEndBreak=in_array($mode,['after','before_after'],true);
                $tocCandidates[]=['block'=>$block,'data'=>$data,'has_structured'=>false];
                if(in_array($mode,['after','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
                continue;
            }
            if(array_key_exists($id,$groupParents)){
                $tocCandidates[]=['block'=>$block,'data'=>$data,'has_structured'=>false];
                if(!$groupParents[$id]){
                    $html.=$logistics->emptyGroup();
                    if(in_array($mode,['after','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
                }
                continue;
            }
            $align=(string)($data['text_align']??$block['default_text_align']??'left');
            if(!in_array($align,['left','center','right','justify'],true))throw new DomainException('Ungültige PDF-Textausrichtung.');
            $isTerms=!$isGrouped&&\App\Services\OfferPaymentTermsService::usesTermsPdfTypography($block,$structureLayout);
            $termsFont=$isTerms?TenantOfferPdfSettings::termsFontSize($stand):null;
            $listIconSize=TenantOfferPdfSettings::listIconSize($stand,$isTerms);
            if(!$matrix&&($isTerms||\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block))){
                if(\App\Services\OfferPaymentTermsService::isPaymentTermsBlock($block))$content=\App\Services\OfferPaymentTermsService::contentTemplate();
                $content=\App\Services\OfferPaymentTermsService::contentWithCustomerPaymentTerms(trim($content),$block,$structureLayout);
            }
            if($kind!=='scale'||!\App\Services\OfferBlockDataService::scaleContentLooksLikeOnlyRows($content)){
                $contentHtml=$text->render($content,$stand,$termsFont,$listIconSize);
                if($isIntro){
                    // Nutzerauftrag 12.11.2026: Ausrichtung direkt an den Absätzen (mPDF erbt Blocksatz nicht vom Wrapper).
                    $html.=OfferContentRenderer::applyTextAlign($contentHtml,$align);
                }else{
                    $contentHtml=OfferContentRenderer::applyTextAlign($contentHtml,$align);
                    $textStyle=OfferContentRenderer::textAlignStyle($align);
                    if($termsFont!==null)$textStyle.='font-size:'.number_format($termsFont,2,'.','').'pt;';
                    $textClass=$matrix?'freight-free-text freight-free-text-before':'offer-text-block'.($termsFont!==null?' offer-terms-block':'');
                    $html.=OfferContentRenderer::wrapHtmlBlock($contentHtml,$textClass,$textStyle);
                }
            }
            $structuredStart=strlen($html);
            if($matrix)$html.=$byBlock[$id];
            elseif($kind==='contact_placeholder'&&isset($contactBlocks[$id]))$html.=$contacts->block($contactBlocks[$id]);
            elseif($kind==='contact_placeholder')$html.=(\App\Services\OfferContactBlockService::placeholderSource($block,$data)==='company_contact' ? new TenantOfferPdfCompanyContact() : new TenantOfferPdfPersons())->render($stand,$block,$data);
            elseif($kind==='service_options')$html.=(new TenantOfferPdfServices())->render($stand,$block,$serviceItems);
            elseif($kind==='destination')$html.=(new TenantOfferPdfDestinations())->render($stand,$data);
            elseif($kind==='scale')$html.=(new TenantOfferPdfScale())->render($block,$data);
            elseif($kind==='acceptance_signature')$html.=\App\Views\OfferAcceptanceSignatureRenderer::html(TenantOfferPdfParties::companyName($stand));
            elseif($kind==='table')$html.=(new TenantOfferPdfTable())->render($block,$data);
            elseif($kind==='freight_spot')$html.=(new TenantOfferPdfFreightSpot())->render($stand,$data);
            elseif($kind==='ftl_price_list')$html.=(new TenantOfferPdfFtlPriceList())->render($stand,$data);
            elseif($kind==='sea_freight')$html.=(new TenantOfferPdfSeaFreight())->render($stand,$data);
            elseif($kind==='special_transport')$html.=(new TenantOfferPdfSpecialTransport())->render($stand,$data);
            elseif($kind==='warehouse_logistics')$html.=(new TenantOfferPdfWarehouse())->render($stand,$data);
            elseif($kind==='intermodal_route')$html.=(new TenantOfferPdfIntermodal())->render($stand,$data);
            $tocCandidates[]=['block'=>$block,'data'=>$data,'has_structured'=>strlen($html)>$structuredStart];
            if($isIntro){
                $part=substr($html,$blockStart);$html=substr($html,0,$blockStart);
                if($part!=='')$introContentHtml.=OfferContentRenderer::wrapHtmlBlock($part,'offer-intro-content',OfferContentRenderer::textAlignStyle($align));
                continue;
            }
            $postContent=trim((string)($data['post_content']??''));
            if($postContent!==''){
                $postHtml=$text->render($postContent,$stand,$termsFont,$listIconSize);
                $postHtml=OfferContentRenderer::applyTextAlign($postHtml,$align);
                $textStyle=OfferContentRenderer::textAlignStyle($align);
                if($termsFont!==null)$textStyle.='font-size:'.number_format($termsFont,2,'.','').'pt;';
                $textClass=$matrix?'freight-free-text freight-free-text-after':'offer-text-block offer-text-block-after'.($termsFont!==null?' offer-terms-block':'');
                $html.=OfferContentRenderer::wrapHtmlBlock($postHtml,$textClass,$textStyle);
            }
            if($isGrouped){
                $part=substr($html,$blockStart);$html=substr($html,0,$blockStart).$logistics->child($block,$data,$part,$structureLayout);
                if(isset($groupEnds[$id])){
                    $parent=$groupEnds[$id];$parentData=json_decode((string)($parent['data_json']??'{}'),true)??[];
                    if(in_array(OfferBlockPageFlowService::mode($parent,$parentData),['after','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
                }
            }elseif(in_array($mode,['after','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
        }
        if($agreementIntro!=='' && !$introOverrideUsed){
            $introContentHtml=OfferContentRenderer::wrapHtmlBlock($text->render($agreementIntro,$stand),
                'offer-intro-content',OfferContentRenderer::textAlignStyle('left')).$introContentHtml;
        }
        $introSeparate=\App\Services\OfferPdfTemplateLayout::separate(\App\Services\OfferPdfTemplateLayout::fromStand($stand),$introSeparate);
        foreach($tocCandidates as &$candidate){
            $id=(int)$candidate['block']['id'];
            if(isset($acceptanceTitles[$id])){
                $candidate['block']['title']=$acceptanceTitles[$id];$candidate['block']['display_number']='';
            }
        }unset($candidate);
        $toc=(new TenantOfferPdfToc())->render($stand,$tocCandidates);
        $html=(new TenantOfferPdfCover())->render($stand,$introContentHtml,$introSeparate,$layout['repeat_page_heading'],($layout['deferred_header_html']??null)!==null).($toc!==''?$toc.OfferContentRenderer::pageBreakHtml():'').$html;
        $legacyHtml=$legacyAdapter->render($stand,$legacy);$html.=$legacyHtml;
        if(trim($legacyHtml)!=='')$contactEndBreak=false;
        // No trailing explicit break: it would create an otherwise empty final page.
        $html=OfferContentRenderer::normalizePageBreakHtml($html);
        $html=preg_replace('~(?:\s*<!--WENZEL_PDF_PAGEBREAK-->\s*)+$~','',$html)??$html;
        $loadSecuring=(new TenantOfferPdfLoadSecuring())->render($stand);
        if($loadSecuring!=='')$html.=OfferContentRenderer::pageBreakHtml().$loadSecuring;
        if($cooperation!==null){
            $html.=\App\Views\CooperationPdfRenderer::signature($cooperation['agreement'],
                ['customer_name'=>(string)($stand['parties']['customer']['name']??'')],
                $cooperation['company_name']);
            $html=OfferContentRenderer::normalizePageBreakHtml($html);
        }
        return $layout+['body_html'=>$html,'contact_end_page_break'=>$cooperation===null&&$contactEndBreak&&$loadSecuring===''];
    }

    /** Intermodal-Relationen der Geschwisterbausteine aus dem erfassten Stand (für berechnete Intermodal-Zuschläge). */
    /** Cover text is never printed (same as the Wenzel PDF); the saved empty editor document is no content. */
    public static function coverContentIsEmpty(string $content): bool
    {
        $content=trim($content);
        if($content==='')return true;
        if(!str_starts_with($content,'{')||strlen($content)>4096)return false;
        try{$document=json_decode($content,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException){return false;}
        return is_array($document)&&($document['blocks']??null)===[];
    }

    private function destinationData(array $block): array
    {
        $raw=(string)($block['data_json']??'');
        try{$data=$raw===''?[]:json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Bausteindaten.',0,$error);}
        if(!is_array($data))throw new DomainException('Ungültige PDF-Bausteindaten.');
        return (new TenantOfferPdfDestinations())->data($block,$data);
    }

    private function intermodalRelations(array $siblings): array
    {
        $relations=[];
        foreach($siblings as $sibling){
            if(!is_array($sibling)||OfferBlockEditorRegistry::kind($sibling)!=='intermodal_route')continue;
            $raw=(string)($sibling['data_json']??'');
            try{$data=$raw===''?[]:json_decode($raw,true,512,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new DomainException('Ungültige PDF-Intermodaldaten.',0,$error);}
            if(!is_array($data))throw new DomainException('Ungültige PDF-Intermodaldaten.');
            $relations=array_merge($relations,\App\Services\IntermodalServiceSurcharge::relationsFromData((new TenantOfferPdfIntermodal())->data($sibling,$data)));
        }
        return $relations;
    }
}
