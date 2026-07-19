<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur fuer die CLI gedacht.\n");
}

$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';

use App\Core\Database;
use App\Core\Env;

Env::load($root.'/.env');
$apply = in_array('--apply', $argv, true);
$remote = in_array('--remote', $argv, true);

try {
    if ($remote) {
        $host = trim((string)Env::get('DB_HOST_REMOTE', ''));
        $port = trim((string)Env::get('DB_PORT_REMOTE', '3306')) ?: '3306';
        $database = trim((string)Env::get('DB_DATABASE_REMOTE', ''));
        $username = trim((string)Env::get('DB_USERNAME_REMOTE', ''));
        if ($host === '' || $database === '' || $username === '') {
            throw new RuntimeException('Remote-DB-Konfiguration ist unvollständig.');
        }
        $pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
            $username,
            (string)Env::get('DB_PASSWORD_REMOTE', ''),
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]
        );
    } else {
        $pdo = Database::pdo();
    }

    $read = static function (PDO $pdo, string $key): string {
        $statement = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key=:key LIMIT 1');
        $statement->execute([':key'=>$key]);
        return (string)($statement->fetchColumn() ?: '');
    };
    $legacy = $read($pdo, 'offer_mail_m365_client_secret');
    $encrypted = trim($read($pdo, 'offer_mail_m365_client_secret_encrypted'));
    if ($legacy === '') {
        fwrite(STDOUT, "Kein zu migrierender Klartextwert vorhanden.\n");
        exit(0);
    }

    $encodedRootKey = trim($read($pdo, 'customer_request_access_crypto_secret'));
    $rootKey = base64_decode($encodedRootKey, true);
    if (!is_string($rootKey) || strlen($rootKey) !== 32) {
        throw new RuntimeException('Der bestehende 32-Byte-Schlüssel customer_request_access_crypto_secret fehlt. Migration abgebrochen; es wird kein neuer Schlüssel erzeugt.');
    }
    $cryptoKey = hash('sha256', $rootKey.'|wenzel-m365-token-v1', true);
    $decrypt = static function (string $payload) use ($cryptoKey): string {
        if (!str_starts_with($payload, 'v1.')) { return ''; }
        $encoded = strtr(substr($payload, 3), '-_', '+/');
        $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
        $raw = base64_decode($encoded, true);
        if ($raw === false || strlen($raw) < 29) { return ''; }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $cryptoKey, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'wenzel-m365-token');
        return is_string($plain) ? $plain : '';
    };
    if ($encrypted !== '' && !hash_equals($legacy, $decrypt($encrypted))) {
        throw new RuntimeException('Klartext- und vorhandener verschlüsselter Wert stimmen nicht überein. Manuelle Klärung erforderlich; nichts wurde geändert.');
    }
    if (!$apply) {
        fwrite(STDOUT, "Migration ist erforderlich und kryptografisch vorbereitet. Keine Änderung (Dry-Run); mit --apply ausführen.\n");
        exit(0);
    }

    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($legacy, 'aes-256-gcm', $cryptoKey, OPENSSL_RAW_DATA, $iv, $tag, 'wenzel-m365-token');
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('Verschlüsselung fehlgeschlagen.');
    }
    $payload = 'v1.'.rtrim(strtr(base64_encode($iv.$tag.$cipher), '+/', '-_'), '=');
    if (!hash_equals($legacy, $decrypt($payload))) {
        throw new RuntimeException('Unmittelbare Entschlüsselungsprüfung fehlgeschlagen.');
    }

    $pdo->beginTransaction();
    try {
        $save = $pdo->prepare('INSERT INTO offer_settings (setting_key,setting_value,setting_type,label,description,is_active,created_at,updated_at) VALUES (:key,:value,"text","Microsoft 365 Client Secret (verschlüsselt)","AES-256-GCM-verschlüsselter Client Secret Value aus Microsoft Entra.",1,NOW(),NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),setting_type="text",is_active=1,updated_at=NOW()');
        $save->execute([':key'=>'offer_mail_m365_client_secret_encrypted', ':value'=>$payload]);
        $clear = $pdo->prepare('UPDATE offer_settings SET setting_value="",label="Microsoft 365 Client Secret (veraltet)",description="Klartextfeld nach erfolgreicher Verschlüsselung geleert.",updated_at=NOW() WHERE setting_key=:key');
        $clear->execute([':key'=>'offer_mail_m365_client_secret']);
        $stored = $read($pdo, 'offer_mail_m365_client_secret_encrypted');
        if (!hash_equals($legacy, $decrypt($stored)) || $read($pdo, 'offer_mail_m365_client_secret') !== '') {
            throw new RuntimeException('Datenbankprüfung vor Commit fehlgeschlagen.');
        }
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $exception;
    }
    fwrite(STDOUT, "M365-Client-Secret verschlüsselt gespeichert, verifiziert und Klartextfeld geleert.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration fehlgeschlagen: '.$exception->getMessage()."\n");
    exit(1);
}
