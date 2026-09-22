<?php

declare(strict_types=1);

namespace App\Services;

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Core\Env;
use DateInterval;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class TenderNoteService
{
    public static function noteStatuses(): array {
        return [
            'note'=>['Hinweis','neutral'],
            'open'=>['Offen','warning'],
            'progress'=>['In Bearbeitung','info'],
            'done'=>['Erledigt','success'],
        ];
    }

    public static function noteSanitizeHtml(string $html, array $allowedImageIds = []): string {
        $html = trim($html);
        if ($html === '') { return ''; }
        $allowedImageIds = array_fill_keys(array_values(array_unique(array_filter(array_map('intval', $allowedImageIds), static fn(int $id): bool=>$id>0))), true);
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#isu', '', $html) ?? '';
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><s><ul><ol><li><blockquote><a><h3><h4><hr><img>');
        $html = preg_replace_callback('/<([a-z0-9]+)\b([^>]*)>/isu', static function(array $match) use ($allowedImageIds): string {
            $tag = strtolower((string)$match[1]);
            $attributes = (string)$match[2];
            if ($tag === 'img') {
                $imageId = 0;
                if (preg_match('/\bdata-tender-note-image-id\s*=\s*["\']?(\d+)/iu', $attributes, $idMatch) === 1) {
                    $imageId = (int)$idMatch[1];
                } elseif (preg_match('#\bsrc\s*=\s*["\']/(?:admin|system)/tenders/note-image\?id=(\d+)#iu', $attributes, $idMatch) === 1) {
                    $imageId = (int)$idMatch[1];
                }
                if ($imageId < 1 || !isset($allowedImageIds[$imageId])) { return ''; }
                $alt = '';
                if (preg_match('/\balt\s*=\s*(["\'])(.*?)\1/isu', $attributes, $altMatch) === 1) {
                    $alt = trim(strip_tags((string)$altMatch[2]));
                }
                return '<img src="/system/tenders/note-image?id='.$imageId.'" data-tender-note-image-id="'.$imageId.'" alt="'.e($alt).'" loading="lazy">';
            }
            if ($tag === 'a') {
                $href = '';
                if (preg_match('/\bhref\s*=\s*(["\'])(.*?)\1/isu', $attributes, $hrefMatch) === 1) {
                    $candidate = trim(html_entity_decode((string)$hrefMatch[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
                    if (preg_match('#^(https?://|mailto:|/)#iu', $candidate) === 1 && !str_starts_with($candidate, '//')) {
                        $href = $candidate;
                    }
                }
                return $href !== '' ? '<a href="'.e($href).'" target="_blank" rel="noopener noreferrer">' : '<a>';
            }
            return '<'.$tag.'>';
        }, $html) ?? '';
        return trim($html);
    }

    public static function noteHasContent(string $html): bool {
        if (preg_match('/<img\b/iu', $html) === 1) { return true; }
        $plain = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        return $plain !== '';
    }
}
