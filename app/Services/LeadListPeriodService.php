<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;

final class LeadListPeriodService
{
    /** Group the selected page using the same local date for ordering and display. */
    public static function prepare(array $rows, ?DateTimeImmutable $now = null): array
    {
        $timezone = new DateTimeZone('Europe/Vienna');
        $now = ($now ?? new DateTimeImmutable('now', $timezone))->setTimezone($timezone);
        $today = $now->setTime(0, 0);
        $tomorrow = $today->modify('+1 day');
        $groups = ['current' => [], 'future' => [], 'past' => []];
        foreach ($rows as $row) {
            $followUp = (string)($row['list_date_kind'] ?? '') === 'follow_up';
            $date = $followUp
                ? (LeadDateService::local($row, 'list_follow_up_at') ?? LeadDateService::local($row, 'follow_up_at'))
                : LeadDateService::activity($row);
            $timestamp = ($date ?? $now)->getTimestamp();
            $period = $timestamp >= $tomorrow->getTimestamp() ? 'future'
                : ($timestamp >= $today->getTimestamp() ? 'current' : 'past');
            $row['list_period'] = $period;
            $row['list_timestamp'] = $timestamp;
            $groups[$period][] = $row;
        }
        foreach ($groups as $period => &$group) {
            usort($group, static function (array $a, array $b) use ($period): int {
                $dateOrder = $period === 'future'
                    ? $a['list_timestamp'] <=> $b['list_timestamp']
                    : $b['list_timestamp'] <=> $a['list_timestamp'];
                return $dateOrder ?: ((int)$b['id'] <=> (int)$a['id']);
            });
        }
        unset($group);
        return [
            'rows' => array_merge(...array_values($groups)),
            'counts' => array_map('count', $groups),
            'today' => $today,
            'tomorrow' => $tomorrow,
        ];
    }
}
