<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Env;
use RuntimeException;

final class AiSettingsSecret
{
    private static function key(): string
    {
        $key = trim((string)Env::get('APP_KEY', ''));
        if (str_starts_with($key, 'base64:')) { $key = base64_decode(substr($key, 7), true) ?: ''; }
        if (strlen($key) < 32 || str_starts_with(strtolower($key), 'change-me')) {
            throw new RuntimeException('Für die verschlüsselte Speicherung ist ein sicherer APP_KEY mit mindestens 32 Bytes erforderlich.');
        }
        return hash_hkdf('sha256', $key, 32, 'weconnect/contact-signature-ai/v1');
    }

    public static function encrypt(string $plain): string
    {
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, 'contact-signature-ai');
        if ($cipher === false) { throw new RuntimeException('Der API-Schlüssel konnte nicht verschlüsselt werden.'); }
        return 'v1.'.base64_encode($iv.$tag.$cipher);
    }

    public static function decrypt(string $cipher): string
    {
        $raw = str_starts_with($cipher, 'v1.') ? base64_decode(substr($cipher, 3), true) : false;
        if ($raw === false || strlen($raw) < 29) { throw new RuntimeException('Der gespeicherte API-Schlüssel ist ungültig.'); }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'contact-signature-ai');
        if ($plain === false) { throw new RuntimeException('Der API-Schlüssel konnte nicht entschlüsselt werden. Bitte APP_KEY prüfen oder den API-Schlüssel neu eintragen.'); }
        return $plain;
    }
}
