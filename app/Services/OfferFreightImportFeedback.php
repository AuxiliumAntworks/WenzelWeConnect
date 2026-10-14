<?php
declare(strict_types=1);

namespace App\Services;

/** Keeps potentially large validation messages out of HTTP redirect headers. */
final class OfferFreightImportFeedback
{
    private const KEY = 'offer_freight_import_errors';
    private const FALLBACK = 'Excel-Tabelle konnte nicht importiert werden. Bitte Eingaben prüfen.';

    public static function remember(int $offerId, int $blockInstanceId, string $message): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return self::FALLBACK;
        }
        $token = bin2hex(random_bytes(16));
        $messages = $_SESSION[self::KEY] ?? [];
        $messages[$token] = ['offer_id' => $offerId, 'block_id' => $blockInstanceId, 'message' => $message];
        // Retain separate responses for parallel tabs without accumulating abandoned errors.
        $_SESSION[self::KEY] = array_slice($messages, -10, null, true);
        return 'session:'.$token;
    }

    public static function resolve(int $offerId, int $blockInstanceId, mixed $value): string
    {
        if (!is_string($value)) {
            return self::FALLBACK;
        }
        // Already-open pages and old redirects retain their existing message contract.
        if (!str_starts_with($value, 'session:')) {
            return $value;
        }
        $token = substr($value, 8);
        if (session_status() !== PHP_SESSION_ACTIVE || !preg_match('/^[a-f0-9]{32}$/D', $token)) {
            return self::FALLBACK;
        }
        $entry = $_SESSION[self::KEY][$token] ?? null;
        if (!is_array($entry) || $entry['offer_id'] !== $offerId || $entry['block_id'] !== $blockInstanceId) {
            return self::FALLBACK;
        }
        unset($_SESSION[self::KEY][$token]);
        return $entry['message'];
    }
}
