<?php
declare(strict_types=1);

namespace App\Pdf;

final class SimplePdf
{
    private array $pages = [];
    private string $current = '';
    private float $width = 595.28;   // A4 pt
    private float $height = 841.89;  // A4 pt
    private float $x = 40;
    private float $y = 40;
    private float $marginLeft = 42.52;
    private float $marginRight = 42.52;
    private float $marginTop = 56.69;
    private float $marginBottom = 56.69;
    private float $fontSize = 10.0;
    private string $fontFamily = 'Helvetica';
    private bool $hasBoldText = false;
    private bool $footerEnabled = false;
    private string $footerLeft = '';
    private float $footerFontSize = 7.5;
    private array $footerLines = [];
    private float $footerExtraHeight = 0;
    private ?array $pageHeading = null;

    public function __construct(float $marginLeftMm = 15, float $marginRightMm = 15, float $marginTopMm = 20, float $marginBottomMm = 20, string $fontFamily = 'Helvetica')
    {
        $allowedFonts = ['Helvetica', 'Times-Roman', 'Courier'];
        $this->fontFamily = in_array($fontFamily, $allowedFonts, true) ? $fontFamily : 'Helvetica';
        $this->marginLeft = $this->mm($marginLeftMm);
        $this->marginRight = $this->mm($marginRightMm);
        $this->marginTop = $this->mm($marginTopMm);
        $this->marginBottom = $this->mm($marginBottomMm);
        $this->addPage();
    }

    private function mm(float $mm): float
    {
        return $mm * 72 / 25.4;
    }

    public function setFooter(string $leftText, float $fontSize = 7.5): void
    {
        $this->footerEnabled = true; // setFooter is called only when the footer is enabled; an empty left side keeps pagination.
        $this->footerLeft = trim($leftText);
        $this->footerFontSize = max(5.0, min(12.0, $fontSize));
        $this->marginBottom -= $this->footerExtraHeight;
        $this->footerLines = $this->wrapFooter($this->footerLeft);
        $this->footerExtraHeight = max(0, count($this->footerLines) - 1) * $this->footerFontSize * 1.2;
        $this->marginBottom += $this->footerExtraHeight;
    }

    public function setPageHeading(array $heading): void
    {
        $this->pageHeading = $heading;
        $this->hasBoldText = true;
    }

    private function pageHeadingContent(): string
    {
        if ($this->pageHeading === null) return '';
        $heading = $this->pageHeading;
        $x = $this->mm($heading['left_mm']);
        $top = $this->mm($heading['top_mm']);
        $titleSize = (float)$heading['title_size_pt'];
        $numberSize = (float)$heading['number_size_pt'];
        $titleY = $this->height - $top - $titleSize * 0.8;
        $numberY = $this->height - $top - $titleSize * 1.1 - $numberSize * 0.8;
        $title = $this->escape($this->toPdfText($heading['title']));
        $number = $this->escape($this->toPdfText($heading['number']));
        return 'BT /F2 '.$this->num($titleSize).' Tf 1 0 0 1 '.$this->num($x).' '.$this->num($titleY).' Tm ('.$title.") Tj ET\n"
            .'BT /F1 '.$this->num($numberSize).' Tf 1 0 0 1 '.$this->num($x).' '.$this->num($numberY).' Tm ('.$number.") Tj ET\n";
    }

    public function addPage(): void
    {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
        }
        $this->current = '';
        $this->x = $this->marginLeft;
        $this->y = $this->marginTop;
    }

    private function ensureSpace(float $needed): void
    {
        if ($this->y + $needed > $this->height - $this->marginBottom) {
            $this->addPage();
        }
    }

    /** Reserve a small indivisible drawing using the actual footer-aware page bounds. */
    public function reserveSpace(float $height): void
    {
        $this->ensureSpace($height);
    }

    public function setFontSize(float $size): void
    {
        $this->fontSize = $size;
    }

    public function text(float $x, float $y, string $text, float $size = null, bool $bold = false): void
    {
        $size = $size ?? $this->fontSize;
        $pdfY = $this->height - $y;
        $safe = $this->escape($this->toPdfText($text));
        if ($bold) $this->hasBoldText = true;
        $font = $bold ? 'F2' : 'F1';
        $this->current .= "BT /{$font} {$size} Tf 1 0 0 1 " . $this->num($x) . " " . $this->num($pdfY) . " Tm ({$safe}) Tj ET\n";
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->current .= $this->num($x1) . ' ' . $this->num($this->height-$y1) . ' m ' . $this->num($x2) . ' ' . $this->num($this->height-$y2) . " l S\n";
    }

    /** Isolated stroke state: subsequent tables and text keep their previous appearance. */
    public function styledLine(float $x1,float $y1,float $x2,float $y2,float $width,string $color): void
    {
        if (!is_finite($width)||$width<=0||!preg_match('/^#[0-9a-fA-F]{6}$/D',$color)) throw new \InvalidArgumentException('Invalid line style');
        $rgb=array_map(static fn($part)=>hexdec($part)/255,str_split(substr($color,1),2));
        $this->current.='q '.$this->num($width).' w '.implode(' ',array_map(fn($v)=>$this->num($v),$rgb))." RG\n";
        $this->line($x1,$y1,$x2,$y2);
        $this->current.="Q\n";
    }

    public function rect(float $x, float $y, float $w, float $h): void
    {
        $this->current .= $this->num($x) . ' ' . $this->num($this->height-$y-$h) . ' ' . $this->num($w) . ' ' . $this->num($h) . " re S\n";
    }

    public function heading(string $text, float $size = 16): void
    {
        $this->ensureSpace($size + 14);
        $this->text($this->marginLeft, $this->y, $text, $size);
        $this->y += $size + 8;
    }

    public function paragraph(string $text, float $size = 10, float $lineHeight = 14): void
    {
        foreach ($this->wrap($text, $this->contentWidth(), $size) as $line) {
            $this->ensureSpace($lineHeight);
            $this->text($this->marginLeft, $this->y, $line, $size);
            $this->y += $lineHeight;
        }
        $this->y += 4;
    }

    /** Flow text at an explicit page-left coordinate, using a top-edge cursor in points. */
    public function positionedParagraph(float $leftMm, float $widthMm, float &$top, string $text, float $size, float $lineHeight, bool $bold = false): void
    {
        foreach ($this->wrap($text, $this->mm($widthMm), $size) as $line) {
            if ($top + $lineHeight > $this->height - $this->marginBottom) {
                $this->addPage();
                $top = $this->marginTop;
            }
            $this->text($this->mm($leftMm), $top + $size * 0.8, $line, $size, $bold);
            $top += $lineHeight;
        }
        $this->y = $top;
    }

    public function labelValue(string $label, string $value, float $size = 10): void
    {
        $this->ensureSpace(15);
        $this->text($this->marginLeft, $this->y, $label . ':', $size);
        $this->text($this->marginLeft + 120, $this->y, $value, $size);
        $this->y += 15;
    }

    public function labelValueLines(string $label, array $lines, float $size = 10, bool $dividerBefore = false): void
    {
        $clean = array_values(array_filter(array_map(static fn($v) => trim((string)$v), $lines), static fn($v) => $v !== ''));
        if (!$clean) { return; }
        $lineHeight = max(12.0, $size + 3.0);
        $this->ensureSpace(max(15.0, count($clean) * $lineHeight) + ($dividerBefore ? 12.0 : 0.0));
        if ($dividerBefore) {
            // Keep the divider with its values; isolate stroke styling from later output.
            $this->current .= "q 0.57 w 0.604 0.639 0.686 RG\n";
            $this->line($this->marginLeft, $this->y, $this->width - $this->marginRight, $this->y);
            $this->current .= "Q\n";
            $this->y += 12.0;
        }
        $labelText = str_ends_with($label, ':') ? $label : ($label . ':');
        $this->text($this->marginLeft, $this->y, $labelText, $size);
        $yy = $this->y;
        foreach ($clean as $line) {
            $this->text($this->marginLeft + 120, $yy, $line, $size);
            $yy += $lineHeight;
        }
        $this->y += max(15.0, count($clean) * $lineHeight);
    }

    /**
     * Label column like labelValueLines, followed by value columns. Each row is either
     * ['span' => lines] or ['cells' => [columnIndex => lines]]; the last column is right-aligned
     * (pdf.table.numeric). Widths in pt, gap after every column except the last.
     */
    public function labelValueTable(string $label, array $rows, array $widths, float $gap, float $size = 10, bool $dividerBefore = false): void
    {
        if (!$rows) { return; }
        $lineHeight = max(12.0, $size + 3.0);
        $height = 0.0;
        foreach ($rows as $row) { $height += $this->tableRowLineCount($row) * $lineHeight; }
        $this->ensureSpace(max(15.0, $height) + ($dividerBefore ? 12.0 : 0.0));
        if ($dividerBefore) {
            $this->current .= "q 0.57 w 0.604 0.639 0.686 RG\n";
            $this->line($this->marginLeft, $this->y, $this->width - $this->marginRight, $this->y);
            $this->current .= "Q\n";
            $this->y += 12.0;
        }
        $this->text($this->marginLeft, $this->y, str_ends_with($label, ':') ? $label : ($label . ':'), $size);
        $last = count($widths) - 1;
        $yy = $this->y;
        foreach ($rows as $row) {
            if (isset($row['span'])) {
                foreach ($row['span'] as $index => $line) { $this->text($this->marginLeft + 120, $yy + $index * $lineHeight, (string)$line, $size); }
            } else {
                $x = $this->marginLeft + 120;
                $dots = $row['dots'] ?? [];
                $dotWidth = $this->textWidth('.', $size);
                foreach ($widths as $column => $columnWidth) {
                    $cell = array_values($row['cells'][$column] ?? []);
                    foreach ($cell as $index => $line) {
                        if ((string)$line === '') { continue; }
                        $offset = $column === $last ? max(0.0, $columnWidth - $this->textWidth((string)$line, $size)) : 0.0;
                        $this->text($x + $offset, $yy + $index * $lineHeight, (string)$line, $size);
                    }
                    if (!empty($dots[$column]) && $cell && $column < $last) {
                        $lastLine = (string)$cell[count($cell) - 1];
                        $start = $x + $this->textWidth($lastLine, $size) + $dotWidth;
                        $nextX = $x + $columnWidth + $gap;
                        $end = $column + 1 === $last
                            ? $nextX + $widths[$last] - $this->textWidth((string)(array_values($row['cells'][$last] ?? [])[count($cell) - 1] ?? ''), $size) - $dotWidth
                            : $nextX - 3.0;
                        $count = (int)floor(($end - $start) / $dotWidth);
                        if ($count > 0) { $this->text($end - $count * $dotWidth, $yy + (count($cell) - 1) * $lineHeight, str_repeat('.', $count), $size); }
                    }
                    $x += $columnWidth + $gap;
                }
            }
            $yy += $this->tableRowLineCount($row) * $lineHeight;
        }
        $this->y += max(15.0, $height);
    }

    private function tableRowLineCount(array $row): int
    {
        if (isset($row['span'])) { return max(1, count($row['span'])); }
        return max(1, ...array_map('count', $row['cells'] ?: [[]]));
    }

    /** Core-font advance width (Helvetica metrics; Courier monospaced; Times approximated by Helvetica). */
    public function textWidth(string $text, float $size): float
    {
        $encoded = $this->toPdfText($text);
        if ($this->fontFamily === 'Courier') { return strlen($encoded) * 0.6 * $size; }
        static $metrics = null;
        if ($metrics === null) {
            $metrics = [];
            $ascii = [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,
                1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,
                333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584];
            foreach ($ascii as $offset => $width) { $metrics[chr(32 + $offset)] = $width; }
        }
        $sum = 0;
        foreach (str_split($encoded) as $char) {
            // Windows-1252 letters (Umlaute, ß, €) average the Latin letter width.
            $sum += $metrics[$char] ?? 556;
        }
        return $sum / 1000 * $size;
    }

    public function table(array $headers, array $rows, array $widths, float $size = 8.5, float $lineHeight = 12, array $numericColumns = [], bool $flushFirstColumn = false): void
    {
        $x = $this->marginLeft;
        $this->ensureSpace(20);
        if ($numericColumns) {
            $headerLines=[];$headerHeight=1;
            foreach ($headers as $i=>$h) {
                $headerLines[$i]=$this->wrap((string)$h,max(20,($widths[$i]??80)-6),$size);
                $headerHeight=max($headerHeight,count($headerLines[$i]));
            }
            $this->ensureSpace($headerHeight*$lineHeight+20);
            foreach ($headerLines as $i=>$lines) {
                $cellWidth=$widths[$i]??80;$yy=$this->y;
                foreach ($lines as $line) {
                    $offset=in_array($i,$numericColumns,true) ? max(3,$cellWidth-mb_strlen($line)*$size*0.48-3) : ($flushFirstColumn && $i === 0 ? 0 : 3);
                    $this->text($x+$offset,$yy,$line,$size);$yy+=$lineHeight;
                }
                $x+=$cellWidth;
            }
            $this->y+=($headerHeight-1)*$lineHeight;
        } else {
        foreach ($headers as $i => $h) {
            $cellWidth = $widths[$i] ?? 80;
            $headerText = (string)$h;
            if ($i > 0 && preg_match('/^\s*Zone\b/u', $headerText)) {
                $approxWidth = mb_strlen($headerText) * $size * 0.48;
                $this->text($x + max(3, $cellWidth - $approxWidth - 3), $this->y, $headerText, $size);
            } else {
                $this->text($x + ($flushFirstColumn && $i === 0 ? 0 : 3), $this->y, $headerText, $size);
            }
            $x += $cellWidth;
        }
        }
        $this->y += 8;
        $this->line($this->marginLeft, $this->y, $this->width - $this->marginRight, $this->y);
        $this->y += 12;

        foreach ($rows as $row) {
            $wrapped = [];
            $maxLines = 1;
            foreach ($row as $i => $cell) {
                $lines = $this->wrap((string)$cell, max(20, ($widths[$i] ?? 80)-6), $size);
                $wrapped[$i] = $lines;
                $maxLines = max($maxLines, count($lines));
            }
            $rowHeight = $maxLines * $lineHeight + 4;
            $this->ensureSpace($rowHeight);
            $x = $this->marginLeft;
            $isPlzRow = isset($row[0]) && in_array(trim((string)$row[0]), ['PLZ', 'PLZs'], true); // Nutzerentscheidung 10.11.2026: Bezeichnung „PLZ“
            foreach ($wrapped as $i => $lines) {
                $yy = $this->y;
                $cellWidth = $widths[$i] ?? 80;
                foreach ($lines as $line) {
                    if (($isPlzRow && $i > 0) || in_array($i,$numericColumns,true)) {
                        $approxWidth = mb_strlen((string)$line) * $size * 0.48;
                        $this->text($x + max(3, $cellWidth - $approxWidth - 3), $yy, $line, $size);
                    } else {
                        $this->text($x + ($flushFirstColumn && $i === 0 ? 0 : 3), $yy, $line, $size);
                    }
                    $yy += $lineHeight;
                }
                $x += $cellWidth;
            }
            $this->y += $rowHeight;
        }
        $this->y += 6;
    }

    public function pageBreak(): void
    {
        $this->addPage();
    }

    public function setYFromTop(float $y): void
    {
        $maxY = $this->height - $this->marginBottom - 20;
        $this->y = max($this->marginTop, min($maxY, $y));
    }

    public function getYFromTop(): float
    {
        return $this->y;
    }

    public function mmToPt(float $mm): float
    {
        return $this->mm($mm);
    }

    private function contentWidth(): float
    {
        return $this->width - $this->marginLeft - $this->marginRight;
    }

    private function wrap(string $text, float $width, float $size): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        if (trim($text) === '') {
            return [''];
        }
        $maxChars = max(12, (int)floor($width / ($size * 0.48)));
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $paragraph = trim(preg_replace('/\s+/u', ' ', $paragraph) ?? $paragraph);
            if ($paragraph === '') {
                $lines[] = '';
                continue;
            }
            $words = preg_split('/\s+/u', $paragraph) ?: [];
            $line = '';
            foreach ($words as $word) {
                $candidate = $line === '' ? $word : $line . ' ' . $word;
                if (mb_strlen($candidate) > $maxChars && $line !== '') {
                    $lines[] = $line;
                    $line = $word;
                } else {
                    $line = $candidate;
                }
            }
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        return $lines ?: [''];
    }

    /** Conservative core-font widths, including hard breaks for unspaced customer names. */
    private function wrapFooter(string $text): array
    {
        $lines=[];$limit=$this->contentWidth()*0.7;
        $width=function(string $text):float {
            $sum=0.0;
            foreach(str_split($this->toPdfText($text)) as $char){
                $sum += $this->fontFamily==='Courier' ? 0.6 : match(true) {
                    str_contains('MWmw@%&',$char)=>1.0,
                    $char===' '=>0.28,
                    str_contains("ilI.,:;!'|",$char)=>0.34,
                    ctype_lower($char)||ctype_digit($char)=>0.6,
                    ctype_upper($char)=>0.78,
                    default=>1.0,
                };
            }
            return $sum*$this->footerFontSize;
        };
        foreach(explode("\n",str_replace(["\r\n","\r"],"\n",$text)) as $paragraph){
            $line='';
            foreach(preg_split('/\s+/u',trim($paragraph))?:[] as $word){
                if($line!==''&&$width($line.' '.$word)>$limit){$lines[]=$line;$line='';}
                while($width($word)>$limit){
                    $length=1;
                    while($length<mb_strlen($word)&&$width(mb_substr($word,0,$length+1))<=$limit)$length++;
                    $lines[]=mb_substr($word,0,$length);$word=mb_substr($word,$length);
                }
                if($word!=='')$line.=($line===''?'':' ').$word;
            }
            $lines[]=$line;
        }
        return $lines?:[''];
    }

    private function toPdfText(string $text): string
    {
        $text = str_replace(["\r", "\n", "\t"], [' ', ' ', ' '], $text);
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '?', $text);
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }

    private function footerContent(int $pageNo, int $pageCount): string
    {
        if (!$this->footerEnabled) {
            return '';
        }
        $fontSize = $this->footerFontSize;
        $yLine = max(18, $this->marginBottom - 18);
        $yText = max(12, $this->marginBottom - 31);

        $right = $this->escape($this->toPdfText('Seite ' . $pageNo . ' von ' . $pageCount));
        $rightX = $this->width - $this->marginRight - max(52, $fontSize * 7.5);
        $out = '';
        // Akzentlinie ohne Badge-/Hintergrundfläche
        $out .= '0.51 0.74 0.13 RG 0.8 w ' . $this->num($this->marginLeft) . ' ' . $this->num($yLine) . ' m ' . $this->num($this->width - $this->marginRight) . ' ' . $this->num($yLine) . " l S\n";
        foreach ($this->footerLines as $index => $line) {
            $left = $this->escape($this->toPdfText($line));
            $out .= "BT /F1 {$fontSize} Tf 0.07 0.08 0.16 rg 1 0 0 1 " . $this->num($this->marginLeft) . ' ' . $this->num($yText - 3 - $index * $fontSize * 1.2) . " Tm ({$left}) Tj ET\n";
        }
        $out .= "BT /F1 {$fontSize} Tf 0.35 0.35 0.35 rg 1 0 0 1 " . $this->num($rightX) . ' ' . $this->num($yText - 3) . " Tm ({$right}) Tj ET\n";
        $out .= "0 0 0 rg 0 0 0 RG\n";
        return $out;
    }

    public function output(): string
    {
        if ($this->current !== '') {
            $this->pages[] = $this->current;
            $this->current = '';
        }

        if ($this->pageHeading !== null) {
            $headingContent = $this->pageHeadingContent();
            foreach ($this->pages as $index => $content) {
                // A cover with its own heading position keeps page 1 free of the repeated heading.
                if ($index === 0 && !empty($this->pageHeading['skip_first_page'])) continue;
                $this->pages[$index] = $headingContent . $content;
            }
        }

        if ($this->footerEnabled) {
            $pageCount = count($this->pages);
            foreach ($this->pages as $i => $content) {
                $this->pages[$i] = $content . $this->footerContent($i + 1, $pageCount);
            }
        }

        $objects = [];
        $objects[] = "<< /Type /Catalog /Pages 2 0 R >>";
        $kids = [];
        $contentObjectNumbers = [];
        $pageObjectNumbers = [];

        $fontObjectNumber = 3;
        $objects[] = "<< /Type /Pages /Kids [] /Count 0 >>";
        $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$this->fontFamily} /Encoding /WinAnsiEncoding >>";
        $boldFontObjectNumber = null;
        if ($this->hasBoldText) {
            $boldFontObjectNumber = count($objects) + 1;
            $boldFamily = match ($this->fontFamily) {
                'Times-Roman' => 'Times-Bold',
                'Courier' => 'Courier-Bold',
                default => 'Helvetica-Bold',
            };
            $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /{$boldFamily} /Encoding /WinAnsiEncoding >>";
        }

        foreach ($this->pages as $content) {
            $contentObjectNumber = count($objects) + 1;
            $objects[] = "<< /Length " . strlen($content) . " >>\nstream\n{$content}endstream";
            $pageObjectNumber = count($objects) + 1;
            $fonts = "/F1 {$fontObjectNumber} 0 R" . ($boldFontObjectNumber === null ? '' : " /F2 {$boldFontObjectNumber} 0 R");
            $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->width} {$this->height}] /Resources << /Font << {$fonts} >> >> /Contents {$contentObjectNumber} 0 R >>";
            $contentObjectNumbers[] = $contentObjectNumber;
            $pageObjectNumbers[] = $pageObjectNumber;
            $kids[] = "{$pageObjectNumber} 0 R";
        }

        $objects[1] = "<< /Type /Pages /Kids [" . implode(' ', $kids) . "] /Count " . count($kids) . " >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $i => $obj) {
            $offsets[$i+1] = strlen($pdf);
            $pdf .= ($i+1) . " 0 obj\n{$obj}\nendobj\n";
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects)+1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i=1; $i<=count($objects); $i++) {
            $pdf .= str_pad((string)$offsets[$i], 10, '0', STR_PAD_LEFT) . " 00000 n \n";
        }
        $pdf .= "trailer\n<< /Size " . (count($objects)+1) . " /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";
        return $pdf;
    }
}
