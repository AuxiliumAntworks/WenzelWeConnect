<?php
declare(strict_types=1);
namespace App\Services;

use App\Pdf\SimplePdf;
use App\Views\ViewRenderer;

/** Optional company lines owned by the selected template and captured with its layout. */
final class OfferPdfCoverCompany
{
    public const LINES = ['company_line_1', 'company_line_2', 'company_line_3'];
    public const FIELDS = [
        'company_font_size_pt' => ['Schriftgröße Unternehmensdaten (pt)', 8, 6, 10],
        'company_bottom_mm' => ['Abstand Unternehmensdaten zum unteren Seitenrand (mm)', 18, 15, 40],
    ];
    public const KEYS = [...self::LINES, 'company_font_size_pt', 'company_bottom_mm'];

    public static function values(array $raw): array
    {
        $values = [];
        foreach (self::LINES as $key) {
            if (!array_key_exists($key, $raw)) continue;
            $value = $raw[$key];
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')
                || mb_strlen($value) > 250 || preg_match('/[\x00-\x1f\x7f\x{2028}\x{2029}]/u', $value)) {
                throw new \InvalidArgumentException('Unternehmensdaten: je Zeile höchstens 250 Zeichen ohne Zeilenumbruch.');
            }
            $values[$key] = trim($value);
        }
        foreach (self::FIELDS as $key => [$label, $default, $min, $max]) {
            if (!array_key_exists($key, $raw)) continue;
            $value = $raw[$key];
            if ((!is_string($value) && !is_int($value) && !is_float($value))
                || !is_numeric(str_replace(',', '.', (string)$value))) {
                throw new \InvalidArgumentException($label.': Bitte eine Zahl eingeben.');
            }
            $value = (float)str_replace(',', '.', (string)$value);
            if (!is_finite($value) || $value < $min || $value > $max) {
                throw new \InvalidArgumentException($label.': Zulässig sind '.$min.' bis '.$max.'.');
            }
            $values[$key] = round($value, 2);
        }
        return $values;
    }

    public static function present(array $layout): bool
    {
        foreach (self::LINES as $key) if (trim((string)($layout[$key] ?? '')) !== '') return true;
        return false;
    }

    public static function html(array $layout, float $left, float $right): string
    {
        if (!self::present($layout)) return '';
        return (new ViewRenderer())->render('offers/pdf/cover-company', compact('layout', 'left', 'right'));
    }

    public static function native(SimplePdf $pdf, array $layout, float $left, float $right): void
    {
        if (!self::present($layout)) return;
        $size = (float)($layout['company_font_size_pt'] ?? 8);
        $lineHeight = $size * 1.2;
        $top = $pdf->mmToPt(297 - (float)($layout['company_bottom_mm'] ?? 18)) - 3 * $lineHeight;
        foreach (self::LINES as $key) {
            $pdf->text($pdf->mmToPt($left), $top + $size * 0.8, (string)($layout[$key] ?? ''), $size);
            $top += $lineHeight;
        }
    }
}
