<?php
declare(strict_types=1);
namespace App\Views;

/**
 * Zwischenblatt im Angebots-PDF (Nutzerauftrag 10.11.2026), gemeinsam für Wenzel- und Mandantenweg:
 * eigene Seite, große Überschrift ohne Nummer, Freitext darunter, beides zentriert.
 * Passt der Inhalt sicher auf die Seite, wird er vertikal mittig gesetzt; längerer Text fließt
 * regulär weiter (keine unteilbaren Container über mehrseitige Inhalte).
 */
final class OfferInterleafPdfRenderer
{
    /** Anteil der Seitenhöhe, bis zu dem der Inhalt als sicher einseitig gilt. */
    private const CENTER_LIMIT = 0.8;

    public static function html(string $title, string $contentHtml, float $titleSizePt, float $contentHeightMm, float $contentWidthMm, string $plainText): string
    {
        $titleHtml = trim($title) === '' ? '' : '<div class="pdf-interleaf-title" style="font-size:'.self::number($titleSizePt).'pt;font-weight:bold;line-height:1.2;text-align:center;">'
            .htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        $textHtml = trim($contentHtml) === '' ? '' : '<div class="pdf-interleaf-text" style="text-align:center;'.($titleHtml !== '' ? 'margin-top:6mm;' : '').'">'.$contentHtml.'</div>';
        $inner = $titleHtml.$textHtml;
        if ($inner === '') return '';
        if (self::estimatedHeightMm($title, $titleSizePt, $contentWidthMm, $plainText) > $contentHeightMm * self::CENTER_LIMIT) {
            return '<div class="pdf-interleaf" style="text-align:center;">'.$inner.'</div>';
        }
        $height = self::number($contentHeightMm);
        return '<table class="pdf-interleaf" style="width:100%;border-collapse:collapse;"><tr><td style="height:'.$height.'mm;vertical-align:middle;text-align:center;padding:0;">'
            .$inner.'</td></tr></table>';
    }

    /** Konservative Höhenschätzung für die Entscheidung „mittig“ oder „fließend“. */
    public static function estimatedHeightMm(string $title, float $titleSizePt, float $contentWidthMm, string $plainText): float
    {
        $lineMm = $titleSizePt * 0.3528 * 1.2;
        $charsPerLine = max(1, (int)floor($contentWidthMm / max(0.1, $titleSizePt * 0.3528 * 0.62)));
        $titleLines = trim($title) === '' ? 0 : max(1, (int)ceil(mb_strlen(trim($title)) / $charsPerLine));
        $text = \App\Services\OfferBlockPageFlowService::textHeightEstimateMm($plainText);
        return $titleLines * $lineMm + ($text > 0 ? 6.0 + $text : 0.0);
    }

    private static function number(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
