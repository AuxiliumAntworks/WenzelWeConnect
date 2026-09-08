<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Env;
use App\Core\DatabaseSchema;

final class CustomerAccessCipher
{
    public static function key(PDO $pdo): string
    {

        $settingKey = 'customer_request_access_crypto_secret';

        // Der Schlüssel wird einmalig dauerhaft in den zentralen Einstellungen abgelegt.
        // So bleibt die Funktion auch auf Installationen ohne gepflegten APP_KEY stabil
        // und bereits erzeugte Kundencodes bleiben nach Deployments gültig.
        try {
            if (DatabaseSchema::tableExists($pdo, 'offer_settings')) {
                $st = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:setting_key LIMIT 1');
                $st->execute([':setting_key'=>$settingKey]);
                $stored = trim((string)($st->fetchColumn() ?: ''));
                if ($stored !== '') {
                    $decoded = base64_decode($stored, true);
                    if (is_string($decoded) && strlen($decoded) === 32) {
                        $key = $decoded;
                        return $key;
                    }
                }

                $appSecret = trim((string)Env::get('APP_KEY', ''));
                $hasUsableAppSecret = $appSecret !== ''
                    && strlen($appSecret) >= 24
                    && !str_starts_with(strtolower($appSecret), 'change-me');

                // Bei einem bereits gültigen APP_KEY wird exakt dieselbe Schlüsselableitung
                // wie in v1342/v1343 verwendet. Dadurch bleiben vorhandene Codes lesbar.
                $generatedKey = $hasUsableAppSecret
                    ? hash('sha256', $appSecret, true)
                    : random_bytes(32);
                $encoded = base64_encode($generatedKey);

                $insert = $pdo->prepare('INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (:setting_key,:setting_value,"text","Schlüssel Anfragezugang","Interner kryptografischer Schlüssel für Kundencodes. Nicht manuell ändern.",1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=IF(setting_value IS NULL OR setting_value="",VALUES(setting_value),setting_value),is_active=1,updated_at=NOW()');
                $insert->execute([':setting_key'=>$settingKey, ':setting_value'=>$encoded]);

                // Bei parallelen Erstaufrufen kann ein anderer Prozess den Schlüssel zuerst
                // gespeichert haben. Deshalb immer den tatsächlich gespeicherten Wert laden.
                $st = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:setting_key LIMIT 1');
                $st->execute([':setting_key'=>$settingKey]);
                $stored = trim((string)($st->fetchColumn() ?: ''));
                $decoded = base64_decode($stored, true);
                if (is_string($decoded) && strlen($decoded) === 32) {
                    $key = $decoded;
                    return $key;
                }
            }
        } catch (Throwable $e) {
            error_log('Customer request access key initialization failed: '.$e->getMessage());
        }

        throw new RuntimeException('Der Sicherheitsschlüssel für den Anfragezugang konnte nicht initialisiert werden.');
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
