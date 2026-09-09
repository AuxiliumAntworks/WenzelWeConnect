<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;

final class DashboardExchangeRateService
{
    public static function decimal(mixed $value): float {
        $raw = trim((string)$value);
        $raw = str_replace(',', '.', $raw);
        return is_numeric($raw) ? (float)$raw : 0.0;
    }

    public static function fetchUsd(string $sourceUrl): array {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 8,
                'header' => "User-Agent: WenzelKalkulation/1.0 (+https://weconnect.wenzel-logistics.com)\r\nAccept: application/xml,text/xml,*/*\r\nAccept-Language: de-AT,de;q=0.9\r\n",
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $xml = @file_get_contents($sourceUrl, false, $context);
        if (!is_string($xml) || trim($xml) === '') {
            throw new RuntimeException('EZB-Wechselkursdatei konnte nicht geladen werden.');
        }
        if (!preg_match('/<Cube[^>]+time=["\']([^"\']+)["\']/i', $xml, $dateMatch)) {
            throw new RuntimeException('EZB-Stichtag konnte nicht erkannt werden.');
        }
        if (!preg_match('/<Cube[^>]+currency=["\']USD["\'][^>]+rate=["\']([^"\']+)["\']/i', $xml, $rateMatch)) {
            throw new RuntimeException('USD-Kurs konnte in der EZB-Datei nicht erkannt werden.');
        }
        $eurToUsd = \App\Services\DashboardExchangeRateService::decimal($rateMatch[1]);
        if ($eurToUsd <= 0) {
            throw new RuntimeException('USD-Kurs aus der EZB-Datei ist ungültig.');
        }
        return [
            'date' => (string)$dateMatch[1],
            'eur_to_usd' => $eurToUsd,
            'usd_to_eur' => 1 / $eurToUsd,
        ];
    }

    public static function usd(PDO $pdo, bool $forceRefresh = false, ?callable $fetch = null): array {
        $fetch ??= [self::class, 'fetchUsd'];
        $sourceUrl = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
        $cacheKey = 'ecb_usd_eur_rate';
        $cacheTable = 'dashboard_fuel_price_cache';
        $now = time();
        $cached = null;

        \App\Services\DashboardReferenceCacheService::ensure($pdo);

        try {
            $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:k LIMIT 1');
            $stmt->execute([':k' => $cacheKey]);
            $cached = $stmt->fetch() ?: null;
        } catch (Throwable) { $cached = null; }

        if ($cached) {
            $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            if (!$forceRefresh && $fetchedTs > 0 && ($now - $fetchedTs) < 21600 && is_array($payload) && !empty($payload['rate'])) {
                return [
                    'rate' => $payload['rate'],
                    'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                    'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                    'is_stale' => false,
                    'error' => null,
                ];
            }
        }

        try {
            $rate = $fetch($sourceUrl);
            $payload = json_encode(['rate' => $rate], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key, source_url, fetched_at, status, error_message, payload_json, created_at, updated_at) VALUES (:k,:u,NOW(),'ok',NULL,:p,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url), fetched_at=VALUES(fetched_at), status='ok', error_message=NULL, payload_json=VALUES(payload_json), updated_at=NOW()");
            $stmt->execute([':k' => $cacheKey, ':u' => $sourceUrl, ':p' => $payload]);
            return [
                'rate' => $rate,
                'source_url' => $sourceUrl,
                'fetched_at' => date('Y-m-d H:i:s'),
                'is_stale' => false,
                'error' => null,
            ];
        } catch (Throwable $e) {
            if ($cached) {
                $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
                try {
                    $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error', error_message=:err, updated_at=NOW() WHERE cache_key=:k");
                    $stmt->execute([':err' => mb_substr($e->getMessage(), 0, 500), ':k' => $cacheKey]);
                } catch (Throwable) {}
                if (is_array($payload) && !empty($payload['rate'])) {
                    return [
                        'rate' => $payload['rate'],
                        'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                        'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                        'is_stale' => true,
                        'error' => $e->getMessage(),
                    ];
                }
            }
            return [
                'rate' => null,
                'source_url' => $sourceUrl,
                'fetched_at' => null,
                'is_stale' => true,
                'error' => $e->getMessage(),
            ];
        }
    }

    public static function fetchAll(string $sourceUrl): array {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 8,
                'header' => "User-Agent: WenzelKalkulation/1.0 (+https://weconnect.wenzel-logistics.com)\r\nAccept: application/xml,text/xml,*/*\r\nAccept-Language: de-AT,de;q=0.9\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $xml = @file_get_contents($sourceUrl, false, $context);
        if (!is_string($xml) || trim($xml) === '') {
            throw new RuntimeException('EZB-Wechselkursdatei konnte nicht geladen werden.');
        }
        if (!preg_match('/<Cube[^>]+time=["\']([^"\']+)["\']/i', $xml, $dateMatch)) {
            throw new RuntimeException('EZB-Stichtag konnte nicht erkannt werden.');
        }
        if (!preg_match_all('/<Cube[^>]+currency=["\']([A-Z]{3})["\'][^>]+rate=["\']([^"\']+)["\']/i', $xml, $matches, PREG_SET_ORDER)) {
            throw new RuntimeException('Wechselkurse konnten in der EZB-Datei nicht erkannt werden.');
        }
        $rates = ['EUR' => 1.0];
        foreach ($matches as $match) {
            $code = strtoupper(trim((string)($match[1] ?? '')));
            $rate = \App\Services\DashboardExchangeRateService::decimal($match[2] ?? 0);
            if ($code !== '' && $rate > 0) { $rates[$code] = $rate; }
        }
        ksort($rates, SORT_STRING);
        return ['date' => (string)$dateMatch[1], 'base' => 'EUR', 'rates' => $rates];
    }

    public static function load(PDO $pdo, bool $forceRefresh = false, ?callable $fetch = null): array {
        $fetch ??= [self::class, 'fetchAll'];
        $sourceUrl = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
        $cacheKey = 'ecb_all_exchange_rates';
        $cached = null;
        \App\Services\DashboardReferenceCacheService::ensure($pdo);
        try {
            $stmt = $pdo->prepare('SELECT * FROM dashboard_fuel_price_cache WHERE cache_key=:cache_key LIMIT 1');
            $stmt->execute([':cache_key' => $cacheKey]);
            $cached = $stmt->fetch() ?: null;
        } catch (Throwable) { $cached = null; }

        if ($cached) {
            $fetchedTs = strtotime((string)($cached['fetched_at'] ?? '')) ?: 0;
            $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
            if (!$forceRefresh && $fetchedTs > 0 && (time() - $fetchedTs) < 21600 && is_array($payload) && !empty($payload['rates'])) {
                return ['data'=>$payload, 'source_url'=>(string)($cached['source_url'] ?? $sourceUrl), 'fetched_at'=>(string)($cached['fetched_at'] ?? ''), 'is_stale'=>false, 'error'=>''];
            }
        }

        try {
            $data = $fetch($sourceUrl);
            $payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key,source_url,fetched_at,status,error_message,payload_json,created_at,updated_at) VALUES (:cache_key,:source_url,NOW(),'ok',NULL,:payload,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url),fetched_at=VALUES(fetched_at),status='ok',error_message=NULL,payload_json=VALUES(payload_json),updated_at=NOW()");
            $stmt->execute([':cache_key'=>$cacheKey, ':source_url'=>$sourceUrl, ':payload'=>$payload]);
            return ['data'=>$data, 'source_url'=>$sourceUrl, 'fetched_at'=>date('Y-m-d H:i:s'), 'is_stale'=>false, 'error'=>''];
        } catch (Throwable $e) {
            if ($cached) {
                $payload = json_decode((string)($cached['payload_json'] ?? ''), true);
                try {
                    $stmt = $pdo->prepare("UPDATE dashboard_fuel_price_cache SET status='error',error_message=:error_message,updated_at=NOW() WHERE cache_key=:cache_key");
                    $stmt->execute([':error_message'=>mb_substr($e->getMessage(), 0, 500), ':cache_key'=>$cacheKey]);
                } catch (Throwable) {}
                if (is_array($payload) && !empty($payload['rates'])) {
                    return ['data'=>$payload, 'source_url'=>(string)($cached['source_url'] ?? $sourceUrl), 'fetched_at'=>(string)($cached['fetched_at'] ?? ''), 'is_stale'=>true, 'error'=>$e->getMessage()];
                }
            }
            return ['data'=>[], 'source_url'=>$sourceUrl, 'fetched_at'=>'', 'is_stale'=>true, 'error'=>$e->getMessage()];
        }
    }
}
