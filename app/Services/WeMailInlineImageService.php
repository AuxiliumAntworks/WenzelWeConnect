<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
use Throwable;

final class WeMailInlineImageService
{
    public static function inlineImageReferenceKey(string $reference): string
    {
        $reference = rawurldecode(html_entity_decode(trim($reference), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $reference = preg_replace('/^cid:/iu', '', $reference) ?? $reference;
        return mb_strtolower(trim($reference, " \t\n\r\0\x0B<>\"'"), 'UTF-8');
    }

    public static function inlineImageCidKeys(string $html): array
    {
        if (stripos($html, 'cid:') === false || preg_match_all('~cid:([^"\'\s)>]+)~iu', $html, $matches) < 1) { return []; }
        $keys = [];
        foreach ((array)($matches[1] ?? []) as $reference) {
            $key = \App\Services\WeMailInlineImageService::inlineImageReferenceKey((string)$reference);
            if ($key !== '') { $keys[$key] = true; }
        }
        return $keys;
    }

    public static function embedInlineImages(string $html, array $inlineImages): string
    {
        if (!$inlineImages || stripos($html, 'cid:') === false) { return $html; }
        return preg_replace_callback('~cid:([^"\'\s)>]+)~iu', function (array $match) use ($inlineImages): string {
            $key = \App\Services\WeMailInlineImageService::inlineImageReferenceKey((string)$match[1]);
            return $inlineImages[$key] ?? (string)$match[0];
        }, $html) ?? $html;
    }
}
