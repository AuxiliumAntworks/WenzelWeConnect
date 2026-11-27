<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

final class CustomerVatRequirementService
{
    public static function reasons(): array
    {
        return ['small_business'=>'Kleinunternehmer', 'public_organization'=>'Verwaltungsorganisation', 'association'=>'Verein', 'private_person'=>'Privatperson', 'virtual_holding'=>'Virtuelle Holding'];
    }

    public static function validate(mixed $uid, mixed $reason, bool $required): ?string
    {
        if (!is_string($uid) || ($reason !== null && !is_string($reason))) {
            throw new RuntimeException('Ungültige UID-Angabe.');
        }
        if (trim($uid) !== '') { return null; }
        $reason = trim((string)$reason);
        if ($reason !== '' && !isset(self::reasons()[$reason])) {
            throw new RuntimeException('Bitte einen gültigen Grund für die fehlende UID auswählen.');
        }
        if ($required && $reason === '') {
            throw new RuntimeException('Bitte eine UID eingeben oder einen zutreffenden Ausnahmegrund auswählen.');
        }
        return $reason !== '' ? $reason : null;
    }
}
