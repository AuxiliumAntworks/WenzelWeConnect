<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class PublicRequestSettingsService
{
    public static function validateRecipient(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('Bitte eine gültige Empfänger-Adresse für das externe Formular eingeben.');
        }
        $email = trim($value);
        if ($email !== '' && (str_contains($value, "\r") || str_contains($value, "\n") || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            throw new InvalidArgumentException('Bitte eine gültige Empfänger-Adresse für das externe Formular eingeben.');
        }
        return $email;
    }
}
