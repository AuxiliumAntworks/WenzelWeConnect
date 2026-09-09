<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use App\Services\OfferSettingStore;

final class DashboardGreetingTimeService
{
    public static function timezone(): DateTimeZone {
        $timezone = defined('WENZEL_APP_TIMEZONE') ? (string)WENZEL_APP_TIMEZONE : 'Europe/Vienna';
        try {
            return new DateTimeZone($timezone);
        } catch (Throwable) {
            return new DateTimeZone('Europe/Vienna');
        }
    }

    public static function timeDefaults(): array {
        return [
            'morning' => '05:00',
            'midday' => '10:00',
            'afternoon' => '14:00',
            'evening' => '18:00',
        ];
    }

    public static function timeSettings(PDO $pdo): array {
        $settings = [];
        foreach (\App\Services\DashboardGreetingTimeService::timeDefaults() as $scope => $default) {
            $value = trim((string)OfferSettingStore::get($pdo, 'dashboard_greeting_time_'.$scope.'_start', $default));
            $settings[$scope] = preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $default;
        }
        return $settings;
    }

    public static function timeMinutes(string $value): int {
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value)) {
            return -1;
        }
        [$hour, $minute] = array_map('intval', explode(':', $value, 2));
        return $hour * 60 + $minute;
    }

    public static function validateTimeSettings(array $values): array {
        $validated = [];
        foreach (\App\Services\DashboardGreetingTimeService::timeDefaults() as $scope => $default) {
            $value = trim((string)($values[$scope] ?? ''));
            if (\App\Services\DashboardGreetingTimeService::timeMinutes($value) < 0) {
                throw new RuntimeException('Bitte für jede Tageszeit eine gültige Uhrzeit im Format HH:MM angeben.');
            }
            $validated[$scope] = $value;
        }
        $minutes = array_map('App\\Services\\DashboardGreetingTimeService::timeMinutes', $validated);
        if (!($minutes['morning'] < $minutes['midday']
            && $minutes['midday'] < $minutes['afternoon']
            && $minutes['afternoon'] < $minutes['evening'])) {
            throw new RuntimeException('Die Startzeiten müssen in der Reihenfolge Morgen, Mittag, Nachmittag und Abend aufsteigend sein.');
        }
        return $validated;
    }

    public static function timeFormatMinutes(int $minutes): string {
        $minutes = ($minutes + 1440) % 1440;
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function timeScope(PDO $pdo, ?DateTimeInterface $now = null): string {
        $now = $now ?: new DateTimeImmutable('now', \App\Services\DashboardGreetingTimeService::timezone());
        $minuteOfDay = (int)$now->format('G') * 60 + (int)$now->format('i');
        $settings = array_map('App\\Services\\DashboardGreetingTimeService::timeMinutes', \App\Services\DashboardGreetingTimeService::timeSettings($pdo));
        if ($minuteOfDay >= $settings['morning'] && $minuteOfDay < $settings['midday']) { return 'morning'; }
        if ($minuteOfDay >= $settings['midday'] && $minuteOfDay < $settings['afternoon']) { return 'midday'; }
        if ($minuteOfDay >= $settings['afternoon'] && $minuteOfDay < $settings['evening']) { return 'afternoon'; }
        return 'evening';
    }

    public static function label(string $scope): string {
        return match ($scope) {
            'morning' => 'Guten Morgen',
            'midday' => 'Guten Tag',
            'afternoon' => 'Schönen Nachmittag',
            'evening' => 'Guten Abend',
            default => 'Willkommen',
        };
    }

    public static function scopeLabel(string $scope): string {
        return match ($scope) {
            'morning' => 'Morgen',
            'midday' => 'Mittag',
            'afternoon' => 'Nachmittag',
            'evening' => 'Abend',
            default => 'Immer',
        };
    }

    public static function scopes(PDO $pdo): array {
        $settings = \App\Services\DashboardGreetingTimeService::timeSettings($pdo);
        $minutes = array_map('App\\Services\\DashboardGreetingTimeService::timeMinutes', $settings);
        return [
            'all' => 'Immer',
            'morning' => 'Morgen ('.$settings['morning'].'–'.\App\Services\DashboardGreetingTimeService::timeFormatMinutes($minutes['midday'] - 1).')',
            'midday' => 'Mittag ('.$settings['midday'].'–'.\App\Services\DashboardGreetingTimeService::timeFormatMinutes($minutes['afternoon'] - 1).')',
            'afternoon' => 'Nachmittag ('.$settings['afternoon'].'–'.\App\Services\DashboardGreetingTimeService::timeFormatMinutes($minutes['evening'] - 1).')',
            'evening' => 'Abend ('.$settings['evening'].'–'.\App\Services\DashboardGreetingTimeService::timeFormatMinutes($minutes['morning'] - 1).')',
        ];
    }

    public static function weekdayScopes(): array {
        return [
            'all' => 'Alle Wochentage',
            '1' => 'Montag',
            '2' => 'Dienstag',
            '3' => 'Mittwoch',
            '4' => 'Donnerstag',
            '5' => 'Freitag',
            '6' => 'Samstag',
            '7' => 'Sonntag',
        ];
    }

    public static function monthScopes(): array {
        return [
            'all' => 'Alle Monate',
            '1' => 'Jänner',
            '2' => 'Februar',
            '3' => 'März',
            '4' => 'April',
            '5' => 'Mai',
            '6' => 'Juni',
            '7' => 'Juli',
            '8' => 'August',
            '9' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Dezember',
        ];
    }

    public static function seasonScopes(): array {
        return [
            'all' => 'Alle Jahreszeiten',
            'spring' => 'Frühling',
            'summer' => 'Sommer',
            'autumn' => 'Herbst',
            'winter' => 'Winter',
        ];
    }

    public static function weekdayScope(?DateTimeInterface $now = null): string {
        $now = $now ?: new DateTimeImmutable('now', \App\Services\DashboardGreetingTimeService::timezone());
        return $now->format('N');
    }

    public static function monthScope(?DateTimeInterface $now = null): string {
        $now = $now ?: new DateTimeImmutable('now', \App\Services\DashboardGreetingTimeService::timezone());
        return $now->format('n');
    }

    public static function seasonScope(?DateTimeInterface $now = null): string {
        $month = (int)\App\Services\DashboardGreetingTimeService::monthScope($now);
        return match (true) {
            $month >= 3 && $month <= 5 => 'spring',
            $month >= 6 && $month <= 8 => 'summer',
            $month >= 9 && $month <= 11 => 'autumn',
            default => 'winter',
        };
    }

    public static function triggerLabel(PDO $pdo, string $dimension, string $scope): string {
        $options = match ($dimension) {
            'time' => \App\Services\DashboardGreetingTimeService::scopes($pdo),
            'weekday' => \App\Services\DashboardGreetingTimeService::weekdayScopes(),
            'month' => \App\Services\DashboardGreetingTimeService::monthScopes(),
            'season' => \App\Services\DashboardGreetingTimeService::seasonScopes(),
            default => [],
        };
        return (string)($options[$scope] ?? $scope);
    }
}
