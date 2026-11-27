<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferBlockEditorRegistry;
use App\Services\OfferBlockPageFlowService;
use App\Services\OfferStructureLayout;
use App\Views\OfferContentRenderer;
use App\Views\ViewRenderer;

/** Existing logistics section views and page-flow rules over already captured child content. */
final class TenantOfferPdfLogisticsSections
{
    public function child(array $block,array $data,string $inner,OfferStructureLayout $layout): string
    {
        $number=trim((string)($block['display_number']??''));
        $title=trim((string)(($block['title']??'')?:($block['library_name']??'')?:($block['block_code']??'')));
        if($title===''){$area=$layout->area($block);$title=(string)($layout->rule($area)['label']??$area);}
        $sectionTitle=trim(($number!==''?$number.' ':'').$title);
        $views=new ViewRenderer();
        if(trim(strip_tags($inner))===''&&!str_contains($inner,'<table'))$inner=$views->render('offers/logistics/empty-child-pdf');
        $inner=OfferContentRenderer::normalizePageBreakHtml($inner);
        $mode=OfferBlockPageFlowService::mode($block,$data);
        $html=in_array($mode,['before','before_after'],true)?OfferContentRenderer::pageBreakHtml():'';
        if(preg_match(OfferContentRenderer::pageBreakPattern(),$inner)){
            $parts=preg_split(OfferContentRenderer::pageBreakPattern(),$inner);$titleWritten=false;
            foreach($parts?:[$inner] as $index=>$part){
                if($index>0)$html.=OfferContentRenderer::pageBreakHtml();
                $part=trim($part);if($part==='')continue;
                $html.=$this->section($sectionTitle,$part,!$titleWritten,false);$titleWritten=true;
            }
        }else{
            $tableHeavy=OfferBlockEditorRegistry::isFreightMatrix($block)||in_array(OfferBlockEditorRegistry::kind($block),['freight_spot','ftl_price_list','warehouse_logistics','sea_freight','special_transport'],true);
            $html.=$this->section($sectionTitle,$inner,true,!$tableHeavy);
        }
        if(in_array($mode,['after','before_after'],true))$html.=OfferContentRenderer::pageBreakHtml();
        return $html;
    }

    public function emptyGroup(): string
    {
        return (new ViewRenderer())->render('offers/logistics/empty-group-pdf');
    }

    private function section(string $sectionTitle,string $inner,bool $showTitle,bool $keepTogether): string
    {
        $inner=trim($inner);
        return $inner===''?'':(new ViewRenderer())->render('offers/logistics/section-pdf',compact('sectionTitle','inner','showTitle','keepTogether'));
    }
}
