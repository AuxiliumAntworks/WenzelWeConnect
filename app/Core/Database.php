<?php
namespace App\Core;

use PDO;

final class Database
{
    private static ?PDO $pdo = null;

    /** Optional configuration reads retain their defaults when storage is unavailable. */
    public static function optionalPdo(): ?PDO
    {
        try { return self::pdo(); }
        catch (\Throwable) { return null; }
    }

    /** Bereits geöffnete gemeinsame Verbindung oder null; baut nie eine Verbindung auf. */
    public static function currentPdo(): ?PDO
    {
        return self::$pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host = Env::get('DB_HOST', 'localhost');
        $port = Env::get('DB_PORT', '3306');
        $db = Env::get('DB_DATABASE', 'wenzel_db');
        $user = Env::get('DB_USERNAME', 'wenzel_u');
        $pass = Env::get('DB_PASSWORD', '');

        $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
        self::$pdo = new AuditedPDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // MariaDB-NOW() und PHP müssen dieselbe lokale Geschäftszeit verwenden.
        // Ein numerischer Offset funktioniert auch auf Servern ohne geladene
        // MySQL-Zeitzonentabellen; Europe/Vienna berücksichtigt die aktuelle DST.
        try {
            $timezoneName = trim((string)Env::get('APP_TIMEZONE', 'Europe/Vienna')) ?: 'Europe/Vienna';
            $timezone = new \DateTimeZone($timezoneName);
            $offset = (new \DateTimeImmutable('now', $timezone))->format('P');
            self::$pdo->exec('SET SESSION time_zone = ' . self::$pdo->quote($offset));
        } catch (\Throwable) {
            // Verbindung bleibt nutzbar; PHP formatiert weiterhin in APP_TIMEZONE.
        }

        return self::$pdo;
    }
}
