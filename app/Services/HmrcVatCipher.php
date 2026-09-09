<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class HmrcVatCipher
{
    public static function cryptoKey(PDO $pdo): string {
        return hash('sha256', \App\Services\CustomerAccessCipher::key($pdo).'|wenzel-hmrc-vat-v1', true);
    }

    public static function encrypt(PDO $pdo, string $plain): string {
        if ($plain === '') { return ''; }
        if (!function_exists('openssl_encrypt')) {
            throw new RuntimeException('OpenSSL ist für die sichere HMRC-Zugangsdatenverwaltung erforderlich.');
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', \App\Services\HmrcVatCipher::cryptoKey($pdo), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-hmrc-vat');
        if ($cipher === false || strlen($tag) !== 16) {
            throw new RuntimeException('HMRC-Zugangsdaten konnten nicht verschlüsselt werden.');
        }
        return 'v1.'.rtrim(strtr(base64_encode($iv.$tag.$cipher), '+/', '-_'), '=');
    }

    public static function decrypt(PDO $pdo, string $payload): string {
        $payload = trim($payload);
        if ($payload === '') { return ''; }
        if (!str_starts_with($payload, 'v1.')) {
            // Ein eventuell aus einem frühen Teststand übernommener Klartextwert wird
            // weiterhin lesbar gehalten und beim nächsten Speichern verschlüsselt.
            return $payload;
        }
        if (!function_exists('openssl_decrypt')) { return ''; }
        $encoded = strtr(substr($payload, 3), '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) { return ''; }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', \App\Services\HmrcVatCipher::cryptoKey($pdo), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-hmrc-vat');
        return is_string($plain) ? $plain : '';
    }
}
