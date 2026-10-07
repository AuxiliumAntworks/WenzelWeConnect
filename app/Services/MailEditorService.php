<?php
declare(strict_types=1);

namespace App\Services;


final class MailEditorService
{
    public static function plain(string $value): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        $decoded = json_decode($value, true);
        if (!is_array($decoded) || !isset($decoded['blocks']) || !is_array($decoded['blocks'])) {
            return $value;
        }
        $lines = [];
        foreach ($decoded['blocks'] as $block) {
            $type = (string)($block['type'] ?? 'paragraph');
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];
            if ($type === 'list' && isset($data['items']) && is_array($data['items'])) {
                foreach ($data['items'] as $item) {
                    $text = is_array($item) ? (string)($item['content'] ?? '') : (string)$item;
                    $text = function_exists('editorjs_multiline_plain_text')
                        ? editorjs_multiline_plain_text($text)
                        : trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $text)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                    if ($text !== '') { $lines[] = '• ' . $text; }
                }
                continue;
            }
            $text = (string)($data['text'] ?? '');
            $text = function_exists('editorjs_multiline_plain_text')
                ? editorjs_multiline_plain_text($text)
                : trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $text)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
            if ($text !== '') { $lines[] = $text; }
        }
        return implode("\n\n", $lines);
    }

    public static function plainWithMap(string $template, array $map, bool $signatureBreaks = false): string {
        $template = self::plain(PhoneClearLineService::prepare($template, $map));
        if ($signatureBreaks) $template = self::signatureLinebreaks($template, "\n");
        return PhoneClearLineService::replace($template, $map);
    }

    public static function blockValue(string $value, bool $isSignature = false): string {
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if ($value === '') { return ''; }
        $lines = explode("\n", $value);
        $safeLines = [];
        foreach ($lines as $line) {
            $safeLines[] = htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        $joined = implode('<br>', $safeLines);
        // Signaturen werden fachlich als Block verstanden. So wird aus
        // "Mit freundlichen Grüßen {user.signature}" keine zusammengeklebte Zeile.
        return $isSignature ? '<br>' . $joined : $joined;
    }

    public static function applyMap(string $template, array $map): string {
        $template = trim(EditorLinkService::resolve(PhoneClearLineService::prepare($template, $map), $map));
        if ($template === '') { return ''; }
        if (!function_exists('editorjs_is_json') || !editorjs_is_json($template)) {
            return strtr($template, $map);
        }
    
        $signatureKeys = ['{user.signature}', '{{user_signature}}', '{wenzel.signatur.innendienst}', '{wenzel.innendienst.signatur}', '{{wenzel.signatur.innendienst}}', '{{wenzel.innendienst.signatur}}', '{{wenzel_signatur_innendienst}}', '{{wenzel_innendienst_signatur}}', '{wenzel.signature.processor}', '{{wenzel_signature_processor}}', '{wenzel.signatur.aussendienst}', '{wenzel.aussendienst.signatur}', '{{wenzel.signatur.aussendienst}}', '{{wenzel.aussendienst.signatur}}', '{{wenzel_signatur_aussendienst}}', '{{wenzel_aussendienst_signatur}}', '{wenzel.signature.sales}', '{{wenzel_signature_sales}}'];
        $signatureKeys = array_keys(\App\Services\OfferTextVariableService::withBraceAliases(array_fill_keys($signatureKeys, true)));
        $blockMap = [];
        foreach ($map as $key => $value) {
            $blockMap[(string)$key] = \App\Services\MailEditorService::blockValue((string)$value, in_array((string)$key, $signatureKeys, true));
        }
    
        $data = json_decode($template, true);
        if (!is_array($data) || !isset($data['blocks']) || !is_array($data['blocks'])) {
            return strtr($template, $map);
        }
    
        $replaceText = static function (&$text) use ($blockMap): void {
            if (is_string($text) && $text !== '') {
                $text = strtr($text, $blockMap);
            }
        };
    
        $walkItems = static function (&$items) use (&$walkItems, $replaceText): void {
            if (!is_array($items)) { return; }
            foreach ($items as &$item) {
                if (is_array($item)) {
                    if (isset($item['content'])) { $replaceText($item['content']); }
                    if (isset($item['text'])) { $replaceText($item['text']); }
                    if (isset($item['data']['text'])) { $replaceText($item['data']['text']); }
                    if (isset($item['items'])) { $walkItems($item['items']); }
                } elseif (is_string($item)) {
                    $replaceText($item);
                }
            }
            unset($item);
        };
    
        $newBlocks = [];
        foreach ($data['blocks'] as &$block) {
            if (!is_array($block)) { continue; }
    
            $textRef = $block['data']['text'] ?? null;
            $signatureKey = null;
            if (is_string($textRef)) {
                foreach ($signatureKeys as $candidateKey) {
                    if (array_key_exists($candidateKey, $map) && strpos($textRef, $candidateKey) !== false) {
                        $signatureKey = $candidateKey;
                        break;
                    }
                }
            }
    
            // Mehrzeilige User-Signaturen nicht als <br>-Kette in einen Editor.js-Absatz drücken.
            // Editor.js normalisiert solche Absätze später teilweise und klebt dann Zeilen wie
            // Telefon/E-Mail/Web zusammen. Deshalb wird der Signatur-Platzhalter in eigene
            // Absatzblöcke aufgelöst. So entspricht {user.signature} dem gespeicherten Text.
            if ($signatureKey !== null && is_string($textRef)) {
                $parts = explode($signatureKey, $textRef, 2);
                $prefix = strtr((string)($parts[0] ?? ''), array_diff_key($blockMap, array_flip($signatureKeys)));
                $suffix = strtr((string)($parts[1] ?? ''), array_diff_key($blockMap, array_flip($signatureKeys)));
                $makeParagraph = static function (string $text): array {
                    return [
                        'id' => substr('sig'.bin2hex(random_bytes(8)), 0, 12),
                        'type' => 'paragraph',
                        'data' => ['text' => $text],
                    ];
                };
                $prefixClean = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "
", $prefix)));
                if ($prefixClean !== '') { $newBlocks[] = $makeParagraph($prefix); }
                $signatureText = method_exists(\App\Services\OfferSignatureService::class, 'preserveLines')
                    ? \App\Services\OfferSignatureService::preserveLines((string)($map[$signatureKey] ?? ''))
                    : trim((string)($map[$signatureKey] ?? ''));
                foreach (explode("
", str_replace(["
", "
"], "
", $signatureText)) as $line) {
                    $line = trim($line);
                    if ($line === '') { continue; }
                    $newBlocks[] = $makeParagraph(htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                }
                $suffixClean = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "
", $suffix)));
                if ($suffixClean !== '') { $newBlocks[] = $makeParagraph($suffix); }
                continue;
            }
    
            if (isset($block['data']['text'])) { $replaceText($block['data']['text']); }
            if (isset($block['data']['caption'])) { $replaceText($block['data']['caption']); }
            if (isset($block['data']['items'])) { $walkItems($block['data']['items']); }
            $newBlocks[] = $block;
        }
        unset($block);
        $data['blocks'] = $newBlocks;
    
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Final HTML rendering for mail fields that support sized company logos. */
    public static function htmlWithMap(string $template, array $map): string
    {
        return \App\Views\MailLogoVariableRenderer::html(
            self::html(self::applyMap($template, $map)),
            (string)($map['{company.logo_url}'] ?? $map['{{company.logo_url}}'] ?? '')
        );
    }

    public static function html(string $value): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($value)) {
            $html = function_exists('editorjs_html') ? editorjs_html($value) : '';
            if (trim($html) !== '') { return $html; }
            return nl2br(e(editorjs_plain_text($value)));
        }
        if ($value !== strip_tags($value)) { return $value; }
        return nl2br(e($value));
    }

    public static function plainFromHtml(string $html): string {
        return trim(html_entity_decode(strip_tags(str_replace(['<br>','<br/>','<br />','</p>','</li>'], ["\n","\n","\n","\n","\n"], $html)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function signatureLinebreaks(string $template, string $break): string {
        if ($template === '') { return $template; }
        return (string)preg_replace_callback('/(Freundliche\s+Grüße|Mit\s+freundlichen\s+Grüßen)\s*((?:\{\{[^}]+\}\})|(?:\{[^}]+\}))/u', static function (array $m) use ($break): string {
            $key = (string)($m[2] ?? '');
            if (preg_match('/(?:user|mandant|wenzel|signatur|signature)/iu', $key) !== 1) {
                return (string)$m[0];
            }
            return trim((string)$m[1]) . $break . $key;
        }, $template);
    }

    public static function textareaValue(string $value): string {
        $value = trim($value);
        if ($value === '') { return ''; }
        $decoded = json_decode($value, true);
        if (is_array($decoded) && isset($decoded['blocks']) && is_array($decoded['blocks'])) {
            return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return $value;
    }
}
