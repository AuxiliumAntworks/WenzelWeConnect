<?php
declare(strict_types=1);
namespace App\Services;

/** Offer-local alternatives; placement follows the immutable offer/block version. */
final class OfferAdditionalTransitService
{
    public static function catalog(array $block, array $data = []): array
    {
        $country = OfferLogisticsContextService::recipientCountryForLogisticsChild((int)($block['offer_id'] ?? 0), (int)($block['id'] ?? 0));
        $services = OfferServiceOptionsService::filterServicesByType(
            OfferServiceOptionsService::filterServicesForAdditionalContext(
                OfferServiceOptionsService::filterServicesByRecipientCountry(OfferServiceCatalogSnapshot::services($data, true), $country), $block
            ), 'transit_time'
        );
        return array_map(static fn(array $item): array => OfferServiceOptionsService::normalizeItem($item) + ['source_service_id'=>(int)$item['id']], $services);
    }

    private static function applicable(array $block, array $items): array
    {
        if (!$items) return [];
        $country = OfferLogisticsContextService::recipientCountryForLogisticsChild((int)($block['offer_id'] ?? 0), (int)($block['id'] ?? 0));
        $items = OfferServiceOptionsService::filterServicesForAdditionalContext(
            OfferServiceOptionsService::filterServicesByRecipientCountry($items, $country), $block
        );
        $selected = self::includedServiceId($block);
        return array_values(array_filter($items, static fn(array $item): bool => (int)($item['source_service_id'] ?? 0) !== $selected));
    }

    private static function includedServiceId(array $block): int
    {
        if (OfferServiceOptionsService::isTransitTimeBlock($block)) {
            $items = OfferServiceOptionsService::baseOutputItems($block, OfferBlockDataService::effectiveInstanceData($block));
            return (int)($items[0]['id'] ?? 0);
        }
        $blocks = OfferLogisticsContextService::blocksForOffer((int)($block['offer_id'] ?? 0));
        $parent = OfferLogisticsContextService::parentForChild($blocks, (int)($block['id'] ?? 0));
        $transitBlocks = $parent ? (OfferLogisticsContextService::groupSections($blocks, $parent)['transit'] ?? [])
            : array_filter($blocks, [OfferServiceOptionsService::class, 'isTransitTimeBlock']);
        foreach ($transitBlocks as $transitBlock) {
            $items = OfferServiceOptionsService::baseOutputItems($transitBlock, OfferBlockDataService::effectiveInstanceData($transitBlock));
            return (int)($items[0]['id'] ?? 0);
        }
        return 0;
    }

    public static function forEditing(array $block, array $data): array
    {
        if (!OfferServiceSections::ownsOptionalTransit($block)) return [];
        $block = OfferAdditionalServiceFilter::withData($block, $data);
        $items = is_array($data['additional_transit_options'] ?? null) ? $data['additional_transit_options'] : self::catalog($block, $data);
        return self::applicable($block, $items);
    }

    public static function forOutput(array $block, array $data): array
    {
        // The filtered catalog is also the PDF default. An explicit snapshot,
        // including an empty one, preserves offer edits and removals.
        return self::forEditing($block, $data);
    }

    public static function resolvePdfDescriptions(array $block, array $offer, ?int $userId): array
    {
        // Seit 25.11.2026 (Variablenauswahl an jeder Leistungsbeschreibung) auch Zusatzleistungen, Zuschläge
        // und Laufzeiten; Beschreibungen ohne Variable bleiben unberührt (Editor.js-JSON allein löst nichts aus).
        foreach ($block['_serviceItems'] ?? [] as $index => $item) {
            if ((int)($item['source_service_id'] ?? 0) > 0 || preg_match('/\{\{?[A-Za-z_]/', (string)($item['description'] ?? '')) === 1) {
                $block['_serviceItems'][$index]['description'] = OfferTextVariableService::replace(
                    (string)($item['description'] ?? ''), $offer, (int)$offer['id'], $userId
                );
            }
        }
        return $block;
    }

    public static function pageBreakFromPost(array $block, array $data, array $post): bool
    {
        $existing = !empty($data['additional_transit_page_break_before']);
        if (!OfferServiceSections::ownsOptionalTransit($block)
            || !array_key_exists('additional_transit_page_break_before', $post)) return $existing;
        $value = $post['additional_transit_page_break_before'];
        if (!is_scalar($value) || !in_array((string)$value, ['0', '1'], true)) {
            throw new \RuntimeException('Ungültiger Seitenumbruch für weitere Laufzeiten.');
        }
        return (string)$value === '1';
    }

    public static function fromPost(array $block, array $data, array $post): ?array
    {
        $stored = is_array($data['additional_transit_options'] ?? null) ? $data['additional_transit_options'] : null;
        if (!OfferServiceSections::ownsOptionalTransit($block)
            || (!array_key_exists('additional_transit_present', $post)
                && !array_key_exists('transit_title', $post)
                && !array_key_exists('transit_removed_ids', $post))) return $stored;
        $available = self::forEditing($block, $data);
        $allowed = array_column($available, null, 'source_service_id');
        $removed = [];
        $removedIds = $post['transit_removed_ids'] ?? [];
        if (!is_array($removedIds)) throw new \RuntimeException('Ungültige entfernte Laufzeiten.');
        foreach ($removedIds as $id) {
            if (!is_scalar($id) || !ctype_digit((string)$id) || !isset($allowed[(int)$id])) {
                throw new \RuntimeException('Die entfernte Laufzeit passt nicht mehr zur Logistik-Gruppe. Bitte den Baustein neu öffnen.');
            }
            $removed[(int)$id] = true;
        }
        $titles = $post['transit_title'] ?? [];
        if (!is_array($titles)) throw new \RuntimeException('Ungültige Laufzeiten.');
        foreach ($titles as $id => $title) {
            if (!isset($allowed[$id])) throw new \RuntimeException('Die Laufzeit passt nicht mehr zur Logistik-Gruppe. Bitte den Baustein neu öffnen.');
        }
        $scalePresent = $post['additional_transit_scale_present'] ?? [];
        $scaleRows = $post['additional_transit_scale_rows'] ?? [];
        if (!is_array($scalePresent) || !is_array($scaleRows)) throw new \RuntimeException('Ungültige Staffelzeilen der Laufzeiten.');
        $parameterTexts = OfferServiceParameterTexts::current();
        $updated = [];
        foreach ($allowed as $id => $item) {
            if (isset($removed[$id])) continue;
            if (!array_key_exists($id, $titles)) continue; // Preserve omitted values, including older open forms.
            foreach (['title','transit_time','description','price_mode','price_value','minimum_value'] as $field) {
                if (!isset($post['transit_'.$field]) || !is_array($post['transit_'.$field]) || !array_key_exists($id, $post['transit_'.$field]) || !is_scalar($post['transit_'.$field][$id])) throw new \RuntimeException('Unvollständige Laufzeit.');
                $item[$field] = trim((string)$post['transit_'.$field][$id]);
            }
            if ($item['title'] === '') throw new \RuntimeException('Bitte einen Titel für die Laufzeit eingeben.');
            $submittedTexts = OfferServiceParameterTexts::snapshot(is_array($post['transit_price_texts'] ?? null) ? ($post['transit_price_texts'][$id] ?? null) : null);
            $item['price_texts'] = OfferServiceParameterTexts::snapshot($item['price_texts'] ?? null) + $submittedTexts + $parameterTexts;
            if (!OfferServiceOptionsService::priceModeAllowed($item['price_mode'], $item['price_texts'])) throw new \RuntimeException('Ungültige Preisart.');
            foreach (['price_value','minimum_value'] as $field) {
                $number = str_replace([' ', ','], ['', '.'], $item[$field]);
                if ($item['price_mode'] !== 'on_request' && $number !== '' && (!is_numeric($number) || !is_finite((float)$number))) throw new \RuntimeException('Bitte einen gültigen Laufzeitpreis eingeben.');
            }
            // Staffel nur mit Präsenzmarker übernehmen; ältere offene Formulare behalten die gespeicherten Zeilen.
            if (array_key_exists($id, $scalePresent)) {
                if (array_key_exists($id, $scaleRows) && !is_array($scaleRows[$id])) throw new \RuntimeException('Ungültige Staffelzeilen der Laufzeit.');
                $item['scale_rows'] = OfferTransitScaleService::rows($scaleRows[$id] ?? []);
            }
            $updated[$id] = OfferServiceOptionsService::normalizeItem($item) + ['source_service_id'=>(int)$id];
        }
        $result = [];
        foreach ($stored ?? self::catalog($block, $data) as $item) {
            $id = (int)($item['source_service_id'] ?? 0);
            if (isset($removed[$id])) continue;
            $result[] = $updated[$id] ?? $item;
            unset($updated[$id]);
        }
        return array_merge($result, array_values($updated));
    }
}
