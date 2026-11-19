<?php
declare(strict_types=1);
namespace App\Services;

use App\Pdf\SimplePdf;

final class OfferPdfStackedCover
{
    /** Text-only fallback follows the same order and stored positions as mPDF. */
    public static function native(SimplePdf $pdf,array $offer,array $layout,float $right,float $heading,bool $repeatPageHeading=false,array $companyLines=[]): void
    {
        $left=$layout['left_mm'];$width=210-$left-max(5,min(80,$right));
        $top=$pdf->mmToPt($layout['top_mm']);
        $line=static function(string $text,float $size,float $height)use($pdf,$left,$width,&$top):void {
            $pdf->positionedParagraph($left,$width,$top,$text,$size,$height);
        };
        $labeledSections=OfferPdfCoverLayout::labeledSections($layout);
        $sectionLabel=static function(string $label)use($pdf,$left,$width,$line,&$top):void {
            $line($label,8,9.6);
            $top+=$pdf->mmToPt(2);
            $pdf->line($pdf->mmToPt($left),$top,$pdf->mmToPt($left+$width),$top);
            $top+=$pdf->mmToPt(2.35);
        };
        $numberSize=OfferPdfCoverLayout::numberFontSize($layout);
        $customHeading=OfferPdfCoverArrangement::customHeading($layout);
        if($customHeading){
            // Own cover position (09.11.2026); the following sections keep their stored flow positions.
            $headingLeft=OfferPdfCoverArrangement::headingLeftMm($layout);$headingWidth=max(20,210-$headingLeft-max(5,min(80,$right)));
            $headingTop=$pdf->mmToPt(OfferPdfCoverArrangement::headingTopMm($layout));
            $size=OfferPdfCoverArrangement::headingFontSize($layout);
            $pdf->positionedParagraph($headingLeft,$headingWidth,$headingTop,OfferPdfCoverArrangement::label($layout,'heading_custom_label').' '.(string)$offer['offer_number'],$size,$size*1.2);
        }
        if($repeatPageHeading||$customHeading)$top+=($heading+4)*1.1;
        else $line(OfferPdfCoverLayout::headingText('Angebot',$layout),$heading+4,($heading+4)*1.1);
        if($repeatPageHeading||$customHeading)$top+=$numberSize*1.2;
        else $line(OfferPdfCoverLayout::headingText((string)$offer['offer_number'],$layout),$numberSize,$numberSize*1.2);
        $top+=$pdf->mmToPt($layout['title_gap_mm']);
        if($labeledSections)$sectionLabel('Angebotstitel');
        if(trim((string)($offer['title']??''))!=='')$line((string)$offer['title'],$heading,$heading*1.15);
        if(trim((string)($offer['project_name']??''))!=='')$line(($labeledSections?'Projekttitel: ':'').(string)$offer['project_name'],10,12);
        $top+=$pdf->mmToPt($layout['recipient_gap_mm']);
        $companyLeft=null;
        $customerLines=OfferPdfDocumentService::coverCustomerLines($offer);
        $withContacts=OfferPdfCoverArrangement::withContacts($layout);
        if(OfferPdfCoverArrangement::withCompany($layout)||$withContacts){
            $companyLeft=OfferPdfCoverArrangement::companyLeftMm($layout);
            $labelTop=$top;
            $pdf->positionedParagraph($companyLeft,max(10,$left+$width-$companyLeft),$labelTop,OfferPdfCoverArrangement::label($layout,$withContacts?'parties_contacts_label':'parties_company_label'),8,9.6);
            $sectionLabel(OfferPdfCoverArrangement::label($layout,$withContacts?'parties_contacts_customer_label':'parties_customer_label'));
            $companyTop=$top;
            if($withContacts){
                // 12.11.2026: customer contacts in the right column, one bold name per line.
                [$customerLines,$contactNames]=OfferPdfCoverArrangement::splitCustomerLines($customerLines,OfferPdfDocumentService::coverCustomerNameLineCount($offer));
                foreach($contactNames as $text){
                    if(trim((string)$text)!=='')$pdf->positionedParagraph($companyLeft,max(10,$left+$width-$companyLeft),$companyTop,(string)$text,10,12,true);
                }
            } else foreach($companyLines as $index=>$text){
                $pdf->positionedParagraph($companyLeft,max(10,$left+$width-$companyLeft),$companyTop,(string)$text,10,12,$index===0&&OfferPdfCoverLayout::customerNameBold($layout));
            }
            // Customer lines wrap before the company column.
            $width=max(10,$companyLeft-$left-3);
            $line=static function(string $text,float $size,float $height)use($pdf,$left,$width,&$top):void {
                $pdf->positionedParagraph($left,$width,$top,$text,$size,$height);
            };
        } elseif($labeledSections)$sectionLabel('Kunde');
        $customerName=trim((string)($offer['customer_name']??''));
        foreach($customerLines as $index=>$text) {
            if($index===0 && $customerName!=='' && trim((string)$text)===$customerName && OfferPdfCoverLayout::customerNameBold($layout)) {
                $pdf->positionedParagraph($left,$width,$top,(string)$text,10,12,true);
            } else {
                $line((string)$text,10,12);
            }
        }
        foreach([$offer['street']??'',$offer['street_addition']??'',trim(($offer['zip']??'').' '.($offer['city']??'')),OfferPdfDocumentService::coverCountryName($offer['country_code']??'')] as $text) {
            if(trim((string)$text)!=='')$line((string)$text,10,12);
        }
    }
}
