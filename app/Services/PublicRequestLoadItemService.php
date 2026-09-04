<?php

declare(strict_types=1);

namespace App\Services;

final class PublicRequestLoadItemService
{
    /** @return array{items:list<array<string,mixed>>,errors:list<string>} */
    public static function normalize(array $post, array $allowedPackageCodes, bool $allowDangerousGoods, ?string $defaultStackable): array
    {
        $rawItems = $post['load_items'] ?? null;
        if (!is_array($rawItems) || !$rawItems) {
            $totalWeight = self::number($post['weight_kg'] ?? 0) ?? 0.0;
            $quantity = max(1, (int)($post['package_count'] ?? 1));
            $rawItems = [[
                'quantity' => $quantity, 'package_type' => $post['package_type'] ?? '',
                'custom_label' => '', 'length_cm' => $post['length_cm'] ?? '', 'width_cm' => $post['width_cm'] ?? '',
                'height_cm' => $post['height_cm'] ?? '', 'weight_per_colli_kg' => $quantity > 0 ? $totalWeight / $quantity : 0,
                'loading_meter' => $post['loading_meter'] ?? '', 'stackable' => $post['stackable'] ?? $defaultStackable,
                'dangerous_goods' => $post['dangerous_goods'] ?? 0, 'goods_description' => $post['goods_description'] ?? '',
            ]];
        }
        $items = []; $errors = [];
        foreach (array_values($rawItems) as $index => $raw) {
            if (!is_array($raw)) { continue; }
            $number = $index + 1;
            $quantity = max(0, (int)($raw['quantity'] ?? 0));
            $packageType = trim((string)($raw['package_type'] ?? ''));
            $customLabel = trim((string)($raw['custom_label'] ?? ''));
            $weightEach = self::number($raw['weight_per_colli_kg'] ?? null) ?? 0.0;
            $length = self::number($raw['length_cm'] ?? null);
            $width = self::number($raw['width_cm'] ?? null);
            $height = self::number($raw['height_cm'] ?? null);
            $stackable = strtolower(trim((string)($raw['stackable'] ?? $defaultStackable ?? 'unknown')));
            $dangerous = $allowDangerousGoods && !empty($raw['dangerous_goods']) ? 1 : 0;
            if ($quantity < 1) { $errors[] = 'Ladungsposition '.$number.': Bitte eine Colli-Anzahl größer 0 angeben.'; }
            if ($packageType === '' || !in_array($packageType, $allowedPackageCodes, true)) { $errors[] = 'Ladungsposition '.$number.': Bitte ein zulässiges Lademittel auswählen.'; }
            if ($weightEach <= 0) { $errors[] = 'Ladungsposition '.$number.': Bitte das Gewicht je Colli angeben.'; }
            if (!in_array($stackable, ['yes','no','unknown'], true)) { $errors[] = 'Ladungsposition '.$number.': Bitte die Stapelbarkeit auswählen.'; $stackable = 'unknown'; }
            if (in_array($packageType, ['custom','special','bundle'], true) && ($length === null || $width === null || $height === null)) {
                $errors[] = 'Ladungsposition '.$number.': Für Bund oder Sonderformat sind Länge, Breite und Höhe erforderlich.';
            }
            if (in_array($packageType, ['custom','special'], true) && $customLabel === '') { $errors[] = 'Ladungsposition '.$number.': Bitte das Sonderformat bezeichnen.'; }
            $volumeEach = ($length !== null && $width !== null && $height !== null) ? ($length * $width * $height / 1000000) : null;
            $items[] = [
                'sort_order' => $number * 10, 'quantity' => $quantity, 'package_type' => $packageType,
                'custom_label' => $customLabel, 'length_cm' => $length, 'width_cm' => $width, 'height_cm' => $height,
                'weight_per_colli_kg' => $weightEach, 'total_weight_kg' => $weightEach * $quantity,
                'volume_per_colli_m3' => $volumeEach, 'total_volume_m3' => $volumeEach === null ? null : $volumeEach * $quantity,
                'loading_meter' => self::number($raw['loading_meter'] ?? null), 'stackable' => $stackable,
                'dangerous_goods' => $dangerous, 'un_number' => trim((string)($raw['un_number'] ?? '')),
                'goods_description' => trim((string)($raw['goods_description'] ?? '')),
            ];
        }
        if (!$items) { $errors[] = 'Bitte mindestens eine Ladungsposition erfassen.'; }
        return ['items' => $items, 'errors' => array_values(array_unique($errors))];
    }

    public static function applyLegacyTotals(array &$data, array $items): void
    {
        $first = $items[0] ?? [];
        $data['package_count'] = array_sum(array_map(static fn(array $item): int => (int)$item['quantity'], $items));
        $data['package_type'] = count($items) === 1 ? (string)($first['package_type'] ?? '') : 'mixed';
        $data['weight_kg'] = array_sum(array_map(static fn(array $item): float => (float)$item['total_weight_kg'], $items));
        $data['stackable'] = count(array_unique(array_column($items, 'stackable'))) === 1 ? (string)($first['stackable'] ?? 'unknown') : 'mixed';
        $data['dangerous_goods'] = max(array_map(static fn(array $item): int => (int)$item['dangerous_goods'], $items));
        foreach (['length_cm','width_cm','height_cm'] as $field) { $data[$field] = count($items) === 1 ? ($first[$field] ?? null) : null; }
        $data['loading_meter'] = array_sum(array_map(static fn(array $item): float => (float)($item['loading_meter'] ?? 0), $items)) ?: null;
        $data['volume_m3'] = array_sum(array_map(static fn(array $item): float => (float)($item['total_volume_m3'] ?? 0), $items)) ?: null;
        $data['load_items'] = $items;
    }

    private static function number(mixed $value): ?float
    {
        $value = str_replace([' ', ','], ['', '.'], trim((string)$value));
        return $value !== '' && is_numeric($value) ? (float)$value : null;
    }
}
