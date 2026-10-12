<?php
declare(strict_types=1);
namespace App\Services;

/** Offer-local scale rows, keyed by the included transit service. */
final class OfferTransitScaleService
{
    public static function rows(mixed $rows): array
    {
        if (!is_array($rows)) { return []; }
        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row)) { continue; }
            $values = [];
            foreach (['label', 'runtime', 'price', 'note'] as $key) {
                $values[$key] = is_scalar($row[$key] ?? '') ? (string)($row[$key] ?? '') : '';
            }
            $clean[] = $values;
        }
        return OfferServiceOptionsService::scaleRowsNormalize($clean);
    }

    public static function overrides(array $data): array
    {
        $out = [];
        foreach (is_array($data['transit_scale_overrides'] ?? null) ? $data['transit_scale_overrides'] : [] as $id => $rows) {
            if (ctype_digit((string)$id) && (int)$id > 0 && is_array($rows)) { $out[(int)$id] = self::rows($rows); }
        }
        return $out;
    }

    public static function apply(array $service, array $data): array
    {
        $overrides = self::overrides($data);
        $id = (int)($service['id'] ?? 0);
        if (array_key_exists($id, $overrides)) { $service['scale_rows'] = $overrides[$id]; }
        return $service;
    }

    public static function fromPost(array $block, array $existing, array $post): array
    {
        $overrides = self::overrides($existing);
        if (!OfferServiceOptionsService::isTransitTimeBlock($block)) { return $overrides; }
        $id = (int)($post['selected_service_id'] ?? OfferServiceOptionsService::selectedServiceIdFromData($existing));
        $originals = $post['transit_scale_original'] ?? [];
        if ($id < 1 || !is_array($originals) || !is_string($originals[$id] ?? null)) { return $overrides; }
        $original = json_decode($originals[$id], true);
        if (!is_array($original)) { return $overrides; }
        $posted = $post['transit_scale_rows'] ?? [];
        $rows = self::rows(is_array($posted) ? ($posted[$id] ?? []) : []);
        // A normal save or an old open form must not freeze or reset catalog data.
        if ($rows !== self::rows($original)) { $overrides[$id] = $rows; }
        return $overrides;
    }
}
