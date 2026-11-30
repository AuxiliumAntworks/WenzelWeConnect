<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

final class OfferServiceCatalogService
{
    public static function sectorCodesFromDb(PDO $pdo, $raw): array {
        if (is_array($raw)) { $list = $raw; }
        else {
            $decoded = json_decode((string)$raw, true);
            if (is_array($decoded)) { $list = $decoded; }
            else { $list = preg_split('/[,;\s]+/u', (string)$raw) ?: []; }
        }
        $valid = [];
        foreach (\App\Services\OfferBlockSectorService::options($pdo) as $sector) { $valid[(string)$sector['code']] = true; }
        $out = [];
        foreach ($list as $code) {
            $code = trim((string)$code);
            if ($code !== '' && isset($valid[$code])) { $out[$code] = $code; }
        }
        return array_values($out);
    }

    public static function sectorLabel(PDO $pdo, $raw): string {
        $codes = self::sectorCodesFromDb($pdo, $raw);
        if (!$codes) { return 'Alle Sparten'; }
        return \App\Services\OfferBlockSectorService::namesForCodes($pdo, $codes);
    }

    public static function categoryCodeFromName(string $name): string {
        $name = trim($name);
        if ($name === '') { return ''; }
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'ae','Ö'=>'oe','Ü'=>'ue','ß'=>'ss'];
        $code = strtr($name, $map);
        $code = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $code) ?: '');
        $code = trim($code, '_');
        return substr($code !== '' ? $code : 'service_category', 0, 80);
    }

    public static function categoriesSchemaEnsure(): void {
        try {
            $pdo = Database::pdo();
            // Fehlerkorrektur 12.11.2026: keine DDL (implizites COMMIT) innerhalb einer laufenden Transaktion.
            if ($pdo->inTransaction()) { return; }
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_service_categories')) {
                $pdo->exec("CREATE TABLE offer_service_categories (
                    code VARCHAR(80) NOT NULL PRIMARY KEY,
                    name VARCHAR(160) NOT NULL,
                    description TEXT NULL,
                    sort_order INT NOT NULL DEFAULT 100,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME NULL,
                    updated_at DATETIME NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            }
            foreach ([
                ['piece_goods','Stückgut','Stückgut-Leistungen für Frachtkostentabellen',10],
                ['ltl','Teilladung','Less-than-truckload / Teilladung',20],
                ['ftl','Komplettladung','Full-truckload / Komplettladung',30],
                ['warehouse','Lager','Lager-, Umschlag- und Kommissionierleistungen',40],
            ] as $d) {
                $check = $pdo->prepare('SELECT 1 FROM offer_service_categories WHERE code=:code LIMIT 1');
                $check->execute([':code'=>$d[0]]);
                if (!$check->fetchColumn()) {
                    $ins = $pdo->prepare('INSERT INTO offer_service_categories (code, name, description, sort_order, is_active, created_at, updated_at) VALUES (:code,:name,:description,:sort_order,1,NOW(),NOW())');
                    $ins->execute([':code'=>$d[0], ':name'=>$d[1], ':description'=>$d[2], ':sort_order'=>$d[3]]);
                }
            }
        } catch (Throwable $e) {
            error_log('offer service categories schema ensure failed: '.$e->getMessage());
        }
    }

    public static function categoryOptions(bool $activeOnly = true): array {
        static $cache = [];
        $cacheKey = $activeOnly ? 'active' : 'all';
        if (isset($cache[$cacheKey])) { return $cache[$cacheKey]; }
        $fallback = [
            ['code'=>'piece_goods','name'=>'Stückgut','sort_order'=>10],
            ['code'=>'ltl','name'=>'Teilladung','sort_order'=>20],
            ['code'=>'ftl','name'=>'Komplettladung','sort_order'=>30],
            ['code'=>'warehouse','name'=>'Lager','sort_order'=>40],
        ];
        try {
            self::categoriesSchemaEnsure();
            $pdo = Database::pdo();
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_service_categories')) {
                $where = $activeOnly ? ' WHERE is_active=1' : '';
                $stmt = $pdo->query('SELECT code, name, sort_order FROM offer_service_categories'.$where.' ORDER BY sort_order, name');
                $rows = $stmt ? $stmt->fetchAll() : [];
                return $cache[$cacheKey] = ($rows ?: $fallback);
            }
        } catch (Throwable) {}
        return $cache[$cacheKey] = $fallback;
    }

    public static function categoryAllowed(string $code): bool {
        $code = trim($code);
        if ($code === '') { return true; }
        foreach (self::categoryOptions(false) as $category) {
            if ((string)($category['code'] ?? '') === $code) { return true; }
        }
        return false;
    }

    public static function categoryLabel(?string $code): string {
        $code = trim((string)$code);
        if ($code === '') { return 'Keine Kategorie'; }
        foreach (self::categoryOptions(false) as $category) {
            if ((string)($category['code'] ?? '') === $code) { return (string)($category['name'] ?? $code); }
        }
        return $code;
    }

    public static function categoryCodesFromDb($raw, ?string $legacyCode = null): array {
        if (is_array($raw)) { $list = $raw; }
        else {
            $decoded = json_decode((string)$raw, true);
            if (is_array($decoded)) { $list = $decoded; }
            else { $list = preg_split('/[,;\s]+/u', (string)$raw) ?: []; }
        }
        if (!$list && trim((string)$legacyCode) !== '') { $list = [$legacyCode]; }
        $out = [];
        foreach ($list as $code) {
            $code = trim((string)$code);
            if ($code !== '' && self::categoryAllowed($code)) { $out[$code] = $code; }
        }
        return array_values($out);
    }

    public static function categoryLabels(array $codes): string {
        $codes = array_values(array_filter(array_map(static fn($code) => trim((string)$code), $codes), static fn($code) => $code !== ''));
        if (!$codes) { return 'Keine Kategorie'; }
        return implode(', ', array_map(static fn($code) => self::categoryLabel($code), $codes));
    }

    public static function tableReady(): bool {
        try {
            $pdo = Database::pdo();
            return \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_service_options');
        } catch (Throwable) { return false; }
    }

    /** Verbindung, für die schemaEnsure() bereits vollständig gelaufen ist (30.11.2026, PDF-Laufzeit). */
    private static ?\WeakReference $schemaEnsuredFor = null;

    public static function schemaEnsure(): void {
        try {
            $pdo = Database::pdo();
            // Fehlerkorrektur 12.11.2026: DDL beendet in MariaDB eine laufende Transaktion implizit (COMMIT).
            // Katalogleser innerhalb von Schreibtransaktionen (z. B. Katalogkopie beim Bausteineinfügen) führen keine DDL aus.
            if ($pdo->inTransaction()) { return; }
            // 30.11.2026 (PDF-Laufzeit, alle Mandanten): Die Schemapflege läuft je Verbindung (Request) einmal statt bei jedem
            // Katalogaufruf (Angebots-PDF: bisher 14-mal ALTER TABLE). Wirkung und Fehlerbehandlung unverändert.
            if (self::$schemaEnsuredFor?->get() === $pdo) { return; }
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_service_options')) { return; }
            self::categoriesSchemaEnsure();
            // Alle angebotenen Aufpreisarten auch im bestehenden ENUM erhalten.
            try {
                $pdo->exec("ALTER TABLE offer_service_options MODIFY price_mode ENUM('absolute','percent','percent_freight','man_15','man_30','man_hour','on_request','per_booking','per_aviso','per_time_slot_booking','percent_freight_surcharge','per_sms','percent_collection','absolute_collection','percent_goods_value','per_package') NOT NULL DEFAULT 'absolute', ALGORITHM=INPLACE, LOCK=NONE");
            } catch (Throwable $enumError) {
                error_log('offer services price_mode enum ensure failed: '.$enumError->getMessage());
            }
            if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_service_options', 'minimum_value')) {
                $pdo->exec('ALTER TABLE offer_service_options ADD COLUMN minimum_value DECIMAL(12,2) NULL AFTER price_value');
            }
            if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_service_options', 'sector_codes_json')) {
                $pdo->exec('ALTER TABLE offer_service_options ADD COLUMN sector_codes_json TEXT NULL AFTER countries_json');
            }
            if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_service_options', 'category_code')) {
                $pdo->exec("ALTER TABLE offer_service_options ADD COLUMN category_code VARCHAR(80) NULL AFTER transit_time");
            }
            if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_service_options', 'category_codes_json')) {
                $pdo->exec("ALTER TABLE offer_service_options ADD COLUMN category_codes_json TEXT NULL AFTER category_code");
                if (\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_service_options', 'category_code')) {
                    $pdo->exec('UPDATE offer_service_options SET category_codes_json=JSON_ARRAY(category_code) WHERE category_code IS NOT NULL AND category_code<>"" AND (category_codes_json IS NULL OR category_codes_json="")');
                }
            }
            if (!\App\Core\DatabaseSchema::hasColumn(\App\Core\Database::pdo(), 'offer_service_options', 'service_type')) {
                $pdo->exec("ALTER TABLE offer_service_options ADD COLUMN service_type VARCHAR(32) NOT NULL DEFAULT 'additional_service' AFTER transit_time");
                $pdo->exec("UPDATE offer_service_options SET service_type='transit_time' WHERE transit_time IS NOT NULL AND TRIM(transit_time)<>'' AND (price_value IS NULL OR price_value=0)");
            }
            self::$schemaEnsuredFor = \WeakReference::create($pdo);
        } catch (Throwable $e) {
            error_log('offer services schema ensure failed: '.$e->getMessage());
        }
    }

    public static function typeOptions(): array {
        return [
            'transit_time' => 'Laufzeit',
            'additional_service' => 'Zusatzleistung',
            'surcharge' => 'Zuschläge',
        ];
    }

    public static function typeNormalize(mixed $value, string $default = 'additional_service'): string {
        $value = strtolower(trim((string)$value));
        $aliases = [
            'laufzeit' => 'transit_time',
            'transit' => 'transit_time',
            'additional' => 'additional_service',
            'zusatzleistung' => 'additional_service',
        ];
        $value = $aliases[$value] ?? $value;
        return array_key_exists($value, self::typeOptions()) ? $value : $default;
    }

    public static function typeFromRow(array $service): string {
        $stored = trim((string)($service['service_type'] ?? ''));
        if ($stored !== '') {
            return self::typeNormalize($stored);
        }
        $transitTime = trim((string)($service['transit_time'] ?? ''));
        $priceValue = trim((string)($service['price_value'] ?? ''));
        return $transitTime !== '' && ($priceValue === '' || (float)$priceValue === 0.0)
            ? 'transit_time'
            : 'additional_service';
    }

    public static function countriesFromDb($raw): array {
        if (is_array($raw)) { $list = $raw; }
        else {
            $decoded = json_decode((string)$raw, true);
            if (is_array($decoded)) { $list = $decoded; }
            else { $list = preg_split('/[,;\s]+/u', (string)$raw) ?: []; }
        }
        $out = [];
        foreach ($list as $code) {
            $code = strtoupper(trim((string)$code));
            if ($code !== '') { $out[$code] = $code; }
        }
        return array_values($out);
    }

    public static function centralServices(bool $activeOnly = true): array {
        $fallback = [[
            'id' => 0,
            'title' => 'Standard Stückgut',
            'description' => 'Regellaufzeit gemäß Vereinbarung. Die konkrete Laufzeit ist abhängig von Abhol- und Zustellgebiet sowie Sendungsstruktur.',
            'transit_time' => 'gemäß Vereinbarung',
            'service_type' => 'transit_time',
            'category_code' => 'piece_goods',
            'category_codes' => ['piece_goods'],
            'price_mode' => 'absolute',
            'price_value' => '',
            'minimum_value' => '',
            'linked_service_option_id' => 0,
            'price_note' => '',
            'scale_rows' => [],
            'countries' => [],
            'is_active' => 1,
            'sort_order' => 100,
        ]];
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_service_options')) { return $fallback; }
            self::schemaEnsure();
            $where = $activeOnly ? ' WHERE is_active=1' : '';
            $stmt = $pdo->query('SELECT * FROM offer_service_options'.$where.' ORDER BY sort_order, title, id');
            $rows = $stmt ? $stmt->fetchAll() : [];
            $out = [];
            $hasCustom = (bool)array_filter(array_column($rows, 'custom_price_mode'), static fn($key): bool => $key !== null && $key !== '');
            $parameterTexts = $hasCustom ? OfferServiceParameterTexts::current($pdo) : OfferServiceParameterTexts::defaults();
            foreach ($rows as $row) {
                $row = OfferServiceCustomParameter::catalogRow($row, $parameterTexts);
                $mode = strtolower(trim((string)($row['price_mode'] ?? 'absolute')));
                $categoryCodes = self::categoryCodesFromDb($row['category_codes_json'] ?? '', $row['category_code'] ?? null);
                $out[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'title' => trim((string)($row['title'] ?? '')),
                    'description' => trim((string)($row['description'] ?? '')),
                    'transit_time' => trim((string)($row['transit_time'] ?? '')),
                    'service_type' => self::typeFromRow($row),
                    'category_code' => (string)($categoryCodes[0] ?? ''),
                    'category_codes' => $categoryCodes,
                    ...(array_key_exists('piece_goods_scope', $row) ? ['piece_goods_scope'=>OfferServicePieceGoodsScope::normalize($row['piece_goods_scope'])] : []),
                    'price_mode' => \App\Services\OfferServiceOptionsService::priceModeAllowed($mode, $parameterTexts) ? $mode : 'absolute',
                    ...(isset($row['price_texts']) ? ['price_texts'=>$row['price_texts']] : []),
                    'price_value' => trim((string)($row['price_value'] ?? '')),
                    'minimum_value' => trim((string)($row['minimum_value'] ?? '')),
                    'linked_service_option_id' => (int)($row['linked_service_option_id'] ?? 0),
                    'price_note' => trim((string)($row['price_note'] ?? '')),
                    'scale_rows' => \App\Services\OfferServiceOptionsService::scaleRowsNormalize($row['scale_json'] ?? []),
                    'countries' => self::countriesFromDb($row['countries_json'] ?? ''),
                    ...(IntermodalServiceSurcharge::normalize($row['relation_calculation'] ?? null) === IntermodalServiceSurcharge::PER_RELATION ? [IntermodalServiceSurcharge::KEY=>IntermodalServiceSurcharge::PER_RELATION] : []),
                    'is_active' => (int)($row['is_active'] ?? 1),
                    'sort_order' => (int)($row['sort_order'] ?? 100),
                ];
            }
            return $out ?: $fallback;
        } catch (\DomainException $error) { throw $error; } catch (Throwable) { return $fallback; }
    }

    public static function byId(int $id): ?array {
        if ($id <= 0) { return null; }
        foreach (self::centralServices(false) as $service) {
            if ((int)$service['id'] === $id) { return $service; }
        }
        return null;
    }

    public static function selectedTransitServiceIdForOffer(int $offerId): int {
        if ($offerId <= 0) { return 0; }
        try {
            $pdo = Database::pdo();
            if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_block_instances')) { return 0; }
            $stmt = $pdo->prepare('SELECT data_json FROM offer_block_instances WHERE offer_id=:offer_id AND is_enabled=1 AND (block_code IN ("surcharge.transit_time","transit_time") OR block_code LIKE "%transit_time%") ORDER BY document_sort_order, sort_order, id LIMIT 1');
            $stmt->execute([':offer_id' => $offerId]);
            $raw = $stmt->fetchColumn();
            if (!$raw) { return 0; }
            $data = json_decode((string)$raw, true);
            return is_array($data) ? \App\Services\OfferServiceOptionsService::selectedServiceIdFromData($data) : 0;
        } catch (Throwable) { return 0; }
    }
}
