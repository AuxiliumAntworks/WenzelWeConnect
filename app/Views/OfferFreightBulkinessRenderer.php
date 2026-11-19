<?php
declare(strict_types=1);

namespace App\Views;

use App\Services\OfferFreightBulkinessService;
use App\Pdf\SimplePdf;

final class OfferFreightBulkinessRenderer
{
    // Keep ordinary rules together without creating an unbreakable 100-line block.
    private const LINES_PER_GROUP = 10;
    // Value area beside the 120 pt label column; conservative for Helvetica and DejaVu Sans at 10 pt.
    private const VALUE_WIDTH = 370.0;
    // Space between table columns (Nutzerentscheidung 12.11.2026: „|“ trennt Spalten).
    private const COLUMN_GAP = 12.0;

    private static function characterWidth(string $character): float
    {
        return str_contains(" ilI.,:;!|'`",$character) ? 3.5
            : (str_contains('MW@%mw',$character) ? 10.0 : (preg_match('/[A-Z]/',$character) ? 8.0 : 7.0));
    }

    private static function textWidth(string $text): float
    {
        $width=0.0;
        foreach (mb_str_split($text) as $character) $width+=self::characterWidth($character);
        return $width;
    }

    /** Wrap only new free text; historical numeric PDF lines retain their exact layout. */
    private static function lines(?string $json): array
    {
        $lines=[];
        foreach (OfferFreightBulkinessService::decode($json) as $row) {
            $text=OfferFreightBulkinessService::line($row);
            if (!isset($row['text'])) { $lines[]=$text; continue; }
            // The existing value column has at least 390 pt; leave room for font differences.
            $line=''; $width=0.0;
            foreach (mb_str_split($text) as $character) {
                $characterWidth=self::characterWidth($character);
                if ($line!=='' && $width+$characterWidth>self::VALUE_WIDTH) {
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

    /** Word wrap for table cells; breaks unspaced words that exceed the column. */
    private static function wrapCell(string $text, float $maxWidth): array
    {
        if ($text==='') return [];
        $lines=[]; $line='';
        foreach (preg_split('/\s+/u',$text) ?: [] as $word) {
            $candidate=$line==='' ? $word : $line.' '.$word;
            if ($line!=='' && self::textWidth($candidate)>$maxWidth) { $lines[]=$line; $line=$word; }
            else $line=$candidate;
            while (mb_strlen($line)>1 && self::textWidth($line)>$maxWidth) {
                $length=1;
                while ($length<mb_strlen($line)-1 && self::textWidth(mb_substr($line,0,$length+1))<=$maxWidth) $length++;
                $lines[]=mb_substr($line,0,$length); $line=mb_substr($line,$length);
            }
        }
        if ($line!=='') $lines[]=$line;
        return $lines;
    }

    /**
     * Cells of a free-text row and, per boundary, whether „||“ asks for leader dots.
     * One leading/trailing separator (Markdown style) does not create an empty column.
     */
    private static function cells(string $text): array
    {
        $cells=[]; $dots=[];
        foreach (preg_split('/(\|\|?)/',$text,-1,PREG_SPLIT_DELIM_CAPTURE) ?: [] as $index=>$part) {
            if ($index%2===0) $cells[]=trim($part); else $dots[]=$part==='||';
        }
        if (count($cells)>1 && $cells[0]==='') { array_shift($cells); array_shift($dots); }
        if (count($cells)>1 && $cells[count($cells)-1]==='') { array_pop($cells); array_pop($dots); }
        return [$cells,$dots];
    }

    /**
     * Table layout when at least one free-text row uses „|“; null keeps the historical line layout.
     * Columns get their natural width (only the widest shrink if too wide), rows fill from the left
     * (Nutzerentscheidung 12.11.2026) and the table's last column is right-aligned. „||“ fills the
     * gap after a cell with leader dots; into the last column the value follows the cell's last line.
     */
    private static function table(?string $json): ?array
    {
        $parsed=[]; $columns=0;
        foreach (OfferFreightBulkinessService::decode($json) as $row) {
            $text=OfferFreightBulkinessService::line($row);
            $parsed[]=isset($row['text']) && str_contains($text,'|') ? self::cells($text) : [[$text],[]];
            $columns=max($columns,count($parsed[count($parsed)-1][0]));
        }
        if ($columns<2) return null;
        $last=$columns-1;
        $widths=array_fill(0,$columns,0.0);
        foreach ($parsed as [$cells]) {
            if (count($cells)<2) continue;
            foreach ($cells as $index=>$cell) $widths[$index]=max($widths[$index],min(self::VALUE_WIDTH,self::textWidth($cell)));
        }
        $available=self::VALUE_WIDTH-self::COLUMN_GAP*$last;
        if (array_sum($widths)>$available) {
            // Narrow columns keep their natural width; only the widest ones share the remaining space.
            $open=array_keys($widths); $remaining=$available;
            while ($open) {
                $share=$remaining/count($open);
                $fits=array_values(array_filter($open,static fn(int $index): bool => $widths[$index]<=$share));
                if (!$fits) { foreach ($open as $index) $widths[$index]=$share; break; }
                foreach ($fits as $index) $remaining-=$widths[$index];
                $open=array_values(array_diff($open,$fits));
            }
        }
        $rows=[];
        foreach ($parsed as [$cells,$dots]) {
            if (count($cells)<2) { $rows[]=['span'=>self::wrapCell($cells[0],self::VALUE_WIDTH)]; continue; }
            $wrapped=[]; $dotted=[];
            foreach ($cells as $index=>$cell) $wrapped[$index]=self::wrapCell($cell,max(1.0,$widths[$index]));
            foreach ($dots as $index=>$dot) {
                if (!$dot) continue;
                $dotted[$index]=true;
                // The dotted line is the last line of the cell; the following value starts on it.
                $next=$wrapped[$index+1]??[];
                if ($index+1===$last && count($next)>1) $next=[implode(' ',$next)];
                $wrapped[$index+1]=[...array_fill(0,max(0,count($wrapped[$index])-1),''),...$next];
            }
            $rows[]=['cells'=>$wrapped,'dots'=>$dotted];
        }
        return ['widths'=>$widths,'rows'=>$rows];
    }

    private static function pt(float $width): string
    {
        return number_format($width, 2, '.', '').'pt;';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function html(?string $json): string
    {
        $table = self::table($json);
        if ($table !== null) return self::tableHtml($table);
        $lines = self::lines($json);
        $html = '';
        foreach (array_chunk($lines, self::LINES_PER_GROUP) as $index => $group) {
            $values = array_map(self::escape(...), $group);
            // pdf.label-value: same 120 pt label column and 13 pt leading as SimplePdf.
            // Deliberately no data-table class: these are information, not tariff rows.
            $topRule = $index === 0 ? 'border-top:0.2mm solid #9aa3af;padding-top:2mm;' : '';
            $html .= '<table class="freight-bulkiness" style="width:100%;border-collapse:collapse;margin:2.5mm 0 0;page-break-inside:avoid;">'
                .'<tr><th style="width:42.333mm;padding:0 3mm 0 0;border:0;vertical-align:top;text-align:left;font-size:10pt;line-height:1.3;'.$topRule.'">Sperrigkeit:</th>'
                .'<td style="padding:0;border:0;vertical-align:top;text-align:left;font-size:10pt;line-height:1.3;'.$topRule.'">'.implode('<br>', $values).'</td></tr></table>';
        }
        return $html;
    }

    /** Same label column and leading as the line layout; value columns in pt, last one pdf.table.numeric. */
    private static function tableHtml(array $table): string
    {
        $widths = $table['widths'];
        $last = count($widths) - 1;
        $cell = 'border:0;vertical-align:top;font-size:10pt;line-height:1.3;';
        $html = '';
        foreach (array_chunk($table['rows'], self::LINES_PER_GROUP) as $chunk => $rows) {
            $topRule = $chunk === 0 ? 'border-top:0.2mm solid #9aa3af;padding-top:2mm;' : '';
            $html .= '<table class="freight-bulkiness freight-bulkiness--table" style="width:100%;border-collapse:collapse;margin:2.5mm 0 0;page-break-inside:avoid;">';
            foreach ($rows as $rowIndex => $row) {
                $rule = $rowIndex === 0 ? $topRule : '';
                $html .= '<tr><th style="width:42.333mm;padding:0 3mm 0 0;text-align:left;'.$cell.$rule.'">'.($rowIndex === 0 ? 'Sperrigkeit:' : '').'</th>';
                if (isset($row['span'])) {
                    $html .= '<td colspan="'.($last + 2).'" style="padding:0;text-align:left;'.$cell.$rule.'">'.implode('<br>', array_map(self::escape(...), $row['span'])).'</td>';
                } else {
                    $dots = $row['dots'] ?? [];
                    for ($index = 0; $index <= $last; $index++) {
                        $lines = array_map(self::escape(...), $row['cells'][$index] ?? []);
                        $width = $widths[$index] + ($index === $last ? 0.0 : self::COLUMN_GAP);
                        if (!empty($dots[$index]) && $index + 1 === $last) {
                            // mPDF dottab right-aligns the value at the end of the merged cell.
                            $value = implode(' ', array_map(self::escape(...), array_filter($row['cells'][$last] ?? [], static fn(string $line): bool => $line !== '')));
                            $lines[] = array_pop($lines).'<dottab outdent="0" />'.$value;
                            $html .= '<td colspan="2" style="width:'.self::pt($width + $widths[$last]).'padding:0;text-align:left;'.$cell.$rule.'">'.implode('<br>', $lines).'</td>';
                            break;
                        }
                        $padding = $index === $last ? 'padding:0;' : 'padding:0 '.(!empty($dots[$index]) ? '3.00' : number_format(self::COLUMN_GAP, 2, '.', '')).'pt 0 0;';
                        if (!empty($dots[$index]) && $lines) $lines[] = array_pop($lines).'<dottab outdent="0" />';
                        $align = $index === $last ? 'text-align:right;white-space:nowrap;' : 'text-align:left;';
                        $html .= '<td'.($index === $last ? ' class="pdf-table-numeric"' : '').' style="width:'.self::pt($width).$padding.$align.$cell.$rule.'">'.implode('<br>', $lines).'</td>';
                    }
                    // Remaining width stays empty so the columns sit directly beside the label.
                    $html .= '<td style="padding:0;'.$cell.$rule.'"></td>';
                }
                $html .= '</tr>';
            }
            $html .= '</table>';
        }
        return $html;
    }

    public static function simplePdf(SimplePdf $pdf, ?string $json): void
    {
        $table = self::table($json);
        if ($table !== null) {
            foreach (array_chunk($table['rows'], self::LINES_PER_GROUP) as $index => $rows) {
                $pdf->labelValueTable('Sperrigkeit', $rows, $table['widths'], self::COLUMN_GAP, 10, $index === 0);
            }
            return;
        }
        foreach (array_chunk(self::lines($json), self::LINES_PER_GROUP) as $index => $group) {
            $pdf->labelValueLines('Sperrigkeit', $group, 10, $index === 0);
        }
    }
}
