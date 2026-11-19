<?php

declare(strict_types=1);

namespace App\Services;

use Throwable;

use App\Core\DatabaseSchema;

use PDO;
use RuntimeException;

final class LoadEquipmentCatalogService
{
    public static function freightPalletRows(PDO $pdo, bool $orderByCode = false): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'freight_pallet_types')) { return []; }
        FreightPalletSchemaService::ensureShortLabel($pdo);
        $categoryColumn = self::categoryColumnReady($pdo) ? ',category_codes_json' : '';
        return $pdo->query('SELECT code,name,short_label'.$categoryColumn.' FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order,name'.($orderByCode ? ',code' : ''))->fetchAll() ?: [];
    }

    /**
     * Nutzerauftrag 12.11.2026: Lademittel in den Frachtkosten nach der Kategorie der Frachtart anbieten.
     * @return array<string,string> Frachtart => Lademittel-Kategorie
     */
    public static function freightTypeCategories(): array
    {
        return ['piece_goods' => 'general_cargo', 'ltl' => 'ftl_ltl', 'ftl' => 'ftl_ltl'];
    }

    /**
     * Kategorien eines Lademittel-Datensatzes als Leerzeichen-Liste für das Attribut data-load-categories.
     * null, wenn die Kategoriespalte nicht geladen wurde (dann wird nicht gefiltert).
     */
    public static function categoryAttribute(array $row): ?string
    {
        if (!array_key_exists('category_codes_json', $row) && !array_key_exists('category_codes', $row)) { return null; }
        return implode(' ', self::decodeCategoryCodes($row['category_codes'] ?? $row['category_codes_json'] ?? null));
    }

    public static function activePalletRows(PDO $pdo): array
    {
        if (!DatabaseSchema::tableExists($pdo, 'freight_pallet_types')) { return []; }
        FreightPalletSchemaService::ensureShortLabel($pdo);
        return $pdo->query('SELECT * FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name')->fetchAll() ?: [];
    }

    /** @return array<string,string> */
    public static function categories(): array
    {
        return [
            'general_cargo' => 'Stückgut',
            'ftl_ltl' => 'Teil-/Komplettladung',
            'sea_freight' => 'Seefracht',
            'rail_intermodal' => 'Intermodal',
            'warehouse' => 'Lagerlogistik',
            'public_request' => 'Anfrage/Bestellung',
        ];
    }

    /** @return array<int,string> */
    public static function normalizeCategoryCodes(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $allowed = self::categories();
        $codes = [];
        foreach ($raw as $code) {
            $code = strtolower(trim((string)$code));
            if (isset($allowed[$code])) { $codes[$code] = $code; }
        }
        return array_values($codes);
    }

    /** @return array<int,array{code:string,label:string,name:string,description:string,category_codes:array<int,string>}> */
    public static function normalizeOptions(mixed $raw): array
    {
        if (!is_array($raw)) { return []; }
        $options = [];
        foreach ($raw as $row) {
            if (!is_array($row)) { continue; }
            $code = strtoupper(trim((string)($row['code'] ?? '')));
            $name = trim((string)($row['name'] ?? $row['label'] ?? ''));
            $shortLabel = trim((string)($row['short_label'] ?? ''));
            $label = $shortLabel !== '' ? $shortLabel : trim((string)($row['label'] ?? $name));
            if ($code === '' || $label === '') { continue; }
            $options[$code] = [
                'code'=>mb_substr($code, 0, 80),
                'label'=>mb_substr($label, 0, 180),
                'name'=>mb_substr($name !== '' ? $name : $label, 0, 180),
                'description'=>mb_substr(trim((string)($row['description'] ?? '')), 0, 500),
                'category_codes'=>self::normalizeCategoryCodes($row['category_codes'] ?? []),
            ];
        }
        return array_values($options);
    }

    /** @return array<int,array{code:string,label:string,name:string,description:string,category_codes:array<int,string>}> */
    public static function optionsForCategory(PDO $pdo, string $category): array
    {
        $category = strtolower(trim($category));
        if (!isset(self::categories()[$category])) { return []; }
        if (!self::tableReady($pdo) || !self::categoryColumnReady($pdo)) {
            return $category === 'sea_freight' ? self::defaultSeaFreightOptions() : [];
        }
        $rows = $pdo->query('SELECT code,name,short_label,description,category_codes_json FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order,name,id')->fetchAll();
        $filtered = [];
        foreach ($rows as $row) {
            $row['category_codes'] = self::decodeCategoryCodes($row['category_codes_json'] ?? null);
            if (in_array($category, $row['category_codes'], true)) { $filtered[] = $row; }
        }
        return self::normalizeOptions($filtered);
    }

    /** @return array<string,mixed> */
    public function pageData(PDO $pdo, int $editId): array
    {
        self::ensureLegacyColumns($pdo);
        $categoryReady = self::categoryColumnReady($pdo);
        $rows = self::tableReady($pdo)
            ? $pdo->query('SELECT * FROM freight_pallet_types ORDER BY is_active DESC,sort_order,name,id')->fetchAll()
            : [];
        foreach ($rows as &$row) {
            $row['category_codes'] = $categoryReady ? self::decodeCategoryCodes($row['category_codes_json'] ?? null) : [];
        }
        unset($row);

        $edit = null;
        if ($editId > 0 && self::tableReady($pdo)) {
            $stmt = $pdo->prepare('SELECT * FROM freight_pallet_types WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$editId]);
            $edit = $stmt->fetch() ?: null;
            if (is_array($edit)) {
                $edit['category_codes'] = $categoryReady ? self::decodeCategoryCodes($edit['category_codes_json'] ?? null) : [];
            }
        }
        $form = $edit ?: ['id'=>0,'code'=>'','name'=>'','short_label'=>'','length_cm'=>'','width_cm'=>'','description'=>'','sort_order'=>100,'is_active'=>1,'category_codes'=>[]];
        return ['form'=>$form, 'rows'=>$rows, 'categories'=>self::categories(), 'categorySchemaReady'=>$categoryReady];
    }

    public function save(PDO $pdo, array $post): void
    {
        self::ensureLegacyColumns($pdo);
        if (!self::categoryColumnReady($pdo)) { throw new RuntimeException('migration'); }
        $id = (int)($post['id'] ?? 0);
        $code = strtoupper(trim((string)($post['code'] ?? '')));
        $name = trim((string)($post['name'] ?? ''));
        if ($code === '' || $name === '') { throw new RuntimeException('missing'); }
        $data = [
            ':code'=>mb_substr($code, 0, 80),
            ':name'=>mb_substr($name, 0, 180),
            ':short_label'=>mb_substr(trim((string)($post['short_label'] ?? '')), 0, 40),
            ':length_cm'=>($post['length_cm'] ?? '') !== '' ? (float)$post['length_cm'] : null,
            ':width_cm'=>($post['width_cm'] ?? '') !== '' ? (float)$post['width_cm'] : null,
            ':description'=>trim((string)($post['description'] ?? '')),
            ':category_codes_json'=>json_encode(self::normalizeCategoryCodes($post['category_codes'] ?? []), JSON_UNESCAPED_UNICODE),
            ':is_active'=>isset($post['is_active']) ? 1 : 0,
            ':sort_order'=>(int)($post['sort_order'] ?? 100),
        ];
        if ($id > 0) {
            $data[':id'] = $id;
            $pdo->prepare('UPDATE freight_pallet_types SET code=:code,name=:name,short_label=:short_label,length_cm=:length_cm,width_cm=:width_cm,description=:description,category_codes_json=:category_codes_json,is_active=:is_active,sort_order=:sort_order,updated_at=NOW() WHERE id=:id')->execute($data);
            return;
        }
        $pdo->prepare('INSERT INTO freight_pallet_types (code,name,short_label,length_cm,width_cm,description,category_codes_json,is_active,sort_order,created_at,updated_at) VALUES (:code,:name,:short_label,:length_cm,:width_cm,:description,:category_codes_json,:is_active,:sort_order,NOW(),NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name),short_label=VALUES(short_label),length_cm=VALUES(length_cm),width_cm=VALUES(width_cm),description=VALUES(description),category_codes_json=VALUES(category_codes_json),is_active=VALUES(is_active),sort_order=VALUES(sort_order),updated_at=NOW()')->execute($data);
    }

    /** @return array<int,array{code:string,label:string,name:string,description:string,category_codes:array<int,string>}> */
    public static function defaultSeaFreightOptions(): array
    {
        return self::normalizeOptions([
            ['code'=>'SEA_20_DC','name'=>'20 ft Dry Container','short_label'=>'20 ft DC','description'=>'20-Fuß-Standardcontainer','category_codes'=>['sea_freight']],
            ['code'=>'SEA_40_DC','name'=>'40 ft Dry Container','short_label'=>'40 ft DC','description'=>'40-Fuß-Standardcontainer','category_codes'=>['sea_freight']],
            ['code'=>'SEA_40_HC','name'=>'40 ft High Cube','short_label'=>'40 ft HC','description'=>'40-Fuß-High-Cube-Container','category_codes'=>['sea_freight']],
            ['code'=>'SEA_45_HC','name'=>'45 ft High Cube','short_label'=>'45 ft HC','description'=>'45-Fuß-High-Cube-Container','category_codes'=>['sea_freight']],
            ['code'=>'SEA_20_REEFER','name'=>'20 ft Reefer','short_label'=>'20 ft Reefer','description'=>'20-Fuß-Kühlcontainer','category_codes'=>['sea_freight']],
            ['code'=>'SEA_40_REEFER','name'=>'40 ft Reefer','short_label'=>'40 ft Reefer','description'=>'40-Fuß-Kühlcontainer','category_codes'=>['sea_freight']],
            ['code'=>'SEA_20_OPEN_TOP','name'=>'20 ft Open Top','short_label'=>'20 ft Open Top','description'=>'20-Fuß-Open-Top-Container','category_codes'=>['sea_freight']],
            ['code'=>'SEA_40_OPEN_TOP','name'=>'40 ft Open Top','short_label'=>'40 ft Open Top','description'=>'40-Fuß-Open-Top-Container','category_codes'=>['sea_freight']],
            ['code'=>'SEA_20_FLAT_RACK','name'=>'20 ft Flat Rack','short_label'=>'20 ft Flat Rack','description'=>'20-Fuß-Flat-Rack-Container','category_codes'=>['sea_freight']],
            ['code'=>'SEA_40_FLAT_RACK','name'=>'40 ft Flat Rack','short_label'=>'40 ft Flat Rack','description'=>'40-Fuß-Flat-Rack-Container','category_codes'=>['sea_freight']],
        ]);
    }

    /** @return array<int,string> */
    private static function decodeCategoryCodes(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        return self::normalizeCategoryCodes(is_array($decoded) ? $decoded : []);
    }

    private static function tableReady(PDO $pdo): bool
    {
        return is_callable('App\\Core\\DatabaseSchema::cachedTableExists') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'freight_pallet_types');
    }

    private static function categoryColumnReady(PDO $pdo): bool
    {
        return self::tableReady($pdo) && is_callable('App\\Core\\DatabaseSchema::cachedHasColumn') && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'freight_pallet_types', 'category_codes_json');
    }

    private static function ensureLegacyColumns(PDO $pdo): void
    {
        FreightPalletSchemaService::ensureShortLabel($pdo);
    }


    public static function labels(PDO $pdo): array {
        try {
            if (DatabaseSchema::tableExists($pdo, 'freight_pallet_types')) {
                $stmt = $pdo->query('SELECT code, name, length_cm, width_cm FROM freight_pallet_types WHERE is_active=1 ORDER BY sort_order, name LIMIT 1000');
                $out = [];
                foreach (($stmt ? $stmt->fetchAll() : []) as $row) {
                    $code = trim((string)($row['code'] ?? ''));
                    if ($code === '') { continue; }
                    $label = trim((string)($row['name'] ?? $code));
                    $len = trim((string)($row['length_cm'] ?? ''));
                    $wid = trim((string)($row['width_cm'] ?? ''));
                    if ($len !== '' && $wid !== '' && !str_contains($label, '×')) {
                        $label .= ' · '.rtrim(rtrim(number_format((float)$len, 2, ',', ''), '0'), ',').' × '.rtrim(rtrim(number_format((float)$wid, 2, ',', ''), '0'), ',').' cm';
                    }
                    $out[$code] = $label;
                }
                // Nutzerauftrag 11.11.2026: Lademittel-Auswahlen alphabetisch (nur Reihenfolge, Zuordnung unverändert).
                if ($out) { return LoadUnitOptionOrder::sortMap($out); }
            }
        } catch (Throwable) {}
        return ['EUR_120x80'=>'Europalette 120 × 80 cm', 'EW_100X70'=>'Einwegpalette 100 × 70 cm'];
    }
}
