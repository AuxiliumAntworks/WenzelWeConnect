<?php
declare(strict_types=1);

namespace App\Views;

final class OfferBlockRenderer
{
    /** @param ?callable(string):string $richText Variablen-Textrenderer des Angebots (derzeit für Intermodal-Relationstexte) */
    public static function structuredHtml(array $block, array $data, array $pdfLayout = [], ?callable $richText = null): string {
        $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
        if ($kind === 'acceptance_signature') { return OfferAcceptanceSignatureRenderer::html((string)($block[OfferAcceptanceSignatureRenderer::PARTY_KEY] ?? '')); }
        if ($kind === 'ftl_price_list') { return FtlPriceListRenderer::html($data['ftl_price_list'] ?? []); }
        if ($kind === 'warehouse_logistics') { return \App\Views\OfferWarehouseRenderer::pdfHtml($data); }
        if ($kind === 'intermodal_route') { return \App\Services\IntermodalRenderer::pdfHtml($data['intermodal'] ?? $data, $richText); }
        if ($kind === 'sea_freight') { return \App\Services\SeaFreightRenderer::pdfHtml($data['sea_freight'] ?? $data); }
        if ($kind === 'special_transport') { return SpecialTransportPdfRenderer::html(\App\Services\SpecialTransportOfferService::forBlock($block, $data), $richText); }
        if ($kind === 'contact_placeholder') {
            $source = \App\Services\OfferContactBlockService::placeholderSource($block, $data);
            if ($source === 'company_contact' && method_exists(\App\Views\OfferContactRenderer::class, 'companyPdfHtml')) {
                return \App\Views\OfferContactRenderer::companyPdfHtml($block['_contactPresentation']['company']);
            }
            if ($source === 'contact_persons') {
                return \App\Views\OfferContactRenderer::personsPdfHtml($block['_contactPresentation']['persons'] ?? []);
            }
            if ($source === 'booking_contact') {
                return \App\Views\OfferContactRenderer::bookingPdfHtml($block['_contactPresentation']['booking'] ?? [], $data);
            }
            return '';
        }
        if ($kind === 'freight_spot') {
            return \App\Views\OfferFreightSpotRenderer::html($data, null, (string)($pdfLayout['colli_layout'] ?? 'legacy'));
        }
        if ($kind === 'destination') { return \App\Views\OfferDestinationRenderer::pdfHtml($data, $block['_destinationPresentation'] ?? []); }
        if ($kind === 'service_options') { return \App\Views\OfferServiceOptionsRenderer::pdfHtml($block, $block['_serviceItems'] ?? \App\Services\OfferServiceOptionsService::normalizeOptions($data), $block['_serviceCountryOptions'] ?? []); }
        if ($kind === 'scale') {
            $rows = $data['scale_rows'] ?? [];
            // v221: Kein automatischer Treibstoff-Fallback in der PDF-Ausgabe.
            // Wenn der Angebotsbaustein leer ist, bleibt die Staffel leer. Zentrale
            // Treibstoffwerte werden nur beim Einfügen neuer Instanzen als Startwert kopiert.
            $rows = is_array($rows) ? \App\Services\OfferBlockDataService::normalizeScaleRowsForOutput($rows) : [];
            if (!$rows) {
                return '';
            }
            $headers = \App\Services\OfferBlockDataService::scaleHeadersForOutput($data, $block);
            $headerDivider = \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)
                || \App\Services\OfferBlockEditorRegistry::isAdditionalCosts($block)
                || \App\Services\OfferBlockEditorRegistry::isLengthSurcharge($block);
            $headerRowDivider = \App\Services\OfferBlockEditorRegistry::codeValue($block) === 'surcharge.svs';
            $compactRows = \App\Services\OfferBlockEditorRegistry::hasCompactPdfRows($block);
            $rightAlignedColumns = \App\Services\OfferBlockEditorRegistry::isLengthSurcharge($block) ? [2] : [];
            $flushLeft = \App\Services\OfferBlockEditorRegistry::hasFlushLeftPdfRows($block);
            $fuelNotesFullWidth = \App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block);
            $html = (new ViewRenderer())->render('offers/blocks/table-pdf', compact('headers', 'rows', 'headerDivider', 'headerRowDivider', 'compactRows', 'fuelNotesFullWidth', 'flushLeft', 'rightAlignedColumns'));
            if (\App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)) {
                $html .= self::additionalInfoHtml($data);
            }
            return $html;
        }
        if ($kind === 'table') {
            $headers = $data['table_headers'] ?? [];
            $rows = $data['table_rows'] ?? [];
            if (!is_array($headers) || !$headers || !is_array($rows)) {
                return '';
            }
            $headerDivider = \App\Services\OfferBlockEditorRegistry::isAdditionalCosts($block)
                || \App\Services\OfferBlockEditorRegistry::isLengthSurcharge($block);
            $compactRows = \App\Services\OfferBlockEditorRegistry::hasCompactPdfRows($block);
            $rightAlignedColumns = \App\Services\OfferBlockEditorRegistry::isLengthSurcharge($block) ? [2] : [];
            $flushLeft = \App\Services\OfferBlockEditorRegistry::hasFlushLeftPdfRows($block);
            return (new ViewRenderer())->render('offers/blocks/table-pdf', compact('headers', 'rows', 'headerDivider', 'compactRows', 'flushLeft', 'rightAlignedColumns'));
        }
        return '';
    }

    public static function structuredPlain(array $block, array $data): string {
        $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
        if ($kind === 'acceptance_signature') { return OfferAcceptanceSignatureRenderer::plain((string)($block[OfferAcceptanceSignatureRenderer::PARTY_KEY] ?? '')); }
        if ($kind === 'ftl_price_list') { return FtlPriceListRenderer::plain($data['ftl_price_list'] ?? []); }
        if ($kind === 'sea_freight') { return \App\Services\SeaFreightRenderer::plain($data['sea_freight'] ?? $data); }
        if ($kind === 'special_transport') { return SpecialTransportPdfRenderer::plain(\App\Services\SpecialTransportOfferService::forBlock($block, $data)); }
        if ($kind === 'destination') { return \App\Views\OfferDestinationRenderer::plain($data, $block['_destinationPresentation']['countries'] ?? []); }
        if ($kind === 'service_options') { return \App\Views\OfferServiceOptionsRenderer::plain($block, $block['_serviceItems'] ?? \App\Services\OfferServiceOptionsService::normalizeOptions($data), $block['_serviceCountryOptions'] ?? []); }
        if ($kind === 'scale') {
            $rows = $data['scale_rows'] ?? [];
            // v221: Kein automatischer Treibstoff-Fallback in Plain-/Suchtext-Ausgabe.
            $rows = is_array($rows) ? \App\Services\OfferBlockDataService::normalizeScaleRowsForOutput($rows) : [];
            if (!$rows) { return ''; }
            $headers = \App\Services\OfferBlockDataService::scaleHeadersForOutput($data, $block);
            $out = [implode(' | ', array_map('strval', $headers))];
            foreach ($rows as $row) {
                if (!is_array($row)) { continue; }
                $line = [];
                foreach ($headers as $i => $header) {
                    $line[] = (string)($row[$i] ?? '');
                }
                $out[] = trim(implode(' | ', array_filter($line, fn($v) => trim($v) !== '')));
            }
            $plain = implode("\n", array_filter($out));
            if (\App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)) {
                $extra = self::additionalInfoPlain($data);
                if ($extra !== '') { $plain .= "\n\n" . $extra; }
            }
            return $plain;
        }
        if ($kind === 'table') {
            $headers = $data['table_headers'] ?? [];
            $rows = $data['table_rows'] ?? [];
            if (!is_array($headers) || !$headers || !is_array($rows)) { return ''; }
            $out = [implode(' | ', array_map('strval', $headers))];
            foreach ($rows as $row) {
                if (is_array($row)) { $out[] = implode(' | ', array_map('strval', $row)); }
            }
            return implode("\n", $out);
        }
        return '';
    }

    public static function contentShouldRenderInPdf(array $block, array $data): bool {
        $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
        if ($kind === 'contact_placeholder') {
            return false;
        }
        if ($kind === 'free_text') {
            return true;
        }
        $content = trim((string)($block['content'] ?? ''));
        if ($content === '') {
            return false;
        }
        // Wenn ein alter Freitext beim Datentypwechsel als strukturierte Daten übernommen wurde,
        // soll er im PDF nicht zusätzlich vor der Tabelle/Struktur ausgegeben werden.
        if ($kind === 'scale') {
            // v218: Treibstoffzuschläge brauchen freien Einleitungs-/Ausleitungstext im PDF.
            // Der Text darf nicht unterdrückt werden, nur weil der Baustein zusätzlich
            // eine strukturierte Staffel-Tabelle hat. Unterdrückt wird nur reiner
            // Pipe-Staffel-Importtext, damit keine doppelte Tabelle entsteht.
            if (\App\Services\OfferBlockEditorRegistry::isFuelSurcharge($block)) {
                return !\App\Services\OfferBlockDataService::scaleContentLooksLikeOnlyRows($content);
            }
            $rowsFromContent = \App\Services\OfferBlockTextParser::rowsFromText($content);
            if ($rowsFromContent && !empty($data['scale_rows']) && \App\Services\OfferBlockDataService::scaleContentLooksLikeOnlyRows($content)) {
                return false;
            }
        }
        return true;
    }

    public static function additionalInfoHtml(array $data): string {
        $items = \App\Services\OfferBlockDataService::additionalInfoItems($data);
        if (!$items) { return ''; }
        return (new ViewRenderer())->render('offers/blocks/additional-info', compact('items'));
    }

    public static function additionalInfoPlain(array $data): string {
        $items = \App\Services\OfferBlockDataService::additionalInfoItems($data);
        if (!$items) { return ''; }
        $lines = [];
        foreach ($items as $item) {
            $lines[] = (string)$item[0] . ': ' . (string)$item[1];
        }
        return implode("\n", $lines);
    }

    public static function editStatusBadge(?string $status): string {
        $status = \App\Services\OfferBlockEditStatusService::normalize($status);
        return match ($status) {
            'complete' => '<span class="uk-label w-badge-active">fertig</span>',
            'skipped' => '<span class="uk-label w-badge-disabled">übersprungen</span>',
            default => '<span class="uk-label w-badge-locked">offen</span>',
        };
    }
}
