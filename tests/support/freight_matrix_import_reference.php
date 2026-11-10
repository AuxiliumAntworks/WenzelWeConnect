<?php
declare(strict_types=1);

use App\Services\FreightMatrixImportSelection;

/** Speicherrelevante Felder eines Importergebnisses (Vergleichsgrundlage für alten und neuen Weg). */
function freight_matrix_import_reference_project(array $result): array
{
    $rows = [];
    foreach ((array)($result['rows'] ?? []) as $row) {
        $prices = [];
        foreach ((array)($row['prices'] ?? []) as $zone => $price) { $prices[(string)$zone] = $price === null ? null : round((float)$price, 2); }
        $rows[] = [
            'row_key' => (string)($row['row_key'] ?? ''),
            'pallet_count' => (int)($row['pallet_count'] ?? 0),
            'label' => (string)($row['label'] ?? ''),
            'mode' => (string)($row['mode'] ?? ''),
            'weight_from_kg' => isset($row['weight_from_kg']) ? (float)$row['weight_from_kg'] : null,
            'weight_to_kg' => isset($row['weight_to_kg']) ? (float)$row['weight_to_kg'] : null,
            'measure_unit' => (string)($row['measure_unit'] ?? ''),
            'is_additional_weight' => !empty($row['is_additional_weight']),
            'tier_prefix' => array_key_exists('tier_prefix', $row) ? (string)$row['tier_prefix'] : null,
            'country_code' => isset($row['country_code']) ? (string)$row['country_code'] : null,
            'hint' => (string)($row['hint'] ?? ''),
            'info' => (string)($row['info'] ?? ''),
            'prices' => $prices,
        ];
    }
    $metadata = (array)($result['metadata'] ?? []);
    $meta = [];
    foreach (['plz_rows', 'zone_labels', 'is_parcel_shipping', 'tier_unit', 'text_zones', 'destinations'] as $key) {
        if (array_key_exists($key, $metadata)) { $meta[$key] = $metadata[$key]; }
    }
    return [
        'ok' => !empty($result['ok']),
        'errors' => array_values((array)($result['errors'] ?? [])),
        'schema' => (string)($result['schema'] ?? ''),
        'price_basis' => isset($result['price_basis']) ? (string)$result['price_basis'] : null,
        'country_code' => (string)($result['country_code'] ?? ''),
        'zone_numbers' => array_values(array_map('intval', (array)($result['zone_numbers'] ?? []))),
        'uses_selected_matrix_country' => !empty($result['uses_selected_matrix_country']),
        'rows' => $rows,
        'metadata' => $meta,
    ];
}

/** @return array<string,array> Schlüssel „datei|basis“ */
function freight_matrix_import_reference_collect(string $fixtureDir): array
{
    $files = array_merge(glob($fixtureDir.'/freight_matrix_*.tsv') ?: [], glob($fixtureDir.'/freight_matrix_*.md') ?: []);
    sort($files);
    $cases = [];
    foreach ($files as $file) {
        $input = (string)file_get_contents($file);
        foreach ([null, 'FP', 'VP', 'PP', 'GW'] as $basis) {
            try { $result = freight_matrix_import_reference_project(FreightMatrixImportSelection::validate($input, $basis)); }
            catch (Throwable $e) { $result = ['ok' => false, 'exception' => $e->getMessage()]; }
            $cases[basename($file).'|'.($basis ?? 'ohne')] = $result;
        }
    }
    return $cases;
}
