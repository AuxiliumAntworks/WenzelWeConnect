<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Explicit inputs for the existing checklist, captured in the caller's read transaction.
 * Internal evaluation context, NOT an authorization boundary: the caller must authorize the
 * offer and its resources in the same snapshot before supplying layout, contacts and fuel data.
 */
final class OfferValidationSnapshot
{
    private function __construct(
        public readonly PDO $pdo,
        public readonly int $offerId,
        public readonly OfferStructureLayout $layout,
        public readonly array $baseRules,
        public readonly int $visibleContacts,
        public readonly array $countryMap,
        public readonly array $countryOptions,
        public readonly bool $fuelSurchargeAvailable,
        /** Mandanteneinstellung „Angebote ohne Ansprechpartner erlauben“ (Nutzerauftrag 10.11.2026). */
        public readonly bool $contactOptional = false,
    ) {}

    public static function capture(PDO $pdo, int $offerId, OfferStructureLayout $layout, int $visibleContacts, bool $fuelSurchargeAvailable, bool $contactOptional = false): self
    {
        if (!$pdo->inTransaction() || $offerId <= 0 || $visibleContacts < 0) {
            throw new \LogicException('Offer validation requires a valid offer and snapshot transaction.');
        }
        // Globally administered rule activation/severity; never use a process-wide settings cache.
        $raw = '';
        if (DatabaseSchema::cachedTableExists($pdo, 'offer_settings')) {
            $stmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=? AND is_active=1 LIMIT 1');
            $stmt->execute(['offer_validation_base_rules_json']);
            $raw = (string)($stmt->fetchColumn() ?: '');
        }
        $countryMap = [];
        if (DatabaseSchema::cachedTableExists($pdo, 'freight_countries')) {
            foreach ($pdo->query('SELECT country_code,name FROM freight_countries')->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $code = strtoupper(trim((string)($row['country_code'] ?? '')));
                $name = mb_strtolower(trim((string)($row['name'] ?? '')), 'UTF-8');
                if ($code !== '') {
                    $countryMap[$code] = $code;
                    if ($name !== '') { $countryMap[$name] = $code; }
                }
            }
        }
        return new self($pdo, $offerId, $layout, OfferValidationService::baseRulesFromJson($raw), $visibleContacts,
            $countryMap, CountryCatalogService::options($pdo, true, true), $fuelSurchargeAvailable, $contactOptional);
    }

    /** Only the two Spot inputs used by validation; preserves normalization and library fallback order. */
    public static function spotData(array $block): array
    {
        $raw = json_decode((string)($block['data_json'] ?? ''), true);
        $raw = is_array($raw) ? $raw : [];
        $data = [
            'spot_rows'=>OfferFreightSpotService::normalizeRows($raw['spot_rows'] ?? []),
            'spot_tours'=>OfferFreightTourService::normalize($raw['spot_tours'] ?? []),
        ];
        if (OfferBlockEditorRegistry::kind($block) === 'freight_spot') {
            $defaults = OfferBlockDataService::libraryDefaultDataFromJoin($block);
            foreach (['spot_rows','spot_tours'] as $key) {
                if ($data[$key] === [] && array_key_exists($key, $defaults)) { $data[$key] = $defaults[$key]; }
            }
            $data['spot_rows'] = OfferFreightSpotService::normalizeRows($data['spot_rows'] ?? []);
            if (!$data['spot_rows']) { $data['spot_rows'] = [OfferFreightSpotService::emptyRow()]; }
        }
        return $data;
    }

    public function assertOffer(int $offerId): void
    {
        if ($offerId !== $this->offerId || !$this->pdo->inTransaction()) {
            throw new \LogicException('Offer validation snapshot has a different offer or no active transaction.');
        }
    }
}
