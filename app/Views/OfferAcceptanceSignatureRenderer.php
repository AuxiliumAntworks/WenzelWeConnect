<?php
declare(strict_types=1);

namespace App\Views;

use App\Pdf\SimplePdf;

/** Blank writing fields only. Never records acceptance or loads signatures/contact data. */
final class OfferAcceptanceSignatureRenderer
{
    public static function html(): string
    {
        return (new ViewRenderer())->render('offers/blocks/acceptance-signature-pdf');
    }

    /** Preserve existing before/after text through the caller's authorized text renderer. */
    public static function bodyHtml(array $block, array $data, callable $format): string
    {
        $align = (string)($data['text_align'] ?? $block['default_text_align'] ?? 'left');
        $wrap = static function(string $content, string $class) use ($format, $align): string {
            $html = OfferContentRenderer::applyTextAlign($format(trim($content)), $align);
            return $html === '' ? '' : OfferContentRenderer::wrapHtmlBlock($html, $class, OfferContentRenderer::textAlignStyle($align));
        };
        return $wrap((string)($block['content'] ?? ''), 'offer-text-block') . self::html()
            . $wrap((string)($data['post_content'] ?? ''), 'offer-text-block offer-text-block-after');
    }

    public static function plain(): string
    {
        return "Kunde: Unterschrift, Ort, Datum\nMandant: Unterschrift, Ort, Datum";
    }

    public static function native(SimplePdf $pdf, float $marginLeftMm, float $marginRightMm): void
    {
        $pdf->reserveSpace($pdf->mmToPt(64) + 20);
        $top = $pdf->getYFromTop();
        $width = $pdf->mmToPt(210 - $marginLeftMm - $marginRightMm);
        foreach (['Kunde', 'Mandant'] as $index => $party) {
            $left = $pdf->mmToPt($marginLeftMm) + $index * $width * 0.53;
            $right = $left + $width * 0.47;
            $pdf->text($left, $top + $pdf->mmToPt(5), $party, 10, true);
            foreach ([25 => 'Unterschrift', 41 => 'Ort', 57 => 'Datum'] as $offset => $label) {
                $line = $top + $pdf->mmToPt($offset);
                $pdf->line($left, $line, $right, $line);
                $pdf->text($left, $line + $pdf->mmToPt(4), $label, 8);
            }
        }
        $pdf->setYFromTop($top + $pdf->mmToPt(64));
    }
}
