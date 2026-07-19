<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Dieses Script ist nur fuer die CLI gedacht.\n");
}

$root = dirname(__DIR__);
require $root.'/app/bootstrap.php';

use App\Auth\TotpSecretCrypto;
use App\Core\Database;
use App\Core\Env;

Env::load($root.'/.env');
$apply = in_array('--apply', $argv, true);
$backupConfirmed = in_array('--backup-confirmed', $argv, true);
$remote = in_array('--remote', $argv, true);

try {
    if ($apply && !$backupConfirmed) {
        throw new RuntimeException('Schreibmodus erfordert --backup-confirmed. Vorher ein geprüftes DB-Backup und den Rollback-Verantwortlichen bestätigen.');
    }

    // Validiert die Schlüsselkonfiguration, ohne Schlüsselmaterial auszugeben.
    $keyMaterial = TotpSecretCrypto::configuredKeyMaterial();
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

    $scan = static function (PDO $pdo, bool $forUpdate = false): array {
        $sql = 'SELECT id,two_factor_secret_encrypted FROM users WHERE two_factor_secret_encrypted IS NOT NULL AND two_factor_secret_encrypted<>"" ORDER BY id';
        if ($forUpdate) { $sql .= ' FOR UPDATE'; }
        return $pdo->query($sql)->fetchAll();
    };
    $classify = static function (array $rows) use ($keyMaterial): array {
        $plain = 0;
        $encrypted = 0;
        foreach ($rows as $row) {
            $stored = trim((string)($row['two_factor_secret_encrypted'] ?? ''));
            if (TotpSecretCrypto::isEncrypted($stored)) {
                TotpSecretCrypto::decrypt($stored, $keyMaterial);
                $encrypted++;
            } else {
                $plain++;
            }
        }
        return ['plain'=>$plain, 'encrypted'=>$encrypted];
    };

    $before = $classify($scan($pdo));
    fwrite(STDOUT, 'Bestandsprüfung: '.$before['plain'].' Klartextwert(e), '.$before['encrypted']." gültig verschlüsselte(r) Wert(e).\n");
    if (!$apply) {
        fwrite(STDOUT, "Keine Änderung (Dry-Run). Anwendung: --apply --backup-confirmed, optional mit --remote.\n");
        exit(0);
    }
    if ($before['plain'] === 0) {
        fwrite(STDOUT, "Keine Migration erforderlich.\n");
        exit(0);
    }

    $pdo->beginTransaction();
    try {
        $rows = $scan($pdo, true);
        $update = $pdo->prepare('UPDATE users SET two_factor_secret_encrypted=:encrypted WHERE id=:id AND two_factor_secret_encrypted=:previous');
        $migrated = 0;
        foreach ($rows as $row) {
            $previous = trim((string)($row['two_factor_secret_encrypted'] ?? ''));
            if (TotpSecretCrypto::isEncrypted($previous)) { continue; }
            $encrypted = TotpSecretCrypto::encrypt($previous, $keyMaterial);
            if (!hash_equals($previous, TotpSecretCrypto::decrypt($encrypted, $keyMaterial))) {
                throw new RuntimeException('Kryptografische Prüfung vor dem Speichern fehlgeschlagen.');
            }
            $update->execute([':encrypted'=>$encrypted, ':id'=>(int)$row['id'], ':previous'=>$previous]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Ein TOTP-Datensatz wurde parallel verändert; gesamte Migration wird zurückgerollt.');
            }
            $migrated++;
        }

        $after = $classify($scan($pdo));
        if ($after['plain'] !== 0 || $after['encrypted'] !== $before['plain'] + $before['encrypted']) {
            throw new RuntimeException('Vollständigkeitsprüfung vor Commit fehlgeschlagen; gesamte Migration wird zurückgerollt.');
        }
        $pdo->commit();
        fwrite(STDOUT, $migrated." TOTP-Secret(s) verschlüsselt, vollständig verifiziert und committed.\n");
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $exception;
    }
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration fehlgeschlagen: '.$exception->getMessage()."\n");
    exit(1);
}
