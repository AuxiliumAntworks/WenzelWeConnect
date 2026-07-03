<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;

final class PublicRequestTransitTimeService
{
    public const AVISO_NONE = 'none';
    public const AVISO_DRIVER = 'driver';
    public const AVISO_DEPOT = 'depot';

    /** @return array<int,string> */
    public static function avisoTypes(): array
    {
        return [self::AVISO_NONE, self::AVISO_DRIVER, self::AVISO_DEPOT];
    }

    public static function normalizeAvisoType(?string $value, bool $legacyAvisoRequested = false): string
    {
        $normalized = strtolower(trim((string)$value));
        $aliases = [
            'fahrer' => self::AVISO_DRIVER,
            'fahreraviso' => self::AVISO_DRIVER,
            'driver' => self::AVISO_DRIVER,
            'depot' => self::AVISO_DEPOT,
            'depotaviso' => self::AVISO_DEPOT,
            'none' => self::AVISO_NONE,
            'kein' => self::AVISO_NONE,
            'no' => self::AVISO_NONE,
            '' => self::AVISO_NONE,
        ];

        if (isset($aliases[$normalized])) {
            return $aliases[$normalized];
        }

        return $legacyAvisoRequested ? self::AVISO_DRIVER : self::AVISO_NONE;
    }

    public static function avisoLabel(?string $type): string
    {
        return match (self::normalizeAvisoType($type)) {
            self::AVISO_DRIVER => 'Fahreraviso',
            self::AVISO_DEPOT => 'Depotaviso',
            default => 'Kein Aviso',
        };
    }

    public static function workingDaysInclusive(?string $pickupDate, ?string $deliveryDate): ?int
    {
        $pickup = self::date($pickupDate);
        $delivery = self::date($deliveryDate);
        if (!$pickup || !$delivery) {
            return null;
        }

        $diffDays = (int)$pickup->diff($delivery)->format('%r%a');
        if ($diffDays < 0) {
            return 0;
        }

        $workingDays = 0;
        for ($i = 0; $i <= $diffDays; $i++) {
            $current = $pickup->modify('+' . $i . ' days');
            if ((int)$current->format('N') <= 5) {
                $workingDays++;
            }
        }

        return $workingDays;
    }

    /** @return array<int,string> */
    public static function validate(?string $pickupDate, ?string $deliveryDate, ?string $avisoType): array
    {
        $type = self::normalizeAvisoType($avisoType);
        if ($type === self::AVISO_NONE) {
            return [];
        }

        $workingDays = self::workingDaysInclusive($pickupDate, $deliveryDate);
        if ($workingDays === null) {
            return [];
        }

        $minimum = $type === self::AVISO_DEPOT ? 3 : 2;
        if ($workingDays >= $minimum) {
            return [];
        }

        if ($type === self::AVISO_DEPOT && $workingDays === 2) {
            return ['Bei 2 Tagen Laufzeit ist kein Depotaviso möglich. Bitte Fahreraviso wählen.'];
        }

        return [self::avisoLabel($type) . ' benötigt mindestens ' . $minimum . ' Werktage Laufzeit zwischen Abholung und Zustellung.'];
    }

    private static function date(?string $value): ?DateTimeImmutable
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (is_array($errors) && ((int)($errors['warning_count'] ?? 0) > 0 || (int)($errors['error_count'] ?? 0) > 0)) {
            return null;
        }

        return $date instanceof DateTimeImmutable ? $date : null;
    }
}
