<?php

declare(strict_types=1);

namespace App\Auth;

use App\Core\Env;
use RuntimeException;

final class TotpSecretCrypto
{
    private const PREFIX = 'v1.';
    private const CIPHER = 'aes-256-gcm';
    private const AAD = 'wenzel-totp-secret';

    public static function isEncrypted(string $value): bool
    {
        return str_starts_with(trim($value), self::PREFIX);
    }

    public static function encrypt(string $plain, ?string $keyMaterial = null): string
    {
        $plain = trim($plain);
        if ($plain === '') {
            return '';
        }
        if (self::isEncrypted($plain)) {
            self::decrypt($plain, $keyMaterial);
            return $plain;
        }
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('OpenSSL ist für die sichere TOTP-Verwaltung erforderlich.');
        }

        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plain,
            self::CIPHER,
            self::cryptoKey($keyMaterial),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            self::AAD
        );
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            throw new RuntimeException('Das TOTP-Secret konnte nicht verschlüsselt werden.');
        }

        return self::PREFIX.rtrim(strtr(base64_encode($iv.$tag.$ciphertext), '+/', '-_'), '=');
    }

    public static function decrypt(string $stored, ?string $keyMaterial = null): string
    {
        $stored = trim($stored);
        if ($stored === '' || !self::isEncrypted($stored)) {
            // Zeitlich begrenzte Abwärtskompatibilität für den gestaffelten Rollout:
            // Nach erfolgreicher Migration existieren keine Klartextwerte mehr.
            return $stored;
        }
        if (!function_exists('openssl_decrypt')) {
            throw new RuntimeException('OpenSSL ist für die sichere TOTP-Verwaltung erforderlich.');
        }

        $encoded = strtr(substr($stored, strlen(self::PREFIX)), '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) < 29) {
            throw new RuntimeException('Das verschlüsselte TOTP-Secret ist ungültig.');
        }

        $plain = openssl_decrypt(
            substr($raw, 28),
            self::CIPHER,
            self::cryptoKey($keyMaterial),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 12),
            substr($raw, 12, 16),
            self::AAD
        );
        if (!is_string($plain) || $plain === '') {
            throw new RuntimeException('Das TOTP-Secret konnte nicht entschlüsselt werden. Schlüssel oder Daten sind ungültig.');
        }
        return $plain;
    }

    public static function configuredKeyMaterial(): string
    {
        $dedicated = trim((string)Env::get('TOTP_ENCRYPTION_KEY', ''));
        if ($dedicated !== '') {
            return self::validateKeyMaterial($dedicated, 'TOTP_ENCRYPTION_KEY');
        }

        $appKey = trim((string)Env::get('APP_KEY', ''));
        if ($appKey !== '') {
            return self::validateKeyMaterial($appKey, 'APP_KEY');
        }

        throw new RuntimeException('TOTP_ENCRYPTION_KEY oder ein starker APP_KEY muss vor der TOTP-Verschlüsselung konfiguriert werden.');
    }

    private static function cryptoKey(?string $keyMaterial): string
    {
        $material = $keyMaterial === null
            ? self::configuredKeyMaterial()
            : self::validateKeyMaterial($keyMaterial, 'übergebener TOTP-Schlüssel');
        return hash('sha256', $material.'|wenzel-totp-secret-v1', true);
    }

    private static function validateKeyMaterial(string $value, string $name): string
    {
        $value = trim($value);
        if (str_starts_with($value, 'base64:')) {
            $decoded = base64_decode(substr($value, 7), true);
            if (!is_string($decoded) || strlen($decoded) < 32) {
                throw new RuntimeException($name.' muss als base64:-Wert mindestens 32 Byte enthalten.');
            }
            return $decoded;
        }
        if (strlen($value) < 32 || str_starts_with(strtolower($value), 'change-me')) {
            throw new RuntimeException($name.' muss mindestens 32 Zeichen lang und produktiv gesetzt sein.');
        }
        return $value;
    }
}
