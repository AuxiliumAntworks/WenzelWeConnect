<?php
declare(strict_types=1);

namespace App\Views;

/** Converts sanitized text paragraphs to small, borderless offer tables. */
final class OfferMiniTableRenderer
{
    /** Mark only explicit paired contact-variable rows, before values/images are resolved.
     * The random marker is render-local and never persisted in editor content.
     * @return array{0:string,1:string}
     */
    public static function prepareContactColumns(string $content): array
    {
        if (!str_contains($content, '|')) return [$content, ''];
        $marker = 'WC_CONTACT_COLUMNS_'.bin2hex(random_bytes(16));
        $field = '(?:unterschrift:[0-9]+|name|funktion|mobil|email)';
        $left = '\\{\\{?(?:mandant|wenzel)_innendienst_'.$field.'\\}\\}?';
        $right = '\\{\\{?(?:mandant|wenzel)_aussendienst_'.$field.'\\}\\}?';
        $format = '(?:\\s|</?(?:b|strong|i|em|u|span)\\b[^>]*>)*';
        $pattern = '~('.$left.$format.'\\|'.$format.$right.')~u';
        $mark = static function (string $text) use ($pattern, $marker): string {
            $text = \App\Services\EditorVariableTokenService::joinFormattingRuns($text);
            return preg_replace($pattern, $marker.'$1', $text) ?? $text;
        };
        $document = json_decode($content, true);
        if (is_array($document) && is_array($document['blocks'] ?? null)) {
            foreach ($document['blocks'] as &$block) {
                if (($block['type'] ?? '') === 'paragraph' && is_string($block['data']['text'] ?? null)) {
                    $block['data']['text'] = $mark($block['data']['text']);
                }
            }
            unset($block);
            $prepared = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $content;
        } else {
            $prepared = $mark($content);
        }
        return str_contains($prepared, $marker) ? [$prepared, $marker] : [$content, ''];
    }

    public static function html(string $html, string $contactColumnMarker = ''): string
    {
        if (!str_contains($html, '|')) { return $html; }
        return preg_replace_callback('/(?:<p>.*?<\/p>\s*)+/isu', static function (array $match) use ($contactColumnMarker): string {
            if (!str_contains($match[0], '|')) { return $match[0]; }
            preg_match_all('/<p>(.*?)<\/p>/isu', $match[0], $paragraphs);
            $out = ''; $pending = []; $widths = null;
            $flush = static function () use (&$out, &$pending, &$widths, $contactColumnMarker): void {
                if (!$pending) { return; }
                $columns = max(array_map('count', $pending));
                // Steuerzeile „[Breiten 30 | 70]“ gilt nur für diese Tabelle und nur bei passender Spaltenzahl/Summe.
                $customWidths = $widths !== null && count($widths) === $columns ? $widths : null;
                $widths = null;
                $contacts = $columns === 2 && $contactColumnMarker !== ''
                    && str_contains(implode('', array_merge(...$pending)), $contactColumnMarker);
                if ($contactColumnMarker !== '') {
                    foreach ($pending as &$cells) {
                        foreach ($cells as &$cell) $cell = str_replace($contactColumnMarker, '', $cell);
                        unset($cell);
                    }
                    unset($cells);
                }
                $out .= '<table class="w-mini-table" style="width:100%;table-layout:fixed;border-collapse:collapse;margin:2mm 0;">';
                foreach ($pending as $cells) {
                    if ($contacts && trim(html_entity_decode(strip_tags(implode('', $cells)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') continue;
                    $out .= '<tr>';
                    foreach (array_pad($cells, $columns, '') as $index => $cell) {
                        // Explicit cell widths also work in mPDF, which does not
                        // implement browser CSS table-layout:fixed.
                        $width = $customWidths !== null && !$contacts ? $customWidths[$index]
                            : ($columns === 2 && !$contacts ? ($index === 0 ? 25 : 75) : 100 / $columns);
                        $widthCss = number_format($width, 4, '.', '').'%';
                        $out .= '<td width="'.$widthCss.'" style="width:'.$widthCss.';vertical-align:top;padding:1mm 3mm 1mm 0;">'.trim($cell).'</td>';
                    }
                    $out .= '</tr>';
                }
                $out .= '</table>'; $pending = [];
            };
            foreach ($paragraphs[1] as $paragraph) {
                $requested = self::widthControl($paragraph);
                if ($requested !== false) {
                    // Steuerzeile wird nie ausgegeben; sie beendet eine vorherige Tabelle.
                    $flush(); $widths = $requested; continue;
                }
                if (!str_contains($paragraph, '|')) {
                    $flush(); $out .= '<p>'.$paragraph.'</p>'; continue;
                }
                foreach (self::rows($paragraph) as $cells) {
                    if (count($cells) > 1) {
                        // Keep an adjoining label/value table at its existing 25/75 widths.
                        if ($pending && $contactColumnMarker !== '') {
                            $previousContact = str_contains(implode('', $pending[0]), $contactColumnMarker);
                            $currentContact = str_contains(implode('', $cells), $contactColumnMarker);
                            if ($previousContact !== $currentContact) $flush();
                        }
                        $pending[] = $cells;
                    }
                    else { $flush(); $out .= '<p>'.$cells[0].'</p>'; }
                }
            }
            $flush();
            return $out;
        }, $html) ?? $html;
    }

    /**
     * Steuerzeile „[Breiten 30 | 70]“ (Prozent je Spalte) für die direkt folgende Tabelle.
     * @return list<float>|null|false false = keine Steuerzeile; null = Steuerzeile mit ungültigen Werten (Standardbreiten)
     */
    public static function widthControl(string $paragraph): array|null|false
    {
        $text = trim(html_entity_decode(strip_tags($paragraph), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if (!preg_match('/^\[\s*Breiten\s+([^\]]*)\]$/iu', $text, $match)) { return false; }
        $values = [];
        foreach (explode('|', $match[1]) as $part) {
            $part = str_replace(',', '.', trim(str_replace('%', '', $part)));
            if (!is_numeric($part) || (float)$part <= 0) { return null; }
            $values[] = (float)$part;
        }
        return count($values) >= 2 && abs(array_sum($values) - 100) <= 1 ? $values : null;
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
