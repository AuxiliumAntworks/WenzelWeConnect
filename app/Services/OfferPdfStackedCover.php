<?php
declare(strict_types=1);
namespace App\Services;

use App\Pdf\SimplePdf;

final class OfferPdfStackedCover
{
    /** Text-only fallback follows the same order and stored positions as mPDF. */
    public static function native(SimplePdf $pdf,array $offer,array $layout,float $right,float $heading,bool $repeatPageHeading=false): void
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
        if($repeatPageHeading)$top+=($heading+4)*1.1;
        else $line(OfferPdfCoverLayout::headingText('Angebot',$layout),$heading+4,($heading+4)*1.1);
        $numberSize=OfferPdfCoverLayout::numberFontSize($layout);
        if($repeatPageHeading)$top+=$numberSize*1.2;
        else $line(OfferPdfCoverLayout::headingText((string)$offer['offer_number'],$layout),$numberSize,$numberSize*1.2);
        $top+=$pdf->mmToPt($layout['title_gap_mm']);
        if($labeledSections)$sectionLabel('Angebotstitel');
        if(trim((string)($offer['title']??''))!=='')$line((string)$offer['title'],$heading,$heading*1.15);
        if(trim((string)($offer['project_name']??''))!=='')$line(($labeledSections?'Projekttitel: ':'').(string)$offer['project_name'],10,12);
        $top+=$pdf->mmToPt($layout['recipient_gap_mm']);
        if($labeledSections)$sectionLabel('Kunde');
        $customerName=trim((string)($offer['customer_name']??''));
        foreach(OfferPdfDocumentService::coverCustomerLines($offer) as $index=>$text) {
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
