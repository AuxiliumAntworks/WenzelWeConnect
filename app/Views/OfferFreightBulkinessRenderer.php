<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\OfferFreightBulkinessService;
use App\Pdf\SimplePdf;

final class OfferFreightBulkinessRenderer
{
    // Keep ordinary rules together without creating an unbreakable 100-line block.
    private const LINES_PER_GROUP = 10;

    /** Wrap only new free text; historical numeric PDF lines retain their exact layout. */
    private static function lines(?string $json): array
    {
        $lines=[];
        foreach (OfferFreightBulkinessService::decode($json) as $row) {
            $text=OfferFreightBulkinessService::line($row);
            if (!isset($row['text'])) { $lines[]=$text; continue; }
            // Conservative widths for both Helvetica and DejaVu Sans at 10 pt.
            // The existing value column has at least 390 pt; leave room for font differences.
            $line=''; $width=0.0;
            foreach (mb_str_split($text) as $character) {
                $characterWidth=str_contains(" ilI.,:;!|'`",$character) ? 3.5
                    : (str_contains('MW@%mw',$character) ? 10.0 : (preg_match('/[A-Z]/',$character) ? 8.0 : 7.0));
                if ($line!=='' && $width+$characterWidth>370) {
                    $space=mb_strrpos($line,' ');
                    if ($space!==false && $space>0) {
                        $lines[]=mb_substr($line,0,$space);
                        $line=mb_substr($line,$space+1);
                        // A conservative bound avoids remeasuring each retained character.
                        $width=mb_strlen($line)*10.0;
                    } else { $lines[]=$line; $line=''; $width=0.0; }
                }
                $line.=$character; $width+=$characterWidth;
            }
            if ($line!=='') $lines[]=trim($line);
        }
        return $lines;
    }

    public static function html(?string $json): string
    {
        $lines = self::lines($json);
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
        foreach (array_chunk(self::lines($json), self::LINES_PER_GROUP) as $index => $group) {
            $pdf->labelValueLines('Sperrigkeit', $group, 10, $index === 0);
        }
    }
}
