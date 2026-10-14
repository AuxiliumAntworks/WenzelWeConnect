<?php
declare(strict_types=1);
namespace App\Services;

use App\Pdf\SimplePdf;

/** Positions only the cover heading; the original remaining content keeps its cursor. */
final class OfferPdfCoverHeading
{
    public static function native(SimplePdf $pdf, array $offer, array $layout, float $right, float $heading): void
    {
        $cursor = $pdf->getYFromTop();
        $left = $layout['left_mm'];
        $width = 210 - $left - max(5, min(80, $right));
        $top = $pdf->mmToPt($layout['top_mm']);
        $pdf->positionedParagraph($left, $width, $top, OfferPdfCoverLayout::headingTopText('Angebot', $layout), $heading + 4, ($heading + 4) * 1.1, ($layout['heading_top_case'] ?? null) === 'upper');
        $size = OfferPdfCoverLayout::headingTopNumberFontSize($layout);
        $pdf->positionedParagraph($left, $width, $top, OfferPdfCoverLayout::headingTopText((string)$offer['offer_number'], $layout), $size, $size * 1.2);
        $pdf->setYFromTop($cursor);
    }
}
