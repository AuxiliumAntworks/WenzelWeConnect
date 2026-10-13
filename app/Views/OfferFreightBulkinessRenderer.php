<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\OfferFreightBulkinessService;
use App\Pdf\SimplePdf;

final class OfferFreightBulkinessRenderer
{
    // Keep ordinary rules together without creating an unbreakable 100-line block.
    private const LINES_PER_GROUP = 10;

    public static function html(?string $json): string
    {
        $lines = OfferFreightBulkinessService::lines($json);
        $html = '';
        foreach (array_chunk($lines, self::LINES_PER_GROUP) as $index => $group) {
            $values = array_map(static fn(string $line): string => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $group);
            // pdf.label-value: same 120 pt label column and 13 pt leading as SimplePdf.
            // Deliberately no data-table class: these are information, not tariff rows.
            $topRule = $index === 0 ? 'border-top:0.2mm solid #9aa3af;padding-top:2mm;' : '';
            $html .= '<table class="freight-bulkiness" style="width:100%;border-collapse:collapse;margin:2.5mm 0 0;page-break-inside:avoid;">'
                .'<tr><th style="width:42.333mm;padding:0 3mm 0 0;border:0;vertical-align:top;text-align:left;font-size:10pt;line-height:1.3;'.$topRule.'">Sperrigkeit:</th>'
                .'<td style="padding:0;border:0;vertical-align:top;text-align:left;font-size:10pt;line-height:1.3;'.$topRule.'">'.implode('<br>', $values).'</td></tr></table>';
        }
        return $html;
    }

    public static function simplePdf(SimplePdf $pdf, ?string $json): void
    {
        foreach (array_chunk(OfferFreightBulkinessService::lines($json), self::LINES_PER_GROUP) as $index => $group) {
            $pdf->labelValueLines('Sperrigkeit', $group, 10, $index === 0);
        }
    }
}
