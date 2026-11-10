<?php
declare(strict_types=1);

namespace App\Views;

final class OfferServiceOptionsRenderer
{
    public static function priceModeOptionsHtml(string $selected, ?array $texts = null): string {
        $html = '';
        foreach (($texts ?? \App\Services\OfferServiceParameterTexts::current()) as $value => $definition) {
            $label = $definition['label'];
            $html .= '<option value="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"'.selected($selected, $value).'>'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
        }
        return $html;
    }

    public static function runtimeLabel(array $item): string {
        $runtime = trim((string)($item['transit_time'] ?? ''));
        return $runtime !== '' ? $runtime : 'gemäß Vereinbarung';
    }

    public static function scalePreview(array $item): string {
        $rows = \App\Services\OfferServiceOptionsService::scaleRowsNormalize($item['scale_rows'] ?? ($item['scale_json'] ?? []));
        if (!$rows) { return ''; }
        $parts = [];
        foreach (array_slice($rows, 0, 2) as $row) {
            $line = trim(implode(' · ', array_filter([
                (string)($row['label'] ?? ''),
                (string)($row['runtime'] ?? ''),
                (string)($row['price'] ?? ''),
                (string)($row['note'] ?? ''),
            ], static fn($v) => trim((string)$v) !== '')));
            if ($line !== '') { $parts[] = $line; }
        }
        if (count($rows) > 2) { $parts[] = '+' . (count($rows) - 2) . ' weitere'; }
        return implode('; ', $parts);
    }

    public static function scaleRowsPdfHtml(array $item, float $baseFontSize, float $smallFontSize, bool $transit = false): string {
        $rows = \App\Services\OfferServiceOptionsService::scaleRowsNormalize($item['scale_rows'] ?? ($item['scale_json'] ?? []));
        if (!$rows) { return ''; }

        // v430: Staffel-/Laufzeitdaten nutzen die volle PDF-Breite.
        // Keine Hintergründe, keine Icons, keine grünen Innenlinien. Die Struktur entsteht
        // über Typografie, Weißraum und drei gleich breite Informationsspalten.
        // Die gewählte Laufzeit erhält explizit die kompaktere Labelhierarchie und eine neutrale Trennlinie.
        $titleFont = max(7.3, $baseFontSize - ($transit ? 1.0 : 0.25));
        $textFont = max(6.8, $smallFontSize - 0.15);
        $noteFont = max(6.3, $textFont - 0.35);
        return (new ViewRenderer())->render('offers/service-options/scale-pdf', compact('rows', 'titleFont', 'textFont', 'noteFont', 'transit'));
    }

    public static function descriptionHtml(?string $description, array $options = []): string {
        $description = trim((string)$description);
        if ($description === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($description)) {
            $opts = $options;
            if (!isset($opts['unordered_list_icon_src']) && is_callable('App\\Services\\StoredAssetService::branding')) {
                $opts['unordered_list_icon_src'] = \App\Services\OfferPdfSettingsService::listIconSource();
            }
            if (!isset($opts['unordered_list_icon_size_mm']) && is_callable('App\\Services\\SettingsReader::offer')) {
                $opts['unordered_list_icon_size_mm'] = \App\Services\OfferPdfSettingsService::listIconSizeMm();
            }
            return editorjs_html($description, $opts);
        }
        return nl2br(htmlspecialchars($description, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    public static function descriptionPlain(?string $description): string {
        $description = trim((string)$description);
        if ($description === '') { return ''; }
        if (function_exists('editorjs_is_json') && editorjs_is_json($description)) {
            return editorjs_plain_text($description);
        }
        return $description;
    }

    public static function referenceLabel(array $item): string {
        $linkedId = (int)($item['linked_service_option_id'] ?? 0);
        if ($linkedId > 0) {
            $linked = \App\Services\OfferServiceCatalogService::byId($linkedId);
            if ($linked && trim((string)($linked['title'] ?? '')) !== '') {
                return 'zzgl. ' . trim((string)$linked['title']);
            }
        }
        $note = trim((string)($item['price_note'] ?? ''));
        return $note;
    }

    public static function priceDisplay(mixed $value): string {
        $fixed = \App\Services\OfferServiceOptionsService::priceToTwoDecimals($value);
        return $fixed === '' ? '' : str_replace('.', ',', $fixed);
    }

    public static function priceLabel(array $item, ?string $capturedReference = null): string {
        $mode = (string)($item['price_mode'] ?? 'absolute');
        $value = \App\Services\OfferServiceOptionsService::priceToTwoDecimals($item['price_value'] ?? '');
        $displayValue = self::priceDisplay($value);
        $texts = \App\Services\OfferServiceParameterTexts::snapshot($item['price_texts'] ?? null);
        if (str_starts_with($mode, 'custom_') && !isset($texts[$mode])) throw new \DomainException('Textstand des eigenen Leistungsparameters fehlt.');
        $template = $texts[$mode]['text'] ?? $texts['absolute']['text'];
        $label = $mode !== 'on_request' && $value === '' ? 'kein Aufpreis' : str_replace('{betrag}', $displayValue, $template);
        if ($value !== '' && \App\Services\OfferServiceOptionsService::isPercentage($mode)) {
            $minimum = \App\Services\OfferServiceOptionsService::priceToTwoDecimals($item['minimum_value'] ?? '');
            if ($minimum !== '') { $label .= ', mind. € ' . self::priceDisplay($minimum); }
        }
        $reference = $capturedReference ?? self::referenceLabel($item);
        if ($reference !== '') { $label .= ' ' . $reference; }
        $note = trim((string)($item['price_note'] ?? ''));
        if ((int)($item['linked_service_option_id'] ?? 0) > 0 && $note !== '' && $note !== $reference) { $label .= ' · ' . $note; }
        return $label;
    }

    public static function countriesLabel(array $item, array $options = []): string {
        $codes = $item['countries'] ?? [];
        if (!is_array($codes) || !$codes) { return 'alle Länder'; }
        $labels = [];
        foreach ($codes as $code) {
            $code = strtoupper(trim((string)$code));
            if ($code === '') { continue; }
            $labels[] = $options[$code] ?? $code;
        }
        return $labels ? implode(', ', $labels) : 'alle Länder';
    }

    public static function pdfHtml(array $block, array $items, array $countryOptions = []): string {
            $items = array_values(array_filter($items, static fn($item) => trim((string)($item['title'] ?? '')) !== '' || trim((string)($item['description'] ?? '')) !== '' || trim((string)($item['price_value'] ?? '')) !== '' || !empty($item['countries'])));
            if (!$items) { return ''; }

            $additionalTransitPageBreak = !empty(\App\Services\OfferBlockDataService::effectiveInstanceData($block)['additional_transit_page_break_before']);
            return (new ViewRenderer())->render('offers/service-options/pdf', compact('block', 'items', 'countryOptions', 'additionalTransitPageBreak'));
    }

    /** Separate native-PDF paragraphs at the same boundary as the HTML renderer. */
    public static function plainPages(array $block, array $items, array $countryOptions = []): array
    {
        $data = \App\Services\OfferBlockDataService::effectiveInstanceData($block);
        if (!\App\Services\OfferServiceSections::ownsOptionalTransit($block)
            || empty($data['additional_transit_page_break_before'])) return [self::plain($block, $items, $countryOptions)];
        $additional = array_filter($items, static fn(array $item): bool => (int)($item['source_service_id'] ?? 0) <= 0);
        $transit = array_filter($items, static fn(array $item): bool => (int)($item['source_service_id'] ?? 0) > 0);
        if (\App\Services\OfferServiceOptionsService::isTransitTimeBlock($block) && $additional && $transit) {
            return [self::plain($block, $additional, $countryOptions), self::plain($block, $transit, $countryOptions)];
        }
        $text = self::plain($block, $items, $countryOptions);
        // The saved option remains a break before transit, now the first section.
        // An empty first paragraph lets the caller break after the existing block introduction.
        return self::plain($block, $additional, $countryOptions) !== '' && self::plain($block, $transit, $countryOptions) !== ''
            ? ['', $text]
            : [$text];
    }

    public static function plain(array $block, array $items, array $countryOptions = []): string {
            $out = [];
            if (\App\Services\OfferServiceOptionsService::isAdditionalServicesBlock($block)) {
                $groups = \App\Services\OfferServiceOptionsService::pdfGroups($items);
                $items = array_merge(...array_values($groups));
            }
            $transitHeadingWritten = false;
            $surchargeHeadingWritten = false;
            foreach ($items as $item) {
                if (trim((string)($item['title'] ?? '')) === '' && trim((string)($item['description'] ?? '')) === '' && trim((string)($item['price_value'] ?? '')) === '' && empty($item['countries'])) { continue; }
                $lines = [];
                if (\App\Services\OfferServiceSections::ownsOptionalTransit($block)
                    && (int)($item['source_service_id'] ?? 0) > 0 && !$transitHeadingWritten) {
                    $out[] = 'Weitere Laufzeiten';
                    $transitHeadingWritten = true;
                }
                if (\App\Services\OfferServiceOptionsService::isAdditionalServicesBlock($block)
                    && !\App\Services\OfferServiceSections::isSurcharge($block)
                    && ($item['service_type'] ?? '') === 'surcharge'
                    && (int)($item['source_service_id'] ?? 0) <= 0 && !$surchargeHeadingWritten) {
                    $out[] = 'Zuschläge';
                    $surchargeHeadingWritten = true;
                }
                if (trim((string)$item['title']) !== '') { $lines[] = (string)$item['title']; }
                if (trim((string)$item['description']) !== '') { $lines[] = self::descriptionPlain((string)$item['description']); }
                if (trim((string)($item['transit_time'] ?? '')) !== '') { $lines[] = 'Laufzeit: '.trim((string)$item['transit_time']); }
                $lines[] = (!empty($item['included']) ? 'Status: im Angebot enthalten · kein Aufpreis' : 'Aufpreis: ' . self::priceLabel($item));
                foreach (\App\Services\OfferServiceOptionsService::scaleRowsNormalize($item['scale_rows'] ?? ($item['scale_json'] ?? [])) as $scale) {
                    $lines[] = implode(' · ', array_filter($scale, static fn($value) => $value !== ''));
                }
                foreach ((array)($item[\App\Services\IntermodalServiceSurcharge::AMOUNTS_KEY] ?? []) as $amountLine) {
                    if (is_array($amountLine)) { $lines[] = trim((string)($amountLine['label'] ?? '')).': '.trim((string)($amountLine['amount'] ?? '')); }
                }
                $lines[] = 'Gültig für Länder: ' . self::countriesLabel($item, $countryOptions);
                $out[] = implode("\n", $lines);
            }
            return implode("\n\n", $out);
    }

    public static function optionsFormHtml(array $model): string
    {
        $prefix=(string)($model['prefix'] ?? 'service');
        $view = $model['view'];
        unset($model['view']);
        if ($view === 'edit-form') {
            $model['uid'] = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $prefix).'_'.substr(md5($prefix.microtime(true)), 0, 8);
        }
        $renderer = new ViewRenderer();
        $filters = isset($model['serviceFilters']) ? $renderer->render('offers/service-options/filters', $model) : '';
        $html = $filters.$renderer->render('offers/service-options/'.$view, $model);
        if (array_key_exists('additionalTransitItems', $model)) {
            $html .= $renderer->render('offers/service-options/additional-transit', $model);
        }
        return $html;
    }

    public static function rowHtml(array $item, int|string $index, string $prefix, bool $accordion = false, array $referenceServices = [], bool $relationCalculation = false): string
    {
        return (new ViewRenderer())->render('offers/service-options/row', compact('item', 'index', 'prefix', 'accordion', 'referenceServices', 'relationCalculation'));
    }

    /** Auswahl „Berechnung“ für Zuschläge der Leistungsgruppe Intermodal (Katalog und Angebotskopie). */
    public static function relationCalculationOptionsHtml(mixed $selected): string
    {
        $selected = \App\Services\IntermodalServiceSurcharge::normalize($selected);
        $html = '';
        foreach (\App\Services\IntermodalServiceSurcharge::OPTIONS as $value => $label) {
            $html .= '<option value="'.htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"'.($selected === $value ? ' selected' : '').'>'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</option>';
        }
        return $html;
    }
}
