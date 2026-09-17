<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use InvalidArgumentException;

final class OfferTypeComparisonService
{
    public static function selection(array $input, array $primary): array
    {
        $mode = $input['compare'] ?? 'none';
        if (!is_string($mode) || !in_array($mode, ['none','previous_year','custom'], true)) {
            throw new InvalidArgumentException('Bitte einen gültigen Vergleichsmodus auswählen.');
        }
        $from = self::previousYear($primary['from']);
        $to = self::previousYear($primary['to']);
        if ($mode === 'custom') {
            $from = $input['compare_from'] ?? $from;
            $to = $input['compare_to'] ?? $to;
        }
        $selection = OfferTypeStatisticsService::selection([
            'period'=>$mode !== 'custom' && $primary['quarters'] ? 'quarters' : 'custom',
            'quarters'=>$mode !== 'custom' ? $primary['quarters'] : [], 'from'=>$from, 'to'=>$to,
            'created_by'=>$primary['created_by'], 'customer_id'=>$primary['customer_id'],
        ]);
        return ['mode'=>$mode, 'selection'=>$selection];
    }

    /** Calendar comparison: preserve month ends, including February in leap years. */
    private static function previousYear(string $value): string
    {
        $date = new DateTimeImmutable($value);
        $target = $date->setDate((int)$date->format('Y') - 1, (int)$date->format('m'), 1);
        $day = $date->format('d') === $date->format('t') ? (int)$target->format('t') : min((int)$date->format('d'), (int)$target->format('t'));
        return $target->setDate((int)$target->format('Y'), (int)$target->format('m'), $day)->format('Y-m-d');
    }

    public static function metrics(array $current, array $reference): array
    {
        $rows = [];
        foreach (['total'=>'Erstellt','sent'=>'Versendet'] + OfferTypeStatisticsService::STATUSES + ['success_rate'=>'Erfolgsquote','sent_rate'=>'Versandquote'] as $key=>$label) {
            $rate = in_array($key, ['success_rate','sent_rate'], true);
            $a = $rate ? OfferTypeStatisticsService::rate($current, $key === 'sent_rate') : $current[$key];
            $b = $rate ? OfferTypeStatisticsService::rate($reference, $key === 'sent_rate') : $reference[$key];
            $delta = $a !== null && $b !== null ? $a - $b : null;
            $rows[$key] = ['label'=>$label, 'current'=>$a, 'reference'=>$b, 'delta'=>$delta,
                'relative'=>!$rate && $b > 0 ? 100 * $delta / $b : null, 'rate'=>$rate];
        }
        return $rows;
    }
}
