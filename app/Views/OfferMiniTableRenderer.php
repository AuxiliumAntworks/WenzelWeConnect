<?php
declare(strict_types=1);

namespace App\Views;

/** Converts sanitized text paragraphs to small, borderless offer tables. */
final class OfferMiniTableRenderer
{
    public static function html(string $html): string
    {
        if (!str_contains($html, '|')) { return $html; }
        return preg_replace_callback('/(?:<p>.*?<\/p>\s*)+/isu', static function (array $match): string {
            if (!str_contains($match[0], '|')) { return $match[0]; }
            preg_match_all('/<p>(.*?)<\/p>/isu', $match[0], $paragraphs);
            $out = ''; $pending = [];
            $flush = static function () use (&$out, &$pending): void {
                if (!$pending) { return; }
                $columns = max(array_map('count', $pending));
                $out .= '<table class="w-mini-table" style="width:100%;table-layout:fixed;border-collapse:collapse;margin:2mm 0;">';
                foreach ($pending as $cells) {
                    $out .= '<tr>';
                    foreach (array_pad($cells, $columns, '') as $index => $cell) {
                        // Explicit cell widths also work in mPDF, which does not
                        // implement browser CSS table-layout:fixed.
                        $width = $columns === 2 ? ($index === 0 ? 25 : 75) : 100 / $columns;
                        $widthCss = number_format($width, 4, '.', '').'%';
                        $out .= '<td width="'.$widthCss.'" style="width:'.$widthCss.';vertical-align:top;padding:1mm 3mm 1mm 0;">'.trim($cell).'</td>';
                    }
                    $out .= '</tr>';
                }
                $out .= '</table>'; $pending = [];
            };
            foreach ($paragraphs[1] as $paragraph) {
                if (!str_contains($paragraph, '|')) {
                    $flush(); $out .= '<p>'.$paragraph.'</p>'; continue;
                }
                foreach (self::rows($paragraph) as $cells) {
                    if (count($cells) > 1) { $pending[] = $cells; }
                    else { $flush(); $out .= '<p>'.$cells[0].'</p>'; }
                }
            }
            $flush();
            return $out;
        }, $html) ?? $html;
    }

    private static function rows(string $inline): array
    {
        // nl2br emits a newline after each BR; it is not a second row break.
        $inline = preg_replace('/(<br\s*\/?>)\r?\n/i', '$1', $inline) ?? $inline;
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<meta charset="utf-8"><div id="mini-table-root">'.$inline.'</div>');
        } finally {
            libxml_clear_errors(); libxml_use_internal_errors($previous);
        }
        $rows = [['']]; $row = 0; $column = 0;
        $walk = static function (\DOMNode $node, array $tags = []) use (&$walk, &$rows, &$row, &$column): void {
            if ($node instanceof \DOMText) {
                foreach (preg_split('/(\||\r\n|\r|\n)/u', $node->nodeValue, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
                    if ($part === '|') { $rows[$row][++$column] = ''; }
                    elseif (in_array($part, ["\r\n", "\r", "\n"], true)) { $rows[++$row] = ['']; $column = 0; }
                    elseif ($part !== '') {
                        $text = htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                        foreach (array_reverse($tags) as $tag) { $text = '<'.$tag.'>'.$text.'</'.$tag.'>'; }
                        $rows[$row][$column] .= $text;
                    }
                }
                return;
            }
            if ($node instanceof \DOMElement) {
                if ($node->tagName === 'br') { $rows[++$row] = ['']; $column = 0; return; }
                if (in_array($node->tagName, ['b','strong','i','em','u'], true)) { $tags[] = $node->tagName; }
            }
            foreach ($node->childNodes as $child) { $walk($child, $tags); }
        };
        $root = $dom->getElementById('mini-table-root');
        if ($root) { $walk($root); }
        return $rows;
    }
}
