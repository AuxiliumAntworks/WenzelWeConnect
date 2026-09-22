<?php
declare(strict_types=1);
namespace App\Services;

/** Shared validation and compact display for internal sales estimates. */
final class SalesPotentialValues
{
    public const PERIODS = LeadSalesPotentialService::PERIODS;
    public const PROBABILITIES = LeadSalesPotentialService::PROBABILITIES;

    public static function normalize(array $input): array
    {
        $values = LeadSalesPotentialService::normalize(array_intersect_key($input, array_flip([
            'expected_revenue', 'expected_revenue_period', 'closing_probability',
        ])));
        return array_intersect_key($values, array_flip([
            'expected_revenue', 'expected_revenue_period', 'closing_probability',
        ]));
    }

    public static function summary(array $offer): array
    {
        $amount = (string)($offer['expected_revenue'] ?? '');
        $revenue = '';
        if ($amount !== '') {
            $value = (float)$amount;
            $thousands = $value >= 1000;
            $formatted = rtrim(rtrim(number_format($thousands ? $value / 1000 : $value, 2, ',', '.'), '0'), ',');
            $revenue = '€ '.$formatted.($thousands ? 'T' : '').' '.(self::PERIODS[$offer['expected_revenue_period'] ?? 'year'] ?? '');
        }
        $probability = ($offer['closing_probability'] ?? '') !== '' ? (int)$offer['closing_probability'].'%' : '';
        return [
            'revenue' => $revenue,
            'probability' => $probability,
            'compact' => implode(' | ', array_filter([$revenue, $probability], static fn(string $value): bool => $value !== '')),
        ];
    }
}
