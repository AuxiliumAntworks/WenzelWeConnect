<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class CustomerAccessCipher
{
    public static function key(PDO $pdo): string
    {
        return CustomerAccessKeyService::key($pdo);
    }

    public static function encrypt(PDO $pdo, string $code): string
    {
        if (!function_exists('openssl_encrypt')) { throw new RuntimeException('OpenSSL ist für die sichere Codeverwaltung erforderlich.'); }
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($code, 'aes-256-gcm', \App\Services\CustomerAccessCipher::key($pdo), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-request-access');
        if ($cipher === false || strlen($tag) !== 16) { throw new RuntimeException('Zugriffscode konnte nicht verschlüsselt werden.'); }
        return 'v1.'.base64_encode($iv.$tag.$cipher);
    }

    public static function decrypt(PDO $pdo, string $payload): string
    {
        if (!str_starts_with($payload, 'v1.') || !function_exists('openssl_decrypt')) { return ''; }
        $raw = base64_decode(substr($payload, 3), true);
        if ($raw === false || strlen($raw) < 29) { return ''; }
        $iv = substr($raw, 0, 12); $tag = substr($raw, 12, 16); $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', \App\Services\CustomerAccessCipher::key($pdo), OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-request-access');
        return is_string($plain) ? $plain : '';
    }
}
