<?php
declare(strict_types=1);

namespace App\Views;

use App\Pdf\SimplePdf;

/** Blank writing fields only. Never records acceptance or loads signatures/contact data. */
final class OfferAcceptanceSignatureRenderer
{
    /** Callers attach the offering company's name beforehand; rendering itself never queries. */
    public const PARTY_KEY = '_acceptancePartyName';

    public static function html(string $tenantParty = ''): string
    {
        return (new ViewRenderer())->render('offers/blocks/acceptance-signature-pdf', ['tenantParty'=>self::party($tenantParty)]);
    }

    /** Preserve existing before/after text through the caller's authorized text renderer. */
    public static function bodyHtml(array $block, array $data, callable $format): string
    {
        $align = (string)($data['text_align'] ?? $block['default_text_align'] ?? 'left');
        $wrap = static function(string $content, string $class) use ($format, $align): string {
            $html = OfferContentRenderer::applyTextAlign($format(trim($content)), $align);
            return $html === '' ? '' : OfferContentRenderer::wrapHtmlBlock($html, $class, OfferContentRenderer::textAlignStyle($align));
        };
        return $wrap((string)($block['content'] ?? ''), 'offer-text-block') . self::html((string)($block[self::PARTY_KEY] ?? ''))
            . $wrap((string)($data['post_content'] ?? ''), 'offer-text-block offer-text-block-after');
    }

    public static function plain(string $tenantParty = ''): string
    {
        return "Kunde: Unterschrift, Ort, Datum\n".self::party($tenantParty).": Unterschrift, Ort, Datum";
    }

    /** Offering company name; the former generic label remains only when no name is available. */
    public static function party(string $name): string
    {
        $name = trim((string)preg_replace('/\s+/u', ' ', $name));
        return $name !== '' ? $name : 'Mandant';
    }

    public static function native(SimplePdf $pdf, float $marginLeftMm, float $marginRightMm, string $tenantParty = ''): void
    {
        $pdf->reserveSpace($pdf->mmToPt(64) + 20);
        $top = $pdf->getYFromTop();
        $width = $pdf->mmToPt(210 - $marginLeftMm - $marginRightMm);
        foreach (['Kunde', self::party($tenantParty)] as $index => $party) {
            $left = $pdf->mmToPt($marginLeftMm) + $index * $width * 0.53;
            $right = $left + $width * 0.47;
            // Long names wrap inside their column above the signature line (max. three lines).
            foreach (self::nativeLines($party, $width * 0.47) as $row => $text) {
                $pdf->text($left, $top + $pdf->mmToPt(5 + $row * 4.2), $text, 10, true);
            }
            foreach ([25 => 'Unterschrift', 41 => 'Ort', 57 => 'Datum'] as $offset => $label) {
                $line = $top + $pdf->mmToPt($offset);
                $pdf->line($left, $line, $right, $line);
                $pdf->text($left, $line + $pdf->mmToPt(4), $label, 8);
            }
        }
        $pdf->setYFromTop($top + $pdf->mmToPt(64));
    }

    /** Same conservative width estimate as SimplePdf paragraphs. */
    private static function nativeLines(string $text, float $widthPt): array
    {
        $maxChars = max(12, (int)floor($widthPt / (10 * 0.48)));
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            while (mb_strlen($word) > $maxChars) {
                if ($line !== '') { $lines[] = $line; $line = ''; }
                $lines[] = mb_substr($word, 0, $maxChars);
                $word = mb_substr($word, $maxChars);
            }
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && mb_strlen($candidate) > $maxChars) { $lines[] = $line; $line = $word; }
            else { $line = $candidate; }
        }
        if ($line !== '') { $lines[] = $line; }
        if (count($lines) > 3) {
            $lines = array_slice($lines, 0, 3);
            $lines[2] = rtrim(mb_substr($lines[2], 0, $maxChars - 1)).'…';
        }
        return $lines;
    }
}
