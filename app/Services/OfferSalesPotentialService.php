<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/** Internal sales estimates, independently of the offer's calculated prices. */
final class OfferSalesPotentialService
{
    public const PERIODS = LeadSalesPotentialService::PERIODS;
    public const PROBABILITIES = LeadSalesPotentialService::PROBABILITIES;

    public static function ready(PDO $pdo): bool
    {
        $columns = DatabaseSchema::columns($pdo, 'offers');
        return isset($columns['expected_revenue'], $columns['expected_revenue_period'], $columns['closing_probability']);
    }

    /** Reuse the lead rules without accepting lead-specific fields. */
    public static function normalize(array $input): array
    {
        return SalesPotentialValues::normalize($input);
    }

    /** Older forms must not clear estimates. Validate before any offer write. */
    public static function fromPost(PDO $pdo, array $post): ?array
    {
        if (!isset($post['offer_sales_potential_present'])) return null;
        if (!OfferSalesPotentialAccess::allowed()) throw new OfferFormValidationException('sales_potential_forbidden');
        if (!self::ready($pdo)) throw new OfferFormValidationException('sales_potential_unavailable');
        try {
            return self::normalize($post);
        } catch (DomainException) {
            throw new OfferFormValidationException('sales_potential_invalid');
        }
    }

    public static function formData(PDO $pdo, array $offer): array
    {
        if (!OfferSalesPotentialAccess::allowed()) return ['ready'=>false];
        return [
            'ready' => self::ready($pdo),
            'amount' => (string)($offer['expected_revenue'] ?? ''),
            'period' => $offer['expected_revenue_period'] ?? 'year',
            'closing_probability' => $offer['closing_probability'] ?? null,
        ];
    }

    public static function summary(array $offer): array
    {
        return SalesPotentialValues::summary($offer);
    }
}
