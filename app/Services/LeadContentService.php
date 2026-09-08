<?php
declare(strict_types=1);

namespace App\Services;

final class LeadContentService
{
    public static function html(?string $value): string {
        $value = trim((string)$value);
        if ($value === '') {
            return '<span class="w-muted">—</span>';
        }
    
        $decoded = json_decode($value, true);
        if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
            if (count($decoded['blocks']) === 0) {
                return '<span class="w-muted">—</span>';
            }
            $html = function_exists('editorjs_html') ? trim((string)editorjs_html($value)) : '';
            return $html !== '' ? $html : '<span class="w-muted">—</span>';
        }
    
        if ($value !== strip_tags($value)) {
            return '<div class="w-editor-content">'.self::sanitize($value).'</div>';
        }
    
        return nl2br(e($value));
    }

    public static function sanitize(string $html): string {
        $html = preg_replace('~<(script|style|iframe|object|embed|form)\b[^>]*>.*?</\1\s*>~isu', '', $html) ?? $html;
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><h1><h2><h3><h4><h5><h6><table><thead><tbody><tr><th><td><hr>');
        $html = preg_replace_callback('/<([a-z][a-z0-9]*)\b([^>]*)>/isu', static function (array $match): string {
            $tag = strtolower((string)$match[1]);
            if ($tag === 'a') {
                $href = '';
                if (preg_match('/\bhref\s*=\s*("|\')(.*?)\1/isu', (string)$match[2], $hrefMatch) === 1) {
                    $candidate = trim(html_entity_decode((string)$hrefMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    $scheme = strtolower((string)(parse_url($candidate, PHP_URL_SCHEME) ?? ''));
                    if (in_array($scheme, ['http', 'https', 'mailto', 'tel'], true)) {
                        $href = $candidate;
                    }
                }
                return $href !== '' ? '<a href="'.htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" target="_blank" rel="noopener noreferrer">' : '<a>';
            }
            $alignment = '';
            if (in_array($tag, ['p', 'li', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'th', 'td'], true)
                && preg_match('/\bstyle\s*=\s*("|\')(.*?)\1/isu', (string)$match[2], $styleMatch) === 1
                && preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\s*(?:;|$)/iu', (string)$styleMatch[2], $alignmentMatch) === 1) {
                $alignment = strtolower((string)$alignmentMatch[1]);
            }
            return '<'.$tag.($alignment !== '' ? ' style="text-align:'.$alignment.'"' : '').'>';
        }, $html) ?? $html;
        return trim($html);
    }

    public static function text(?string $value): string {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }
    
        $toPlainMultiline = static function(string $html): string {
            // Editor-/HTML-Zeilenumbrüche vor strip_tags in echte Newlines umwandeln.
            $html = preg_replace('~<\s*br\s*/?\s*>~i', "\n", $html) ?? $html;
            $html = preg_replace('~<\s*/\s*(p|div|li|h[1-6]|blockquote)\s*>~i', "\n", $html) ?? $html;
            $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $text = str_replace(["\r\n", "\r"], "\n", $text);
            $text = preg_replace("/[ \t]+\n/", "\n", $text) ?? $text;
            $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;
            return trim($text);
        };
    
        $decoded = json_decode($value, true);
        if (!is_array($decoded) || !isset($decoded['blocks']) || !is_array($decoded['blocks'])) {
            return $toPlainMultiline($value);
        }
    
        $lines = [];
        $appendItems = static function(array $items, int $level = 0) use (&$appendItems, &$lines, $toPlainMultiline): void {
            foreach ($items as $item) {
                if (is_array($item)) {
                    $content = (string)($item['content'] ?? $item['text'] ?? '');
                    $children = isset($item['items']) && is_array($item['items']) ? $item['items'] : [];
                } else {
                    $content = (string)$item;
                    $children = [];
                }
                $text = $toPlainMultiline($content);
                if ($text !== '') {
                    $lines[] = str_repeat('  ', $level) . '• ' . $text;
                }
                if ($children) {
                    $appendItems($children, $level + 1);
                }
            }
        };
    
        foreach ($decoded['blocks'] as $block) {
            if (!is_array($block)) continue;
            $type = (string)($block['type'] ?? '');
            $data = isset($block['data']) && is_array($block['data']) ? $block['data'] : [];
            if ($type === 'list') {
                $appendItems(isset($data['items']) && is_array($data['items']) ? $data['items'] : []);
                continue;
            }
            $text = $toPlainMultiline((string)($data['text'] ?? ''));
            if ($text !== '') {
                $lines[] = $text;
            }
        }
    
        return trim(implode("\n", $lines));
    }
}
