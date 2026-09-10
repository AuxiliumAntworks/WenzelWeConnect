<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class SeaFreightOfferService
{
    public const EDITOR = 'sea_freight';
    public const BLOCK_CODE = 'sea.freight';

    public static function incoterms(): array
    {
        return array_keys(self::defaultIncotermDefinitions());
    }

    public static function incotermDescriptions(): array
    {
        return array_map(static fn(array $row): string => (string)$row['description'], self::defaultIncotermDefinitions());
    }

    /** @return array<int,string> */
    public static function carrierOptions(mixed $raw = null): array
    {
        if ($raw === null || !is_array($raw)) { $raw = self::defaultCarrierOptions(); }
        $options = [];
        foreach ($raw as $row) {
            $name = is_array($row) ? trim((string)($row['name'] ?? $row['label'] ?? '')) : trim((string)$row);
            if ($name === '') { continue; }
            $key = mb_strtolower($name, 'UTF-8');
            if (!isset($options[$key])) { $options[$key] = mb_substr($name, 0, 120); }
        }
        return array_values($options);
    }

    /** @return array<int,string> */
    public static function carrierOptionsFromPost(mixed $raw): array
    {
        return self::carrierOptions(is_array($raw) ? $raw : []);
    }

    /** @return array<int,array{code:string,label:string,name:string,description:string,category_codes:array<int,string>}> */
    public static function loadEquipmentOptions(mixed $raw = null): array
    {
        return LoadEquipmentCatalogService::normalizeOptions(
            is_array($raw) ? $raw : LoadEquipmentCatalogService::defaultSeaFreightOptions()
        );
    }

    /** @return array<string,array{code:string,description:string,origin_enabled:bool,destination_enabled:bool,sort_order:int}> */
    public static function incotermDefinitions(mixed $raw = null): array
    {
        if ($raw === null || !is_array($raw)) { $raw = self::defaultIncotermDefinitions(); }
        $definitions = [];
        foreach ($raw as $key => $row) {
            if (is_string($row)) { $row = ['code'=>is_string($key) ? $key : $row, 'description'=>$row]; }
            if (!is_array($row)) { continue; }
            $code = strtoupper((string)preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string)($row['code'] ?? (is_string($key) ? $key : ''))))));
            if ($code === '') { continue; }
            $code = substr($code, 0, 10);
            $definitions[$code] = [
                'code'=>$code,
                'description'=>mb_substr(trim((string)($row['description'] ?? $row['label'] ?? '')), 0, 240),
                'origin_enabled'=>array_key_exists('origin_enabled', $row) ? self::truthy($row['origin_enabled']) : true,
                'destination_enabled'=>array_key_exists('destination_enabled', $row) ? self::truthy($row['destination_enabled']) : true,
                'sort_order'=>(int)($row['sort_order'] ?? ((count($definitions) + 1) * 10)),
            ];
        }
        if (!$definitions) { return self::defaultIncotermDefinitions(); }
        uasort($definitions, static fn(array $a, array $b): int => [$a['sort_order'], $a['code']] <=> [$b['sort_order'], $b['code']]);
        if (!array_filter($definitions, static fn(array $row): bool => $row['origin_enabled'])) {
            $first = array_key_first($definitions); $definitions[$first]['origin_enabled'] = true;
        }
        if (!array_filter($definitions, static fn(array $row): bool => $row['destination_enabled'])) {
            $first = array_key_first($definitions); $definitions[$first]['destination_enabled'] = true;
        }
        return $definitions;
    }

    public static function incotermDefinitionsFromPost(mixed $raw): array
    {
        $rows = is_array($raw) ? $raw : [];
        foreach ($rows as &$row) {
            if (!is_array($row)) { continue; }
            $row['origin_enabled'] = !empty($row['origin_enabled']);
            $row['destination_enabled'] = !empty($row['destination_enabled']);
        }
        unset($row);
        return self::incotermDefinitions($rows);
    }

    /** @param array<string,mixed> $block */
    public static function catalogsFromBlock(array $block): array
    {
        foreach (['library_default_data_json', 'default_data_json'] as $field) {
            $decoded = json_decode((string)($block[$field] ?? ''), true);
            if (!is_array($decoded)) { continue; }
            $sea = isset($decoded['sea_freight']) && is_array($decoded['sea_freight']) ? $decoded['sea_freight'] : $decoded;
            if (array_key_exists('carrier_options', $sea) || array_key_exists('incoterm_definitions', $sea)) {
                return [
                    'carrier_options'=>self::carrierOptions($sea['carrier_options'] ?? null),
                    'incoterm_definitions'=>self::incotermDefinitions($sea['incoterm_definitions'] ?? null),
                ];
            }
        }
        return ['carrier_options'=>self::carrierOptions(), 'incoterm_definitions'=>self::incotermDefinitions()];
    }

    /** @param array<string,mixed> $block */
    public static function catalogsForOfferData(mixed $raw, array $block): array
    {
        $raw = is_array($raw) ? $raw : [];
        if (isset($raw['sea_freight']) && is_array($raw['sea_freight'])) { $raw = $raw['sea_freight']; }
        $fallback = self::catalogsFromBlock($block);
        return [
            'carrier_options'=>array_key_exists('carrier_options', $raw) ? self::carrierOptions($raw['carrier_options']) : $fallback['carrier_options'],
            'incoterm_definitions'=>array_key_exists('incoterm_definitions', $raw) ? self::incotermDefinitions($raw['incoterm_definitions']) : $fallback['incoterm_definitions'],
        ];
    }

    /** @param array<string,mixed> $block */
    public static function catalogsForBlockInstance(array $block): array
    {
        $raw = json_decode((string)($block['data_json'] ?? ''), true);
        return self::catalogsForOfferData(is_array($raw) ? $raw : [], $block);
    }

    public static function extraDefinitions(mixed $raw = null): array
    {
        if ($raw === null) {
            $raw = self::defaultExtraDefinitions();
        }
        if (!is_array($raw)) {
            return self::defaultExtraDefinitions();
        }

        $definitions = [];
        $usedCodes = [];
        foreach ($raw as $key => $row) {
            if (!is_array($row)) { continue; }
            $title = trim((string)($row['title'] ?? $row['label'] ?? ''));
            if ($title === '') { continue; }
            $code = self::costCode((string)($row['code'] ?? (is_string($key) ? $key : '')), $title);
            $baseCode = $code;
            $suffix = 2;
            while (isset($usedCodes[$code])) { $code = $baseCode.'_'.$suffix++; }
            $usedCodes[$code] = true;

            $mode = strtolower(trim((string)($row['mode'] ?? 'flat')));
            if ($mode === 'absolute') { $mode = 'flat'; }
            if (!in_array($mode, ['flat', 'percent', 'permille', 'text'], true)) { $mode = 'flat'; }
            $basis = strtolower(trim((string)($row['basis'] ?? 'none')));
            if (!in_array($basis, ['none', 'goods_value', 'goods_and_freight', 'freight_costs'], true)) { $basis = 'none'; }
            $preset = strtolower(trim((string)($row['preset'] ?? 'none')));
            if (!in_array($preset, ['none', 'export', 'import', 'both'], true)) { $preset = 'none'; }
            $unit = trim((string)($row['unit'] ?? $row['suffix'] ?? ''));
            if ($unit === '') {
                $unit = match ($mode) { 'flat' => 'EUR', 'percent' => '%', 'permille' => '‰', default => '' };
            }
            $definitions[$code] = [
                'code' => $code,
                'title' => mb_substr($title, 0, 180),
                'note' => mb_substr(trim((string)($row['note'] ?? '')), 0, 500),
                'mode' => $mode,
                'value' => mb_substr(trim((string)($row['value'] ?? '')), 0, 80),
                'unit' => mb_substr($unit, 0, 30),
                'suffix' => mb_substr($unit, 0, 30),
                'basis' => $basis,
                'preset' => $preset,
                'sort_order' => (int)($row['sort_order'] ?? ((count($definitions) + 1) * 10)),
            ];
        }
        uasort($definitions, static fn(array $a, array $b): int => [$a['sort_order'], $a['title']] <=> [$b['sort_order'], $b['title']]);
        return $definitions;
    }

    public static function definitionsFromPost(mixed $raw): array
    {
        return self::extraDefinitions(is_array($raw) ? $raw : []);
    }

    /** @param array<string,mixed> $block */
    public static function definitionsFromBlock(array $block): array
    {
        foreach (['library_default_data_json', 'default_data_json'] as $field) {
            $decoded = json_decode((string)($block[$field] ?? ''), true);
            if (!is_array($decoded)) { continue; }
            $sea = isset($decoded['sea_freight']) && is_array($decoded['sea_freight']) ? $decoded['sea_freight'] : $decoded;
            if (array_key_exists('extra_definitions', $sea)) {
                return self::extraDefinitions($sea['extra_definitions']);
            }
        }
        return self::extraDefinitions();
    }

    /** @param array<string,mixed> $block */
    public static function definitionsForOfferData(mixed $raw, array $block): array
    {
        $raw = is_array($raw) ? $raw : [];
        if (isset($raw['sea_freight']) && is_array($raw['sea_freight'])) {
            $raw = $raw['sea_freight'];
        }
        if (array_key_exists('extra_definitions', $raw)) {
            return self::extraDefinitions($raw['extra_definitions']);
        }
        return self::definitionsFromBlock($block);
    }

    /** @param array<string,mixed> $block */
    public static function definitionsForBlockInstance(array $block): array
    {
        $raw = json_decode((string)($block['data_json'] ?? ''), true);
        return self::definitionsForOfferData(is_array($raw) ? $raw : [], $block);
    }

    public static function basisLabel(string $basis): string
    {
        return [
            'none' => '',
            'goods_value' => 'vom Warenwert',
            'goods_and_freight' => 'von Warenwert und Frachtkosten',
            'freight_costs' => 'von den Frachtkosten',
        ][$basis] ?? '';
    }

    public static function emptyRelation(?array $definitions = null, ?array $incotermDefinitions = null, ?array $loadEquipmentOptions = null): array
    {
        $extras = [];
        foreach (self::extraDefinitions($definitions) as $code => $definition) {
            $extras[$code] = [
                'enabled' => false,
                'value' => (string)$definition['value'],
            ];
        }

        $incotermDefinitions = self::incotermDefinitions($incotermDefinitions);
        $loadEquipmentOptions = self::loadEquipmentOptions($loadEquipmentOptions);
        $defaultLoadEquipment = $loadEquipmentOptions[0] ?? ['code'=>'', 'label'=>'20 ft DC'];
        return [
            'relation_type' => 'transport',
            'customs_place' => '',
            'origin_incoterm' => self::defaultIncotermFor($incotermDefinitions, 'origin_enabled', 'FCA'),
            'origin_place' => '',
            'destination_incoterm' => self::defaultIncotermFor($incotermDefinitions, 'destination_enabled', 'DAP'),
            'destination_place' => '',
            'quantity' => '1',
            'container_size' => '20',
            'container_type' => 'DC',
            'load_equipment_code' => (string)$defaultLoadEquipment['code'],
            'load_equipment_label' => (string)$defaultLoadEquipment['label'],
            'price' => '',
            'price_basis' => 'container',
            'currency' => 'EUR',
            'handling' => 'loading_site',
            'free_time_hours' => '2',
            'routing' => '',
            'transit_days' => '',
            'carrier' => '',
            'extras' => $extras,
            'other_costs' => '',
            'notes' => '',
        ];
    }

    public static function emptyData(string $validUntil = '', ?array $definitions = null, ?array $catalogs = null): array
    {
        $definitions = self::extraDefinitions($definitions);
        $catalogs = is_array($catalogs) ? $catalogs : [];
        $carrierOptions = self::carrierOptions($catalogs['carrier_options'] ?? null);
        $incotermDefinitions = self::incotermDefinitions($catalogs['incoterm_definitions'] ?? null);
        $loadEquipmentOptions = self::loadEquipmentOptions($catalogs['load_equipment_options'] ?? null);
        return [
            'relations' => [self::emptyRelation($definitions, $incotermDefinitions, $loadEquipmentOptions)],
            'block_costs' => self::normalizeCosts([], $definitions),
            'valid_until' => self::date($validUntil),
            'validity_basis' => 'shipment',
            'extra_definitions' => $definitions,
            'carrier_options' => $carrierOptions,
            'incoterm_definitions' => $incotermDefinitions,
            'load_equipment_options' => $loadEquipmentOptions,
            'show_incoterm_legend_pdf' => true,
        ];
    }

    public static function effectiveData(mixed $raw, string $validUntil = '', ?array $definitions = null): array
    {
        $raw = is_array($raw) ? $raw : [];
        if (isset($raw['sea_freight']) && is_array($raw['sea_freight'])) {
            $raw = $raw['sea_freight'];
        }

        $definitions = self::extraDefinitions(
            array_key_exists('extra_definitions', $raw) ? $raw['extra_definitions'] : $definitions
        );
        $carrierOptions = self::carrierOptions(array_key_exists('carrier_options', $raw) ? $raw['carrier_options'] : null);
        $incotermDefinitions = self::incotermDefinitions(array_key_exists('incoterm_definitions', $raw) ? $raw['incoterm_definitions'] : null);
        $loadEquipmentOptions = self::loadEquipmentOptions(array_key_exists('load_equipment_options', $raw) ? $raw['load_equipment_options'] : null);
        $relations = [];
        foreach ((array)($raw['relations'] ?? []) as $relation) {
            if (is_array($relation)) {
                $relations[] = self::normalizeRelation($relation, $definitions, $incotermDefinitions, $loadEquipmentOptions);
            }
        }
        if (!$relations) {
            $relations[] = self::emptyRelation($definitions, $incotermDefinitions, $loadEquipmentOptions);
        }

        $basis = strtolower(trim((string)($raw['validity_basis'] ?? 'shipment')));
        if (!in_array($basis, ['shipment', 'booking', 'departure'], true)) {
            $basis = 'shipment';
        }

        return [
            'relations' => $relations,
            'block_costs' => self::normalizeCosts($raw['block_costs'] ?? [], $definitions),
            'valid_until' => self::date($validUntil !== '' ? $validUntil : (string)($raw['valid_until'] ?? '')),
            'validity_basis' => $basis,
            'extra_definitions' => $definitions,
            'carrier_options' => $carrierOptions,
            'incoterm_definitions' => $incotermDefinitions,
            'load_equipment_options' => $loadEquipmentOptions,
            'show_incoterm_legend_pdf' => array_key_exists('show_incoterm_legend_pdf', $raw)
                ? self::truthy($raw['show_incoterm_legend_pdf'])
                : true,
        ];
    }

    public static function dataFromPost(array $existing = [], string $validUntil = '', ?array $definitions = null): array
    {
        $postedRelations = $_POST['sea_relations'] ?? null;
        $raw = self::effectiveData($existing, $validUntil, $definitions);
        if (is_array($postedRelations)) {
            $raw['relations'] = $postedRelations;
        }
        if (isset($_POST['sea_block_costs_present'])) {
            $raw['block_costs'] = $_POST['sea_block_costs'] ?? [];
        }
        if (isset($_POST['sea_validity_basis'])) {
            $raw['validity_basis'] = (string)$_POST['sea_validity_basis'];
        }
        if (isset($_POST['sea_valid_until']) && trim((string)$_POST['sea_valid_until']) !== '') {
            $raw['valid_until'] = (string)$_POST['sea_valid_until'];
        }
        if (isset($_POST['sea_incoterm_legend_setting_present'])) {
            $raw['show_incoterm_legend_pdf'] = isset($_POST['sea_show_incoterm_legend_pdf']);
        }
        if ($definitions !== null) {
            $raw['extra_definitions'] = self::extraDefinitions($definitions);
        }
        $data = self::effectiveData($raw, $validUntil, $definitions);
        foreach ($data['relations'] as $index => $relation) {
            if ($relation['relation_type'] === 'customs_stop' && $relation['customs_place'] === '') {
                throw new \InvalidArgumentException('Bitte für den Zollstopp in Relation '.($index + 1).' einen Ort angeben.');
            }
        }
        return $data;
    }

    public static function validUntilForOffer(PDO $pdo, int $offerId): string
    {
        if ($offerId <= 0) {
            return '';
        }
        try {
            $stmt = $pdo->prepare('SELECT valid_until FROM offers WHERE id=:id LIMIT 1');
            $stmt->execute([':id' => $offerId]);
            return self::date((string)($stmt->fetchColumn() ?: ''));
        } catch (Throwable) {
            return '';
        }
    }

    public static function hasBusinessData(array $relation): bool
    {
        $relation = self::normalizeRelation($relation);
        if ($relation['relation_type'] === 'customs_stop') {
            return $relation['customs_place'] !== '';
        }
        return trim((string)$relation['origin_place']) !== ''
            || trim((string)$relation['destination_place']) !== ''
            || trim((string)$relation['price']) !== '';
    }

    private static function normalizeRelation(array $raw, ?array $definitions = null, ?array $incotermDefinitions = null, ?array $loadEquipmentOptions = null): array
    {
        $incotermDefinitions = self::incotermDefinitions($incotermDefinitions);
        $loadEquipmentOptions = self::loadEquipmentOptions($loadEquipmentOptions);
        $relation = self::emptyRelation($definitions, $incotermDefinitions, $loadEquipmentOptions);
        foreach (array_keys($relation) as $key) {
            if ($key === 'extras') {
                continue;
            }
            if (array_key_exists($key, $raw) && is_scalar($raw[$key])) {
                $relation[$key] = trim((string)$raw[$key]);
            }
        }

        $relation['relation_type'] = $relation['relation_type'] === 'customs_stop' ? 'customs_stop' : 'transport';
        $relation['customs_place'] = mb_substr($relation['customs_place'], 0, 250);
        $relation['origin_incoterm'] = self::incoterm((string)$relation['origin_incoterm'], self::defaultIncotermFor($incotermDefinitions, 'origin_enabled', 'FCA'));
        $relation['destination_incoterm'] = self::incoterm((string)$relation['destination_incoterm'], self::defaultIncotermFor($incotermDefinitions, 'destination_enabled', 'DAP'));
        $relation['quantity'] = self::unsignedDecimal((string)$relation['quantity'], '1');
        $relation['container_size'] = in_array((string)$relation['container_size'], ['20', '40', '45'], true) ? (string)$relation['container_size'] : '20';
        $relation['container_type'] = in_array((string)$relation['container_type'], ['DC', 'HC', 'DC / HC', 'Reefer', 'Open Top', 'Flat Rack'], true) ? (string)$relation['container_type'] : 'DC';
        $legacyEquipmentLabel = trim((string)$relation['container_size'].' ft '.(string)$relation['container_type']);
        if (!array_key_exists('load_equipment_code', $raw) && !array_key_exists('load_equipment_label', $raw)) {
            $relation['load_equipment_code'] = '';
            $relation['load_equipment_label'] = $legacyEquipmentLabel;
        }
        $equipmentCode = strtoupper(mb_substr(trim((string)$relation['load_equipment_code']), 0, 80));
        $equipmentLabel = mb_substr(trim((string)$relation['load_equipment_label']), 0, 180);
        foreach ($loadEquipmentOptions as $option) {
            $codeMatches = $equipmentCode !== '' && $equipmentCode === (string)$option['code'];
            $labelMatches = $equipmentCode === '' && $equipmentLabel !== '' && mb_strtolower($equipmentLabel, 'UTF-8') === mb_strtolower((string)$option['label'], 'UTF-8');
            if (!$codeMatches && !$labelMatches) { continue; }
            $equipmentCode = (string)$option['code'];
            $equipmentLabel = (string)$option['label'];
            break;
        }
        $relation['load_equipment_code'] = $equipmentCode;
        $relation['load_equipment_label'] = $equipmentLabel !== '' ? $equipmentLabel : $legacyEquipmentLabel;
        $relation['price_basis'] = in_array((string)$relation['price_basis'], ['container', 'delivery'], true) ? (string)$relation['price_basis'] : 'container';
        $relation['currency'] = strtoupper(substr(preg_replace('/[^A-Z]/', '', strtoupper((string)$relation['currency'])) ?: 'EUR', 0, 3));
        $relation['handling'] = in_array((string)$relation['handling'], ['loading_site', 'unloading_site', 'none'], true) ? (string)$relation['handling'] : 'loading_site';
        $relation['free_time_hours'] = self::unsignedDecimal((string)$relation['free_time_hours'], '2');
        $relation['transit_days'] = self::unsignedDecimal((string)$relation['transit_days'], '');

        return array_replace($relation, self::normalizeCosts($raw, self::extraDefinitions($definitions)));
    }

    /** Shared normalization for relation costs and independent block costs. */
    private static function normalizeCosts(mixed $raw, array $definitions): array
    {
        $raw = is_array($raw) ? $raw : [];
        $extras = [];
        $postedExtras = isset($raw['extras']) && is_array($raw['extras']) ? $raw['extras'] : [];
        foreach ($definitions as $code => $definition) {
            $posted = isset($postedExtras[$code]) && is_array($postedExtras[$code]) ? $postedExtras[$code] : [];
            $value = $posted['value'] ?? $definition['value'];
            $extras[$code] = [
                'enabled' => is_scalar($posted['enabled'] ?? false) && self::truthy($posted['enabled'] ?? false),
                'value' => is_scalar($value) ? trim((string)$value) : (string)$definition['value'],
            ];
        }
        return [
            'extras' => $extras,
            'other_costs' => is_scalar($raw['other_costs'] ?? '') ? trim((string)($raw['other_costs'] ?? '')) : '',
        ];
    }

    private static function defaultExtraDefinitions(): array
    {
        return [
            'bill_of_lading' => ['code'=>'bill_of_lading','title'=>'Bill of Lading','note'=>'','mode'=>'flat','value'=>'75','unit'=>'EUR','suffix'=>'EUR','basis'=>'none','preset'=>'export','sort_order'=>10],
            'export_declaration' => ['code'=>'export_declaration','title'=>'Ausfuhranmeldung','note'=>'inkl. 3 Zolltarifnummern','mode'=>'flat','value'=>'65','unit'=>'EUR','suffix'=>'EUR','basis'=>'none','preset'=>'export','sort_order'=>20],
            'import_customs' => ['code'=>'import_customs','title'=>'Importverzollungshandling','note'=>'','mode'=>'flat','value'=>'75','unit'=>'EUR','suffix'=>'EUR','basis'=>'none','preset'=>'import','sort_order'=>30],
            'customs_outlay' => ['code'=>'customs_outlay','title'=>'Zoll','note'=>'','mode'=>'text','value'=>'laut Auslage','unit'=>'','suffix'=>'','basis'=>'none','preset'=>'import','sort_order'=>40],
            'cash_advance' => ['code'=>'cash_advance','title'=>'Barvorlage auf anfallenden Zoll','note'=>'','mode'=>'percent','value'=>'3','unit'=>'%','suffix'=>'%','basis'=>'none','preset'=>'import','sort_order'=>50],
            'eust_direct' => ['code'=>'eust_direct','title'=>'EUSt','note'=>'','mode'=>'text','value'=>'direkt auf Abgabenkonto','unit'=>'','suffix'=>'','basis'=>'none','preset'=>'import','sort_order'=>60],
            'insurance' => ['code'=>'insurance','title'=>'Transportversicherung, falls über uns','note'=>'','mode'=>'permille','value'=>'3','unit'=>'‰','suffix'=>'‰','basis'=>'goods_and_freight','preset'=>'none','sort_order'=>70],
        ];
    }

    private static function defaultCarrierOptions(): array
    {
        return ['MAERSK LINE'];
    }

    private static function defaultIncotermDefinitions(): array
    {
        $descriptions = [
            'EXW'=>'Ab Werk', 'FCA'=>'Frei Frachtführer', 'FAS'=>'Frei Längsseite Schiff',
            'FOB'=>'Frei an Bord', 'CFR'=>'Kosten und Fracht', 'CIF'=>'Kosten, Versicherung und Fracht',
            'CPT'=>'Frachtfrei', 'CIP'=>'Frachtfrei versichert', 'DAP'=>'Geliefert benannter Ort',
            'DPU'=>'Geliefert benannter Ort entladen', 'DDP'=>'Geliefert verzollt',
        ];
        $definitions = [];
        foreach ($descriptions as $code => $description) {
            $definitions[$code] = ['code'=>$code, 'description'=>$description, 'origin_enabled'=>true, 'destination_enabled'=>true, 'sort_order'=>(count($definitions) + 1) * 10];
        }
        return $definitions;
    }

    private static function defaultIncotermFor(array $definitions, string $flag, string $preferred): string
    {
        if (!empty($definitions[$preferred][$flag])) { return $preferred; }
        foreach ($definitions as $code => $definition) {
            if (!empty($definition[$flag])) { return (string)$code; }
        }
        return $preferred;
    }

    private static function costCode(string $code, string $title): string
    {
        $code = strtolower(trim($code));
        $code = preg_replace('/[^a-z0-9_.-]+/', '_', $code) ?: '';
        $code = trim($code, '_.-');
        if ($code !== '') { return substr($code, 0, 80); }
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title;
        $code = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '_', $ascii), '_'));
        return substr($code !== '' ? $code : 'separate_kosten', 0, 80);
    }

    private static function incoterm(string $value, string $fallback): string
    {
        $value = strtoupper(trim($value));
        return preg_match('/^[A-Z0-9]{2,10}$/', $value) ? $value : $fallback;
    }

    private static function unsignedDecimal(string $value, string $fallback): string
    {
        $value = trim(str_replace(',', '.', $value));
        if ($value === '' && $fallback === '') {
            return '';
        }
        return preg_match('/^\d+(?:\.\d+)?$/', $value) ? $value : $fallback;
    }

    private static function truthy(mixed $value): bool
    {
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }

    private static function date(string $value): string
    {
        $value = trim($value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }
}
