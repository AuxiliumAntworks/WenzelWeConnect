<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use DateTimeInterface;
use DateTimeImmutable;
use App\Core\DatabaseSchema;

final class OfferNumberService
{
    public static function preview(PDO $pdo, string $format = '', ?int $next = null, ?DateTimeInterface $date = null, ?string $prefixOverride = null): string {
        $date = AnnualNumberSequence::date($date);
        $defaultPrefix = trim((string)OfferSettingStore::get($pdo, 'offer_number_prefix', 'AN'));
        $prefix = trim((string)($prefixOverride ?? $defaultPrefix));
        if ($format === '') {
            $format = (string)OfferSettingStore::get($pdo, 'offer_number_format', 'AN{yy}-{number:5}');
        }
        if ($prefixOverride !== null && !str_contains($format, '{prefix}') && $defaultPrefix !== '' && str_starts_with($format, $defaultPrefix)) {
            $format = $prefix.substr($format, strlen($defaultPrefix));
        } elseif ($prefixOverride !== null && !str_contains($format, '{prefix}')) {
            $format = preg_replace('/^[A-Za-z]+/', $prefix, $format, 1) ?? $format;
        }
        if ($next === null) {
            $next = AnnualNumberSequence::next($pdo, null, 'offers', max(1, (int)OfferSettingStore::get($pdo, 'offer_number_next', '1')), $date);
        }
        $defaultDigits = max(1, min(10, (int)OfferSettingStore::get($pdo, 'offer_number_digits', '5')));

        // v210: zentrale, robuste Parser-Logik für Nummernkreis-Variablen.
        // Wichtig: {number:5} muss VOR der allgemeinen Bereinigung ersetzt werden,
        // sonst wird daraus z.B. AN26--number-5.
        $out = (string)$format;
        $out = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
            $digits = max(1, min(10, (int)$m[1]));
            return str_pad((string)$next, $digits, '0', STR_PAD_LEFT);
        }, $out) ?? $out;

        $number = str_pad((string)$next, $defaultDigits, '0', STR_PAD_LEFT);
        $replacements = [
            '{prefix}' => $prefix,
            '{yyyy}' => $date->format('Y'),
            '{yy}' => $date->format('y'),
            '{yymm}' => $date->format('ym'),
            '{mm}' => $date->format('m'),
            '{number}' => $number,
        ];
        $out = strtr($out, $replacements);

        // Abwärtskompatibilität für alte Formate ohne geschweifte Klammern.
        // Reihenfolge lang vor kurz, damit yyyy/yymm nicht teilweise durch yy ersetzt wird.
        $out = str_replace(['yymm','yyyy','yy','mm'], [$date->format('ym'),$date->format('Y'),$date->format('y'),$date->format('m')], $out);

        // Falls noch unbekannte {variablen} enthalten sind, klar entfernen statt kaputte Fragmente zu erzeugen.
        $out = preg_replace('/\{[^}]+\}/', '', $out) ?? $out;
        $out = preg_replace('/[^A-Za-z0-9_.\-\/]+/', '-', trim((string)$out)) ?? '';
        $out = preg_replace('/-+/', '-', $out) ?? $out;
        return trim((string)$out, '-_.') ?: ($prefix . '-' . $number);
    }

    public static function build(PDO $pdo): string {
        $legacyUseYear = OfferSettingStore::get($pdo, 'offer_number_year', '') === '1';
        $format = OfferSettingStore::get($pdo, 'offer_number_format', '');
        if ($format === '') {
            $format = OfferSettingStore::get($pdo, 'offer_number_prefix', 'ANG') . '-' . ($legacyUseYear ? '{yyyy}-' : '') . '{number}';
        }
        return \App\Services\OfferNumberService::preview($pdo, $format);
    }

    public static function ensureDefaults(PDO $pdo): void {
        if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) { return; }
        $defaults = [
            ['offer_number_prefix', 'AN', 'text', 'Angebotsnummer Präfix', 'Präfix für Angebotsnummern.'],
            ['offer_number_format', 'AN{yy}-{number:5}', 'text', 'Format der Angebotsnummer', 'Variablen: {yy}, {yyyy}, {yymm}, {mm}, {number}, {number:5}.'],
            ['offer_number_digits', '5', 'number', 'Stellen der laufenden Nummer', 'Anzahl Stellen für {number}.'],
            ['offer_number_next', '1', 'number', 'Nächste Angebotsnummer', 'Nächste laufende Nummer.'],
        ];
        foreach ($defaults as [$k,$v,$t,$l,$d]) {
            \App\Services\OfferSettingStore::ensure($pdo, $k, $v, $t, $l, $d);
        }
    }

    public static function format(PDO $pdo, string $format, int $next, ?DateTimeInterface $date = null, ?string $prefixOverride = null): string {
        // Unterstützt zusätzlich {number:4}, {number:5}, usw.
        $digits = max(1, min(10, (int)OfferSettingStore::get($pdo, 'offer_number_digits', '5')));
        $format = preg_replace_callback('/\{number:(\d+)\}/', static function(array $m) use ($next): string {
            $d = max(1, min(10, (int)$m[1]));
            return str_pad((string)$next, $d, '0', STR_PAD_LEFT);
        }, $format) ?? $format;
        return \App\Services\OfferNumberService::preview($pdo, $format, $next, $date, $prefixOverride);
    }

    public static function reserve(PDO $pdo, ?string $companyPrefix = null, ?int $tenantId = null, ?DateTimeInterface $date = null): string {
        if ($tenantId !== null) { return \App\Tenancy\TenantNumberService::reserve($pdo, $tenantId, 'offers', $date); }
        \App\Services\OfferNumberService::ensureDefaults($pdo);
        if (!DatabaseSchema::tableExists($pdo, 'offer_settings')) {
            // Sicherheitsfallback, falls die Einstellungen noch nicht migriert sind.
            $fallbackPrefix = trim((string)($companyPrefix ?? 'AN')) ?: 'AN';
            return preg_replace('/[^A-Za-z0-9_-]+/', '', $fallbackPrefix).date('y').'-'.date('His');
        }

        $startedTransaction = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }
        if (!$startedTransaction) { $pdo->exec('SAVEPOINT annual_offer_number'); }
        try {
            $rowStmt = $pdo->prepare('SELECT setting_value FROM offer_settings WHERE setting_key="offer_number_next" LIMIT 1 FOR UPDATE');
            $rowStmt->execute();
            $rawNext = $rowStmt->fetchColumn();
            if ($rawNext === false || $rawNext === null || (string)$rawNext === '') {
                $next = 1;
                $pdo->prepare('INSERT INTO offer_settings (setting_key, setting_value, setting_type, label, description, is_active, created_at, updated_at) VALUES ("offer_number_next", "1", "number", "Nächste Angebotsnummer", "Nächste laufende Nummer.", 1, NOW(), NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_at=NOW()')->execute();
            } else {
                $next = max(1, (int)$rawNext);
            }

            $format = OfferSettingStore::get($pdo, 'offer_number_format', 'AN{yy}-{number:5}');
            $date = AnnualNumberSequence::date($date);
            if (AnnualNumberSequence::enabled($pdo)) AnnualNumberSequence::assertFormat('offers', $format, true);
            $next = AnnualNumberSequence::next($pdo, null, 'offers', $next, $date, true);
            AnnualNumberSequence::save($pdo, null, 'offers', $next, $date);
            $candidate = '';
            $existsStmt = $pdo->prepare('SELECT COUNT(*) FROM offers WHERE offer_number=:offer_number');
            do {
                $candidate = \App\Services\OfferNumberService::format($pdo, $format, $next, $date, $companyPrefix);
                $existsStmt->execute([':offer_number'=>$candidate]);
                $exists = (int)$existsStmt->fetchColumn() > 0;
                if ($exists) { $next++; }
            } while ($exists);

            $pdo->prepare('UPDATE offer_settings SET setting_value=:next_value, updated_at=NOW() WHERE setting_key="offer_number_next"')->execute([':next_value'=>(string)($next + 1)]);
            AnnualNumberSequence::save($pdo, null, 'offers', $next + 1, $date);
            if ($startedTransaction) { $pdo->commit(); } else { $pdo->exec('RELEASE SAVEPOINT annual_offer_number'); }
            return $candidate;
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            elseif (!$startedTransaction && $pdo->inTransaction()) { $pdo->exec('ROLLBACK TO SAVEPOINT annual_offer_number'); }
            throw $e;
        }
    }
}
