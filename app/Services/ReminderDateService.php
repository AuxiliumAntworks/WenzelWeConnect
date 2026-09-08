<?php
declare(strict_types=1);

namespace App\Services;

use Throwable;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final class ReminderDateService
{
    public static function isWeekend(?DateTimeInterface $at = null): bool {
        $timezone = new DateTimeZone('Europe/Vienna');
        $date = $at
            ? DateTimeImmutable::createFromInterface($at)->setTimezone($timezone)
            : new DateTimeImmutable('now', $timezone);
        return in_array((int)$date->format('N'), [6, 7], true);
    }

    public static function nextBusinessDay(?DateTimeInterface $at = null): DateTimeImmutable {
        $timezone = new DateTimeZone('Europe/Vienna');
        $date = $at
            ? DateTimeImmutable::createFromInterface($at)->setTimezone($timezone)
            : new DateTimeImmutable('now', $timezone);
        while (in_array((int)$date->format('N'), [6, 7], true)) {
            $date = $date->modify('+1 day');
        }
        return $date;
    }

    public static function deferredResult(array $base = [], ?DateTimeInterface $at = null): array {
        $next = self::nextBusinessDay($at);
        return array_merge([
            'checked' => 0,
            'sent' => 0,
            'failed' => 0,
            'skipped' => 0,
            'deferred_weekend' => true,
            'next_dispatch_at' => $next->setTime(0, 0)->format('Y-m-d H:i:s'),
            'message' => 'Interne Reminder werden am Wochenende nicht versendet und am nächsten Werktag nachgeholt.',
        ], $base);
    }

    public static function dueFromDelivery(?string $deliveryAt, int $days): string {
        $deliveryAt = trim((string)$deliveryAt);
        if ($deliveryAt === '' || $days <= 0) { return ''; }
        try {
            $dt = new DateTime($deliveryAt);
            $dt->modify('+'.(int)$days.' days');
            return $dt->format('Y-m-d H:i:s');
        } catch (Throwable $e) { return ''; }
    }

    public static function isDue(?string $dueAt, ?DateTimeInterface $now = null): bool {
        $dueAt = trim((string)$dueAt);
        if ($dueAt === '') { return false; }
        try { return (new DateTime($dueAt)) <= ($now ?? new DateTime('now')); } catch (Throwable $e) { return false; }
    }
}
