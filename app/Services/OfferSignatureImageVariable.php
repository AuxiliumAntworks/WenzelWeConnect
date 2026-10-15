<?php
declare(strict_types=1);
namespace App\Services;

use App\Views\ViewRenderer;
use DomainException;

/** A graphic-only offer variable. Markers survive text sanitization; images enter afterwards. */
final class OfferSignatureImageVariable
{
    private const PATTERN = '/\{\{((?:mandant|wenzel)_(?:innen|aussen)dienst_unterschrift):([0-9]+)\}\}|\{((?:mandant|wenzel)_(?:innen|aussen)dienst_unterschrift):([0-9]+)\}/';

    /** @return array{0:string,1:array<string,string>} */
    public static function prepare(string $content, callable $source): array
    {
        if (!preg_match_all(self::PATTERN, $content, $matches, PREG_SET_ORDER)) return [$content, []];
        foreach ($matches as $match) {
            if (preg_match('~<[^>]*'.preg_quote($match[0], '~').'[^>]*>~s', $content)) {
                throw new DomainException('Unterschriftsvariable nur im Text platzieren, nicht in HTML-Attributen.');
            }
        }
        $sources = [];
        $tokens = []; $images = []; $empty = [];
        foreach ($matches as $match) {
            $width = (int)($match[2] !== '' ? $match[2] : $match[4]);
            if ($width < 1 || $width > 1000) throw new DomainException('Unterschriftsbreite muss zwischen 1 und 1000 mm liegen.');
            $name = $match[1] !== '' ? $match[1] : $match[3];
            $role = str_contains($name, '_innendienst_') ? 'processor' : 'sales';
            $src = $sources[$role] ??= $source($role);
            if ($src === '') { $empty[] = $match[0]; continue; }
            if (isset($tokens[$match[0]])) continue;
            $marker = 'WC_SIGNATURE_IMAGE_'.bin2hex(random_bytes(16));
            $tokens[$match[0]] = $marker;
            $images[$marker] = (new ViewRenderer())->render('offers/signature/inline-graphic', ['src'=>$src, 'widthMm'=>$width]);
        }
        return [strtr(PhoneClearLineService::removeEmptyTokens($content, $empty, true), $tokens), $images];
    }

    public static function plain(string $content): string
    {
        $plain = self::prepare($content, static fn(): string => '')[0];
        // The text-only fallback omits both graphics, including their column separator.
        // Validate all image variables above before removing a complete graphic pair.
        $pair = '/\{\{?(?:mandant|wenzel)_innendienst_unterschrift:[0-9]+\}\}?[ \t]*\|[ \t]*\{\{?(?:mandant|wenzel)_aussendienst_unterschrift:[0-9]+\}\}?/';
        if (!preg_match_all($pair, $content, $matches)) return $plain;
        $content = PhoneClearLineService::removeEmptyTokens($content, $matches[0], true);
        return self::prepare($content, static fn(): string => '')[0];
    }

    /** Uses the same authorized role resolution as the existing contact variables. */
    public static function source(?int $offerId, ?int $userId, string $role = 'sales'): string
    {
        if (!in_array($role, ['processor', 'sales'], true)) throw new DomainException('Unbekannte Signaturrolle.');
        $contact = OfferSignatureService::contactForRole($offerId, $role, $userId);
        $file = StoredAssetService::contact($contact, 'signature_svg_path');
        if (!$file) return '';
        $root = realpath(dirname(__DIR__, 2).'/storage/contacts');
        if (!$root || !str_starts_with($file, $root.DIRECTORY_SEPARATOR)) return '';
        if (filesize($file) > 5 * 1024 * 1024) throw new DomainException('Unterschriftsgrafik ist zu groß.');
        $bytes = file_get_contents($file);
        if ($bytes === false) throw new DomainException('Unterschriftsgrafik kann nicht gelesen werden.');
        try { $bytes = SvgSanitizer::sanitize($bytes); }
        catch (\RuntimeException $error) { throw new DomainException('Ungültige Unterschriftsgrafik.', 0, $error); }
        if (preg_match('~(?:href|src)\s*=\s*["\'](?!#)|url\s*\(|@import~i', $bytes)) throw new DomainException('Externe Inhalte in Unterschriftsgrafik.');
        return 'data:image/svg+xml;base64,'.base64_encode($bytes);
    }
}
