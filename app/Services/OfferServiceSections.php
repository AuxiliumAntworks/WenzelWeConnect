<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Immutable opt-in captured at creation; no date cutoff and no backfill of old offers. */
final class OfferServiceSections
{
    public const KEY = 'service_sections_version';
    public const SURCHARGE_CODE = 'surcharge.catalog';
    private static ?\WeakMap $offerVersions = null;

    public static function creationVersion(PDO $pdo, int $template): ?int
    {
        if (!DatabaseSchema::hasColumn($pdo, 'offers', self::KEY)
            || !DatabaseSchema::hasColumn($pdo, 'offer_templates', 'pdf_layout_key')
            || !DatabaseSchema::tableExists($pdo, 'offer_blocks')
            || !DatabaseSchema::tableExists($pdo, 'offer_structure_rules')) return null;
        // The nullable column is added before transactional catalog installation. Only
        // a complete migration may opt in new offers, including after a failed retry.
        $q = $pdo->prepare("SELECT pdf_layout_key FROM offer_templates WHERE id=?
            AND EXISTS(SELECT 1 FROM offer_blocks WHERE code='surcharge.catalog')
            AND EXISTS(SELECT 1 FROM offer_structure_rules WHERE area_key='road_surcharge')");
        $q->execute([$template]);
        return $q->fetchColumn() === 'annual' ? 1 : null;
    }

    /** Request/connection-local cache: this creation marker never changes on an existing offer. */
    public static function forOffer(PDO $pdo, int $offer): bool
    {
        if ($offer < 1 || !DatabaseSchema::hasColumn($pdo, 'offers', self::KEY)) return false;
        self::$offerVersions ??= new \WeakMap();
        $versions = self::$offerVersions[$pdo] ?? [];
        if (!array_key_exists($offer, $versions)) {
            $q = $pdo->prepare('SELECT service_sections_version FROM offers WHERE id=?');
            $q->execute([$offer]);
            $versions[$offer] = (int)$q->fetchColumn() === 1;
            self::$offerVersions[$pdo] = $versions;
        }
        return $versions[$offer];
    }

    /** Library defaults must never upgrade an existing offer. */
    public static function instanceDefaults(array $block, array $data, ?string $content, bool $separated): array
    {
        unset($data[self::KEY]);
        if ($separated && (OfferServiceOptionsService::isTransitTimeBlock($block) || OfferServiceOptionsService::isAdditionalServicesBlock($block))) {
            $data[self::KEY] = 1;
            if (OfferServiceOptionsService::isTransitTimeBlock($block)) {
                $content = str_replace(['im Punkt Zusatzleistungen', 'im Punkt <b>Zusatzleistungen</b>', 'im Punkt <strong>Zusatzleistungen</strong>'], 'in diesem Baustein unter Weitere Laufzeiten', (string)$content);
            }
        }
        return [$data, $content];
    }

    public static function separated(array $block): bool
    {
        $data = json_decode((string)($block['data_json'] ?? ''), true);
        return is_array($data) && ($data[self::KEY] ?? null) === 1;
    }

    public static function isSurcharge(array $block): bool
    {
        return OfferBlockEditorRegistry::codeValue($block) === self::SURCHARGE_CODE;
    }

    public static function fixedType(array $block): ?string
    {
        if (self::isSurcharge($block)) return 'surcharge';
        if (self::separated($block) && OfferServiceOptionsService::isAdditionalServicesBlock($block)) return 'additional_service';
        return null;
    }

    public static function ownsOptionalTransit(array $block): bool
    {
        return self::separated($block)
            ? OfferServiceOptionsService::isTransitTimeBlock($block)
            : (!self::isSurcharge($block) && OfferServiceOptionsService::isAdditionalServicesBlock($block));
    }

    public static function catalogForOffer(array $catalog, bool $separated): array
    {
        // Existing instances retain their layout; manually adding a new block is
        // allowed in every offer. Catalog authorization is handled by its caller.
        return $catalog;
    }
}
