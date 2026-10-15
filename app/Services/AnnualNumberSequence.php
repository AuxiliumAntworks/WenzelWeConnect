<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;

/** Annual counters supplement the existing locked counter stores; customers never use them. */
final class AnnualNumberSequence
{
    public static function date(?DateTimeInterface $date = null): DateTimeImmutable
    {
        $zone = new DateTimeZone('Europe/Vienna');
        return $date === null ? new DateTimeImmutable('now', $zone) : DateTimeImmutable::createFromInterface($date)->setTimezone($zone);
    }

    public static function enabled(PDO $pdo): bool
    {
        return DatabaseSchema::cachedTableExists($pdo, 'number_range_years');
    }

    public static function annual(string $kind): bool
    {
        return in_array($kind, ['offers', 'cooperations'], true);
    }

    public static function scope(?int $tenant): string
    {
        if ($tenant !== null && $tenant < 1) throw new InvalidArgumentException('Ungültiger Nummernkreismandant.');
        // The explicit legacy store remains separate until the existing tenant rollout is authorized.
        return $tenant === null ? 'legacy' : 'tenant:'.$tenant;
    }

    public static function assertFormat(string $kind, string $format, bool $legacyOffer = false): void
    {
        if (!self::annual($kind)) return;
        $hasYear = preg_match('/\{(?:yyyy|yy|yymm)\}/', $format) === 1;
        if (!$hasYear && $legacyOffer) $hasYear = str_contains(preg_replace('/\{[^}]*\}/', '', $format) ?? '', 'yy');
        if (!$hasYear) throw new InvalidArgumentException('Angebote und Kooperationsvereinbarungen benötigen für den jährlichen Neustart eine Jahresvariable ({yy}, {yyyy} oder {yymm}).');
    }

    /** Caller holds the existing counter lock for writes. A preview performs SELECT only. */
    public static function next(PDO $pdo, ?int $tenant, string $kind, int $flatNext, DateTimeInterface $date, bool $lock = false): int
    {
        if (!self::annual($kind) || !self::enabled($pdo)) return $flatNext;
        if ($lock && !$pdo->inTransaction()) throw new LogicException('Jahreszähler benötigt die Vergabetransaktion.');
        $statement = $pdo->prepare('SELECT number_year,next_value FROM number_range_years WHERE scope_key=? AND kind=? ORDER BY number_year DESC LIMIT 1'.($lock ? ' FOR UPDATE' : ''));
        $statement->execute([self::scope($tenant), $kind]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $year = (int)self::date($date)->format('Y');
        if (!$row) return $flatNext; // New range; migration seeds existing, possibly idle ranges.
        if ((int)$row['number_year'] > $year) throw new RuntimeException('Die Geschäftszeit liegt vor dem bereits verwendeten Nummernkreisjahr. Bitte die Systemzeit prüfen.');
        return (int)$row['number_year'] < $year ? 1 : max($flatNext, (int)$row['next_value']);
    }

    /** Persist with the legacy/tenant mirror in the same transaction. Never overwrites an older year. */
    public static function save(PDO $pdo, ?int $tenant, string $kind, int $next, DateTimeInterface $date): void
    {
        if (!self::annual($kind) || !self::enabled($pdo)) return;
        if (!$pdo->inTransaction()) throw new LogicException('Jahreszähler benötigt die Vergabetransaktion.');
        if ($next < 1 || $next > 999999999999) throw new RuntimeException('Nummernzähler außerhalb des zulässigen Bereichs.');
        $statement = $pdo->prepare('INSERT INTO number_range_years(scope_key,kind,number_year,initial_value,next_value) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE next_value=GREATEST(next_value,VALUES(next_value)),updated_at=CURRENT_TIMESTAMP(6)');
        $statement->execute([self::scope($tenant), $kind, (int)self::date($date)->format('Y'), $next, $next]);
    }
}
