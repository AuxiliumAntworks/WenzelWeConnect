<?php
declare(strict_types=1);

namespace App\Services;

/** Proves a complete historical grid before recovering rows without source IDs. */
final class OfferFreightLegacyRowRecovery
{
    public static function rowLabel(array $line): ?string
    {
        if ((int)($line['price_row_id'] ?? 0) > 0
            || !preg_match('/^Zone ([1-9][0-9]*) · (([1-9][0-9]*) PAL|WP) · FP$/uD', trim((string)($line['to_text'] ?? '')), $m)) {
            return null;
        }
        $pallets = (int)($line['pallet_count'] ?? 0);
        if (($m[2] === 'WP' && $pallets !== 0) || ($m[2] !== 'WP' && (int)$m[3] !== $pallets)) {
            return null;
        }
        return $m[2].' · FP';
    }

    public static function plan(array $matrix, array $lines, array $orphansByLine): array
    {
        $groups = $zones = $captions = [];
        $oldMatrix = null;
        foreach ($lines as $line) {
            $label = self::rowLabel($line);
            $orphans = $orphansByLine[(int)$line['id']] ?? [];
            if ($label === null || count($orphans) !== 1
                || (int)$line['offer_id'] !== (int)$matrix['offer_id']
                || (int)$line['block_instance_id'] !== (int)$matrix['block_instance_id']
                || (int)$line['tariff_set_id'] < 1
                || (int)$line['tariff_set_id'] !== (int)$matrix['source_tariff_set_id']) {
                return [];
            }
            $cell = $orphans[0];
            $zone = (int)$cell['source_zone_id'];
            $number = (int)$cell['zone_no'];
            $row = (int)$cell['offer_matrix_row_id'];
            $source = (int)$cell['offer_matrix_id'];
            $currency = (string)$cell['currency'];
            if ($zone < 1 || $number < 1 || $row < 1 || $source < 1
                || (int)$line['zone_id'] !== $zone
                || (int)$cell['source_offer_line_id'] !== (int)$line['id']
                || $cell['zone_label'] !== 'Zone '.$number
                || trim((string)$line['to_text']) !== 'Zone '.$number.' · '.$label
                || !preg_match('/^[A-Z]{3}$/D', $currency)
                || $currency !== (string)$matrix['currency']
                || !is_numeric($cell['price']) || !is_numeric($line['net_price'])
                || !is_finite((float)$cell['price']) || !is_finite((float)$line['net_price'])
                || round((float)$cell['price'], 2) !== round((float)$line['net_price'], 2)
                || ($oldMatrix !== null && $oldMatrix !== $source)) {
                return [];
            }
            $oldMatrix = $source;
            if ((isset($zones[$zone]) && $zones[$zone] !== $number)
                || (in_array($number, $zones, true) && !isset($zones[$zone]))
                || (isset($captions[$label]) && $captions[$label] !== $row)) {
                return [];
            }
            $zones[$zone] = $number;
            $captions[$label] = $row;
            $identity = [$label, (int)($line['pallet_count'] ?? 0), trim((string)($line['from_text'] ?? ''))];
            if (!isset($groups[$row])) {
                $groups[$row] = ['identity'=>$identity, 'sort'=>(int)$line['sort_order'], 'cells'=>[]];
            }
            if ($groups[$row]['identity'] !== $identity || isset($groups[$row]['cells'][$zone])) {
                return [];
            }
            $groups[$row]['sort'] = min($groups[$row]['sort'], (int)$line['sort_order']);
            $groups[$row]['cells'][$zone] = ['line'=>$line, 'cell'=>$cell];
        }
        // Sparse grids cannot establish the missing row structure sufficiently.
        if (count($groups) < 2 || count($zones) < 2) { return []; }
        foreach ($groups as $group) {
            if (count($group['cells']) !== count($zones)) { return []; }
        }
        $sorts = array_column($groups, 'sort');
        if (count(array_unique($sorts)) !== count($sorts)) { return []; }
        uasort($groups, static fn(array $a, array $b): int => $a['sort'] <=> $b['sort']);
        return $groups;
    }
}
