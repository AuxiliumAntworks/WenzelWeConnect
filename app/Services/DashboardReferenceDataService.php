<?php

namespace App\Services;

use PDO;
use RuntimeException;
use Throwable;

final class DashboardReferenceDataService
{
    private const CACHE_TABLE = 'dashboard_fuel_price_cache';
    private const FUEL_SOURCE_URL = 'https://www.bmwet.gv.at/Themen/Energie/kosten.html';
    private const ECB_SOURCE_URL = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    private const USER_AGENT = 'WenzelKalkulation/1.0 (+https://weconnect.wenzel-logistics.com)';

    public static function ensureCacheTable(PDO $pdo): void
    {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS `".self::CACHE_TABLE."` (
              `cache_key` varchar(80) NOT NULL,
              `source_url` varchar(500) NOT NULL,
              `fetched_at` datetime DEFAULT NULL,
              `status` varchar(20) NOT NULL DEFAULT 'ok',
              `error_message` text DEFAULT NULL,
              `payload_json` longtext NOT NULL,
              `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`cache_key`),
              KEY `idx_dashboard_fuel_price_fetched_at` (`fetched_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (Throwable $e) {
            error_log('Dashboard reference cache table ensure failed: '.$e->getMessage());
        }
    }

    /** @return array{rows:array<int,array<string,mixed>>,source_url:string,fetched_at:?string,is_stale:bool,error:?string} */
    public static function fuelPrices(PDO $pdo, bool $forceRefresh = false): array
    {
        self::ensureCacheTable($pdo);
        $sourceUrl = self::FUEL_SOURCE_URL;
        $cacheKey = 'bmwet_treibstoffpreise';
        $cached = self::cacheRow($pdo, $cacheKey);

        if ($cached) {
            $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            if (!$forceRefresh && $fetchedTs > 0 && (time() - $fetchedTs) < 3600 && is_array($payload) && !empty($payload['rows']) && self::fuelRowsCoverTwoYears((array)$payload['rows'])) {
                return [
                    'rows' => $payload['rows'],
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => false,
                    'error' => null,
                ];
            }
        }

        try {
            $rows = self::fetchBmwetFuelPrices($sourceUrl);
            self::writeCache($pdo, $cacheKey, $sourceUrl, ['rows' => $rows]);
            return [
                'rows' => $rows,
                'source_url' => $sourceUrl,
                'fetched_at' => date('Y-m-d H:i:s'),
                'is_stale' => false,
                'error' => null,
            ];
        } catch (Throwable $e) {
            self::markCacheError($pdo, $cacheKey, $e->getMessage());
            $payload = $cached ? json_decode((string)($cached['payload_json'] ?? ''), true) : null;
            if (is_array($payload) && !empty($payload['rows'])) {
                return [
                    'rows' => $payload['rows'],
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => true,
                    'error' => $e->getMessage(),
                ];
            }
            return ['rows' => [], 'source_url' => $sourceUrl, 'fetched_at' => null, 'is_stale' => true, 'error' => $e->getMessage()];
        }
    }

    /** @return array{data:array<string,mixed>,source_url:string,fetched_at:string,is_stale:bool,error:string} */
    public static function exchangeRates(PDO $pdo, bool $forceRefresh = false): array
    {
        self::ensureCacheTable($pdo);
        $sourceUrl = self::ECB_SOURCE_URL;
        $cacheKey = 'ecb_all_exchange_rates';
        $cached = self::cacheRow($pdo, $cacheKey);

        if ($cached) {
            $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            if (!$forceRefresh && $fetchedTs > 0 && (time() - $fetchedTs) < 21600 && is_array($payload) && !empty($payload['rates'])) {
                return ['data' => $payload, 'source_url' => (string)($cached['source_url'] ?? $sourceUrl), 'fetched_at' => (string)($cached['fetched_at'] ?? ''), 'is_stale' => false, 'error' => ''];
            }
        }

        try {
            $data = self::fetchEcbExchangeRates($sourceUrl);
            self::writeCache($pdo, $cacheKey, $sourceUrl, $data);
            return ['data' => $data, 'source_url' => $sourceUrl, 'fetched_at' => date('Y-m-d H:i:s'), 'is_stale' => false, 'error' => ''];
        } catch (Throwable $e) {
            self::markCacheError($pdo, $cacheKey, $e->getMessage());
            $payload = $cached ? json_decode((string)($cached['payload_json'] ?? ''), true) : null;
            if (is_array($payload) && !empty($payload['rates'])) {
                return ['data' => $payload, 'source_url' => (string)($cached['source_url'] ?? $sourceUrl), 'fetched_at' => (string)($cached['fetched_at'] ?? ''), 'is_stale' => true, 'error' => $e->getMessage()];
            }
            return ['data' => [], 'source_url' => $sourceUrl, 'fetched_at' => '', 'is_stale' => true, 'error' => $e->getMessage()];
        }
    }

    public static function formatFuelPrice(mixed $value): string
    {
        $number = is_numeric($value) ? (float)$value : self::parseBmwetFuelPriceNumber((string)$value);
        return number_format($number, 3, ',', '.').' €';
    }

    public static function formatExchangeRate(mixed $value, int $decimals = 4): string
    {
        $number = is_numeric($value) ? (float)$value : self::parseEcbDecimal($value);
        if ($number <= 0) {
            return '--';
        }
        return number_format($number, $decimals, ',', '.');
    }

    private static function parseBmwetFuelPriceNumber(string $value): float
    {
        $normalized = str_replace([' ', "\xc2\xa0"], '', trim($value));
        $normalized = str_replace('.', '', $normalized);
        $normalized = str_replace(',', '.', $normalized);
        return is_numeric($normalized) ? (float)$normalized : 0.0;
    }

    private static function parseEcbDecimal(mixed $value): float
    {
        $raw = str_replace(',', '.', trim((string)$value));
        return is_numeric($raw) ? (float)$raw : 0.0;
    }

    /** @param array<int,mixed> $rows */
    private static function fuelRowsCoverTwoYears(array $rows): bool
    {
        $cutoff = strtotime('-2 years');
        if ($cutoff === false) {
            return true;
        }

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $date = \DateTimeImmutable::createFromFormat('d.m.Y', (string)($row['date'] ?? ''));
            if ($date instanceof \DateTimeImmutable && $date->getTimestamp() <= $cutoff) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int,array<string,mixed>> */
    private static function fetchBmwetFuelPrices(string $sourceUrl): array
    {
        $html = self::httpGet($sourceUrl, 'text/html,application/xhtml+xml');
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $pos = mb_stripos($text, 'Treibstoffpreise aktuell');
        if ($pos === false) {
            $pos = mb_stripos($text, 'Treibstoffpreise');
        }
        $section = $pos !== false ? mb_substr($text, $pos, 80000) : $text;

        $pattern = '/(\d{2}\.\d{2}\.\d{4})\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)/u';
        if (!preg_match_all($pattern, $section, $matches, PREG_SET_ORDER)) {
            throw new RuntimeException('BMWET-Treibstoffpreistabelle konnte nicht erkannt werden.');
        }

        $rows = [];
        foreach ($matches as $match) {
            $rows[] = [
                'date' => $match[1],
                'diesel' => self::parseBmwetFuelPriceNumber($match[2]),
                'eurosuper' => self::parseBmwetFuelPriceNumber($match[3]),
                'super_plus' => self::parseBmwetFuelPriceNumber($match[4]),
                'heating_oil_2000' => self::parseBmwetFuelPriceNumber($match[5]),
                'heating_oil_station' => self::parseBmwetFuelPriceNumber($match[6]),
            ];
        }
        if (!$rows) {
            throw new RuntimeException('Keine Treibstoffpreise auf der BMWET-Seite gefunden.');
        }
        return $rows;
    }

    /** @return array{date:string,base:string,rates:array<string,float>} */
    private static function fetchEcbExchangeRates(string $sourceUrl): array
    {
        $xml = self::httpGet($sourceUrl, 'application/xml,text/xml,*/*');
        if (!preg_match('/<Cube[^>]+time=["\']([^"\']+)["\']/i', $xml, $dateMatch)) {
            throw new RuntimeException('EZB-Stichtag konnte nicht erkannt werden.');
        }
        if (!preg_match_all('/<Cube[^>]+currency=["\']([A-Z]{3})["\'][^>]+rate=["\']([^"\']+)["\']/i', $xml, $matches, PREG_SET_ORDER)) {
            throw new RuntimeException('Wechselkurse konnten in der EZB-Datei nicht erkannt werden.');
        }

        $rates = ['EUR' => 1.0];
        foreach ($matches as $match) {
            $code = strtoupper(trim((string)($match[1] ?? '')));
            $rate = self::parseEcbDecimal($match[2] ?? 0);
            if ($code !== '' && $rate > 0) {
                $rates[$code] = $rate;
            }
        }
        ksort($rates, SORT_STRING);
        return ['date' => (string)$dateMatch[1], 'base' => 'EUR', 'rates' => $rates];
    }

    private static function httpGet(string $url, string $accept): string
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 8,
                'header' => "User-Agent: ".self::USER_AGENT."\r\nAccept: ".$accept."\r\nAccept-Language: de-AT,de;q=0.9\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $context);
        if (!is_string($body) || trim($body) === '') {
            throw new RuntimeException('Externe Referenzquelle konnte nicht geladen werden.');
        }
        return $body;
    }

    /** @return array<string,mixed>|null */
    private static function cacheRow(PDO $pdo, string $cacheKey): ?array
    {
        try {
            $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:cache_key LIMIT 1');
            $stmt->execute([':cache_key' => $cacheKey]);
            $row = $stmt->fetch();
            return is_array($row) ? $row : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param array<string,mixed> $payload */
    private static function writeCache(PDO $pdo, string $cacheKey, string $sourceUrl, array $payload): void
    {
        $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key,source_url,fetched_at,status,error_message,payload_json,created_at,updated_at) VALUES (:cache_key,:source_url,NOW(),'ok',NULL,:payload,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url),fetched_at=VALUES(fetched_at),status='ok',error_message=NULL,payload_json=VALUES(payload_json),updated_at=NOW()");
        $stmt->execute([
            ':cache_key' => $cacheKey,
            ':source_url' => $sourceUrl,
            ':payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    private static function markCacheError(PDO $pdo, string $cacheKey, string $message): void
    {
        try {
            $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error',error_message=:error_message,updated_at=NOW() WHERE cache_key=:cache_key");
            $stmt->execute([':error_message' => mb_substr($message, 0, 500), ':cache_key' => $cacheKey]);
        } catch (Throwable) {
        }
    }
}
