<?php
declare(strict_types=1);
namespace App\Services;

/** Link targets are resolved separately from visible text and validated before output. */
final class EditorLinkService
{
    public static function templateTarget(string $target): string
    {
        // Browsers and DOMDocument encode braces in URI attributes (also during .cl cleanup).
        $decoded = rawurldecode($target);
        $token = '(?:\{[a-zA-Z_][a-zA-Z0-9_.]*\}|\{\{[a-zA-Z_][a-zA-Z0-9_.]*\}\})';
        // Editor.js prefixes bare variable URLs with http://; contact schemes must stay intact.
        if (preg_match('~^(?:https?://)?('.$token.')$~D', $decoded, $match)
            || preg_match('~^((?:tel|mailto):'.$token.')$~iD', $decoded, $match)) return $match[1];
        return $target;
    }

    public static function safeTarget(string $target, bool $allowTemplate = false): string
    {
        $target = trim($target);
        if ($target === '' || preg_match('/[\x00-\x1f\x7f<>"\']/', $target)) return '';
        if ($allowTemplate) {
            $target = self::templateTarget($target);
            if (preg_match('~^(?:(?:tel|mailto):)?(?:\{[a-zA-Z_][a-zA-Z0-9_.]*\}|\{\{[a-zA-Z_][a-zA-Z0-9_.]*\}\})$~D', $target)) return $target;
        }
        // Keep existing Unicode paths; URL validation itself expects ASCII bytes.
        $ascii = preg_replace_callback('/[^\x00-\x7f]/u', static fn(array $m): string => rawurlencode($m[0]), $target);
        if (preg_match('~^https?://~i', $target) && $ascii !== null && filter_var($ascii, FILTER_VALIDATE_URL)) return $target;
        if (preg_match('~^mailto:([^?]+)(?:\?[^\s]*)?$~iD', $target, $match) && filter_var($match[1], FILTER_VALIDATE_EMAIL)) return $target;
        if (preg_match('~^tel:(\+?[0-9][0-9 ().-]*(?:;ext=[0-9]+)?)$~iD', $target, $match)) return 'tel:'.preg_replace('/[ ().-]/', '', $match[1]);
        return '';
    }

    public static function resolve(string $template, array $values): string
    {
        if (stripos($template, 'href') === false) return $template;
        $document = json_decode($template, true);
        if (is_array($document) && isset($document['blocks'])) {
            $walk = static function (&$value) use (&$walk, $values): void {
                if (is_array($value)) foreach ($value as &$child) $walk($child);
                elseif (is_string($value)) $value = self::resolve($value, $values);
            };
            $walk($document);
            return json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
        return preg_replace_callback('~<a\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>~is', static function (array $tag) use ($values): string {
            // Tokenize complete attributes so text inside another attribute cannot masquerade as href.
            return preg_replace_callback('~(\s+)([^\s=/>]+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+)))?~s', static function (array $attribute) use ($values): string {
                if (strtolower($attribute[2]) !== 'href') return $attribute[0];
                $target = html_entity_decode($attribute[3] ?? $attribute[4] ?? $attribute[5] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
                // PREG_UNMATCHED_AS_NULL keeps single-quoted and unquoted attributes distinct.
                $target = self::templateTarget($target);
                if (!str_contains($target, '{')) return $attribute[0];
                $target = strtr($target, $values);
                $target = str_contains($target, '{') ? '' : self::safeTarget($target);
                return $target === '' ? '' : $attribute[1].'href="'.htmlspecialchars($target, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';
            }, $tag[0], -1, $count, PREG_UNMATCHED_AS_NULL) ?? $tag[0];
        }, $template) ?? $template;
    }
}
