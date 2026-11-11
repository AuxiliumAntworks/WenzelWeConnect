<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Zwischenblatt-Darstellung je PDF-Vorlage (Nutzerauftrag 10.11.2026).
 * NULL in der Vorlage bedeutet Startwert; gespeicherte Angebote werden nicht verändert.
 */
final class OfferPdfInterleafLayout
{
    public const COLUMN = 'pdf_interleaf_title_size_pt';
    public const DEFAULT_TITLE_SIZE = 28.0;
    public const MIN_TITLE_SIZE = 12.0;
    public const MAX_TITLE_SIZE = 72.0;

    public static function titleSize(array $template): float
    {
        $value = $template[self::COLUMN] ?? null;
        if ($value === null || $value === '') return self::DEFAULT_TITLE_SIZE;
        if (!is_numeric($value)) throw new \DomainException('Ungültige Zwischenblatt-Einstellung.');
        $size = (float)$value;
        if ($size < self::MIN_TITLE_SIZE || $size > self::MAX_TITLE_SIZE) throw new \DomainException('Ungültige Zwischenblatt-Einstellung.');
        return $size;
    }

    /** Formularwert („28“ oder „28,5“) für die Vorlagenpflege; eine Nachkommastelle. */
    public static function parseTitleSize(mixed $input): float
    {
        $raw = is_string($input) ? str_replace(',', '.', trim($input)) : '';
        if ($raw === '' || preg_match('/^\d{1,2}(?:\.\d)?$/', $raw) !== 1) {
            throw new \InvalidArgumentException('Bitte eine Schriftgröße zwischen 12 und 72 pt angeben.');
        }
        $size = (float)$raw;
        if ($size < self::MIN_TITLE_SIZE || $size > self::MAX_TITLE_SIZE) {
            throw new \InvalidArgumentException('Bitte eine Schriftgröße zwischen 12 und 72 pt angeben.');
        }
        return $size;
    }

    public static function formatted(float $size): string
    {
        return rtrim(rtrim(number_format($size, 1, ',', ''), '0'), ',');
    }

    public static function forOffer(PDO $pdo, array $offer): float
    {
        $id = (int)($offer['template_id'] ?? 0);
        if ($id < 1 || !DatabaseSchema::cachedHasColumn($pdo, 'offer_templates', self::COLUMN)) return self::DEFAULT_TITLE_SIZE;
        $q = $pdo->prepare('SELECT '.self::COLUMN.' FROM offer_templates WHERE id=?');
        $q->execute([$id]);
        return self::titleSize($q->fetch(PDO::FETCH_ASSOC) ?: []);
    }

    public static function fromStand(array $stand): float
    {
        $id = (int)($stand['content']['offer']['template_id'] ?? 0);
        return self::titleSize($stand['catalogs']['template'][$id] ?? []);
    }

    /** Verfügbare Inhaltshöhe einer A4-Seite abzüglich Seitenränder und Fußzeilenreserve. */
    public static function contentHeightMm(float $marginTop, float $marginBottom): float
    {
        return max(60.0, 297.0 - $marginTop - $marginBottom - 14.0);
    }
}
