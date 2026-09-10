<?php
declare(strict_types=1);
namespace App\Services;

use DomainException;

final class IntermodalSegmentStatus
{
    public const LABELS = ['unreviewed'=>'Ungeprüft', 'functional'=>'Funktional', 'verified'=>'Geprüft'];

    public static function validate(mixed $status): string
    {
        if (!is_string($status) || !isset(self::LABELS[$status])) {
            throw new DomainException('Bitte einen gültigen Abschnittsstatus auswählen.');
        }
        return $status;
    }

    public static function fromRow(array $row): string
    {
        if (isset($row['status'])) {
            return is_string($row['status']) && isset(self::LABELS[$row['status']]) ? $row['status'] : 'unreviewed';
        }
        return !empty($row['is_verified']) ? 'verified' : 'unreviewed';
    }

    public static function usable(array $row): bool
    {
        return !empty($row['is_active']) && in_array(self::fromRow($row), ['functional','verified'], true);
    }
}
