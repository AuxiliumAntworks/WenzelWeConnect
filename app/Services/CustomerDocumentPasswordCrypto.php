<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use RuntimeException;

final class CustomerDocumentPasswordCrypto
{
    private const PREFIX = 'v1.';
    private const CIPHER = 'aes-256-gcm';
    private const AAD = 'wenzel-customer-document-pdf-password';

    public static function encrypt(string $password): string
    {
        if ($password === '') {
            return '';
        }
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('OpenSSL ist für das PDF-Schutzkennwort erforderlich.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt(
            $password,
            self::CIPHER,
            self::key(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            self::AAD
        );
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            throw new RuntimeException('Das PDF-Schutzkennwort konnte nicht verschlüsselt werden.');
        }
        return self::PREFIX.rtrim(strtr(base64_encode($iv.$tag.$ciphertext), '+/', '-_'), '=');
    }

    public static function decrypt(string $stored): string
    {
        $stored = trim($stored);
        if ($stored === '') {
            return '';
        }
        if (!str_starts_with($stored, self::PREFIX) || !function_exists('openssl_decrypt')) {
            throw new RuntimeException('Das gespeicherte PDF-Schutzkennwort ist ungültig.');
        }
        $encoded = strtr(substr($stored, strlen(self::PREFIX)), '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $raw = base64_decode($encoded, true);
        if (!is_string($raw) || strlen($raw) < 29) {
            throw new RuntimeException('Das gespeicherte PDF-Schutzkennwort ist beschädigt.');
        }
        $password = openssl_decrypt(
            substr($raw, 28),
            self::CIPHER,
            self::key(),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 12),
            substr($raw, 12, 16),
            self::AAD
        );
        if (!is_string($password) || $password === '') {
            throw new RuntimeException('Das PDF-Schutzkennwort konnte nicht entschlüsselt werden.');
        }
        return $password;
    }

    private static function key(): string
    {
        $material = trim((string)Env::get('CUSTOMER_DOCUMENT_PDF_PASSWORD_KEY', ''));
        $keyName = 'CUSTOMER_DOCUMENT_PDF_PASSWORD_KEY';
        if ($material === '') {
            $material = trim((string)Env::get('APP_KEY', ''));
            $keyName = 'APP_KEY';
        }
        if (str_starts_with($material, 'base64:')) {
            $decoded = base64_decode(substr($material, 7), true);
            if (!is_string($decoded) || strlen($decoded) < 32) {
                throw new RuntimeException($keyName.' muss als base64:-Wert mindestens 32 Byte enthalten.');
            }
            $material = $decoded;
        } elseif (strlen($material) < 32 || str_starts_with(strtolower($material), 'change-me')) {
            throw new RuntimeException($keyName.' muss mindestens 32 Zeichen lang und produktiv gesetzt sein.');
        }
        return hash('sha256', $material.'|'.self::AAD.'|v1', true);
    }
}
