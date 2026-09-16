<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class PublicRequestSettingsService
{
    public static function internalRecipient(string $kind): string
    {
        $key = $kind === 'order' ? 'public_request_order_internal_to' : 'public_request_request_internal_to';
        foreach ([$key, 'public_request_internal_to', 'offer_mail_reply_to_email', 'offer_mail_from_email'] as $setting) {
            $email = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $setting, ''));
            if ($email !== '') {
                return $email;
            }
        }
        return 'angebote@wenzel-logistics.com';
    }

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
