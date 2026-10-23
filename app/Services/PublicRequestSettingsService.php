<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class PublicRequestSettingsService
{
    public static function internalRecipient(string $kind): string
    {
        if ($kind === 'document_order') {
            $recipients = self::validateDocumentRecipients(\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'public_request_document_order_internal_to', ''));
            if ($recipients !== '') return $recipients;
            $kind = 'order';
        }
        $key = $kind === 'order' ? 'public_request_order_internal_to' : 'public_request_request_internal_to';
        foreach ([$key, 'public_request_internal_to', 'offer_mail_reply_to_email', 'offer_mail_from_email'] as $setting) {
            $email = trim((string)\App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), $setting, ''));
            if ($email !== '') {
                return $email;
            }
        }
        return 'angebote@wenzel-logistics.com';
    }

    /** Comma-separated addresses; reject the entire list instead of silently dropping errors. */
    public static function validateDocumentRecipients(mixed $value): string
    {
        if (!is_string($value) || strlen($value) > 16000 || preg_match('/[\r\n\x00]/', $value)) {
            throw new InvalidArgumentException('Bitte gültige Empfänger-Adressen für Dokumentbestellungen eingeben (mit Komma getrennt, maximal 50).');
        }
        if (trim($value) === '') return '';
        $parts = explode(',', $value);
        if (count($parts) > 50) throw new InvalidArgumentException('Für Dokumentbestellungen sind maximal 50 Empfänger-Adressen erlaubt.');
        foreach ($parts as $email) {
            if (!filter_var(trim($email), FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Bitte gültige Empfänger-Adressen für Dokumentbestellungen eingeben (mit Komma getrennt).');
        }
        return MailAddressService::merge($value);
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
