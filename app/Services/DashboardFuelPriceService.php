<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;

final class DashboardFuelPriceService
{
    public static function parseNumber(string $value): float {
        $normalized = str_replace([' ', "\xc2\xa0"], '', trim($value));
        $normalized = str_replace('.', '', $normalized);
        $normalized = str_replace(',', '.', $normalized);
        return is_numeric($normalized) ? (float)$normalized : 0.0;
    }

    public static function fetch(string $sourceUrl): array {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 8,
                'header' => "User-Agent: WenzelKalkulation/1.0 (+https://weconnect.wenzel-logistics.com)\r\nAccept: text/html,application/xhtml+xml\r\nAccept-Language: de-AT,de;q=0.9\r\n",
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $html = @file_get_contents($sourceUrl, false, $context);
        if (!is_string($html) || trim($html) === '') {
            throw new RuntimeException('BMWET-Seite konnte nicht geladen werden.');
        }
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $pos = mb_stripos($text, 'Treibstoffpreise aktuell');
        if ($pos === false) { $pos = mb_stripos($text, 'Treibstoffpreise'); }
        $section = $pos !== false ? mb_substr($text, $pos, 12000) : $text;

        $pattern = '/(\d{2}\.\d{2}\.\d{4})\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)\s+([0-9]+(?:,[0-9]+)?)/u';
        if (!preg_match_all($pattern, $section, $matches, PREG_SET_ORDER)) {
            throw new RuntimeException('BMWET-Treibstoffpreistabelle konnte nicht erkannt werden.');
        }

        $rows = [];
        foreach ($matches as $match) {
            $rows[] = [
                'date' => $match[1],
                'diesel' => \App\Services\DashboardFuelPriceService::parseNumber($match[2]),
                'eurosuper' => \App\Services\DashboardFuelPriceService::parseNumber($match[3]),
                'super_plus' => \App\Services\DashboardFuelPriceService::parseNumber($match[4]),
                'heating_oil_2000' => \App\Services\DashboardFuelPriceService::parseNumber($match[5]),
                'heating_oil_station' => \App\Services\DashboardFuelPriceService::parseNumber($match[6]),
            ];
            if (count($rows) >= 14) { break; }
        }
        if (!$rows) {
            throw new RuntimeException('Keine Treibstoffpreise auf der BMWET-Seite gefunden.');
        }
        return $rows;
    }

    public static function load(PDO $pdo, bool $forceRefresh = false, ?callable $fetch = null): array {
        $fetch ??= [self::class, 'fetch'];
        $sourceUrl = 'https://www.bmwet.gv.at/Themen/Energie/kosten.html';
        $cacheKey = 'bmwet_treibstoffpreise';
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
            if (!$forceRefresh && $fetchedTs > 0 && ($now - $fetchedTs) < 3600 && is_array($payload) && !empty($payload['rows'])) {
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
            $rows = $fetch($sourceUrl);
            $payload = json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $stmt = $pdo->prepare("INSERT INTO dashboard_fuel_price_cache (cache_key, source_url, fetched_at, status, error_message, payload_json, created_at, updated_at) VALUES (:k,:u,NOW(),'ok',NULL,:p,NOW(),NOW()) ON DUPLICATE KEY UPDATE source_url=VALUES(source_url), fetched_at=VALUES(fetched_at), status='ok', error_message=NULL, payload_json=VALUES(payload_json), updated_at=NOW()");
            $stmt->execute([':k' => $cacheKey, ':u' => $sourceUrl, ':p' => $payload]);
            return [
                'rows' => $rows,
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
                if (is_array($payload) && !empty($payload['rows'])) {
                    return [
                        'rows' => $payload['rows'],
                        'source_url' => (string)($cached['source_url'] ?? $sourceUrl),
                        'fetched_at' => (string)($cached['fetched_at'] ?? ''),
                        'is_stale' => true,
                        'error' => $e->getMessage(),
                    ];
                }
            }
            return [
                'rows' => [],
                'source_url' => $sourceUrl,
                'fetched_at' => null,
                'is_stale' => true,
                'error' => $e->getMessage(),
            ];
        }
    }
}
