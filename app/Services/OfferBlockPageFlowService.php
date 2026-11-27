<?php
declare(strict_types=1);

namespace App\Services;

final class OfferBlockPageFlowService
{
    public static function boolValue(array $row, string $column, array $data = []): bool {
        if (array_key_exists($column, $row)) {
            return (int)$row[$column] === 1;
        }
        return !empty($data[$column]);
    }

    public static function options(): array {
        return [
            'none' => 'Kein Seitenumbruch',
            'before' => 'Neue Seite vor diesem Baustein',
            'after' => 'Neue Seite nach diesem Baustein',
            'before_after' => 'Neue Seite vor und nach diesem Baustein',
        ];
    }

    public static function normalizeMode(?string $mode): string {
        $mode = trim((string)$mode);
        if ($mode === 'auto' || $mode === '') { return 'none'; }
        return array_key_exists($mode, self::options()) ? $mode : 'none';
    }

    public static function defaultKeepTogether(array $block): bool {
        $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
        if (\App\Services\OfferPdfDocumentService::isIntroBlock($block)) {
            return true;
        }
        // Mehrseitige Tabellen-/Modulbausteine dürfen standardmäßig umbrechen.
        // Ein Keep-Together über den gesamten Inhalt kann mPDF in eine Shrink-Schleife bringen.
        if (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block) || in_array($kind, ['freight_spot','ftl_price_list','warehouse_logistics','sea_freight','special_transport'], true)) {
            return false;
        }
        return in_array($kind, ['scale','table','destination','service_options','intermodal_route','logistics_group','contact_group','contact_placeholder'], true);
    }

    public static function mode(array $row, ?array $data = null): string {
        if ($data === null) {
            $data = [];
            if (!empty($row['data_json'])) {
                $decoded = json_decode((string)$row['data_json'], true);
                if (is_array($decoded)) { $data = $decoded; }
            }
        }
        $mode = self::normalizeMode($data['page_break_mode'] ?? null);
        // Rueckwaertskompatibilitaet: alte Checkbox-Werte werden auf den neuen Modus gemappt,
        // solange noch kein expliziter Modus gespeichert wurde.
        if (empty($data['page_break_mode'])) {
            $before = self::boolValue($row, 'page_break_before', $data);
            $after = self::boolValue($row, 'page_break_after', $data);
            // v202: Seite 2 ist als reine Einleitungsseite definiert.
            // Die PDF-Renderlogik erzwingt den Umbruch nach der Einleitung.
            if ($before && $after) { return 'before_after'; }
            if ($before) { return 'before'; }
            if ($after) { return 'after'; }
        }
        return $mode;
    }

    public static function breakBefore(array $row): bool {
        $mode = self::mode($row);
        return in_array($mode, ['before','before_after'], true);
    }

    public static function breakAfter(array $row): bool {
        $mode = self::mode($row);
        return in_array($mode, ['after','before_after'], true);
    }

    public static function keepTogether(array $row, ?array $data = null): bool {
        if ($data === null) {
            $data = [];
            if (!empty($row['data_json'])) {
                $decoded = json_decode((string)$row['data_json'], true);
                if (is_array($decoded)) { $data = $decoded; }
            }
        }
        return array_key_exists('keep_together', $data) ? (bool)$data['keep_together'] : self::defaultKeepTogether($row);
    }

    public static function pageContentHeightMm(): float {
        // Konservative Arbeitsflaeche fuer A4 mit Kopf-/Fußbereich und Standardraendern.
        // Die exakte mPDF-Hoehe ist erst nach dem Rendering sicher; diese Schaetzung entscheidet
        // bewusst eher frueh fuer einen sauberen Umbruch.
        return 247.0;
    }

    public static function textHeightEstimateMm(string $text): float {
        $plain = trim(editorjs_plain_text($text));
        if ($plain === '') { return 0.0; }
        $linesByBreaks = max(1, substr_count($plain, "\n") + 1);
        $linesByLength = max(1, (int)ceil(mb_strlen($plain) / 92));
        return max($linesByBreaks, $linesByLength) * 4.6 + 2.0;
    }

    public static function estimatedBlockHeightMm(array $block, array $data): float {
        $height = 6.0;
        if (\App\Services\OfferPdfDocumentService::showBlockTitle($block) && \App\Services\OfferPdfDocumentService::blockTitle($block) !== '') { $height += 9.0; }
        $height += self::textHeightEstimateMm((string)($block['content'] ?? ''));
        $height += self::textHeightEstimateMm((string)($data['post_content'] ?? ''));

        if (\App\Services\OfferPdfDocumentService::isIntroBlock($block)) {
            // Signaturblock realistisch, aber nicht überkonservativ schätzen.
            // Die vorige 48-mm-Pauschale erzeugte häufig eine künstlich leere Seite 2.
            $height += 34.0;
        } elseif (\App\Services\OfferBlockEditorRegistry::isFreightMatrix($block)) {
            $height += 92.0;
        } else {
            $kind = \App\Services\OfferBlockEditorRegistry::kind($block);
            if ($kind === 'scale') {
                $height += 12.0 + max(1, count($data['scale_rows'] ?? [])) * 7.0;
            } elseif ($kind === 'table') {
                $height += 12.0 + max(1, count($data['table_rows'] ?? [])) * 7.0;
            } elseif ($kind === 'destination') {
                $height += 36.0;
            } elseif ($kind === 'service_options') {
                $height += 12.0 + max(1, count($data['service_options'] ?? [])) * 8.0;
            } elseif ($kind === 'warehouse_logistics') {
                $height += 75.0;
            } elseif ($kind === 'freight_spot') {
                $height += 18.0 + max(1, count($data['spot_rows'] ?? [])) * 7.0;
            } elseif ($kind === 'sea_freight') {
                $sea = \App\Services\SeaFreightOfferService::effectiveData($data['sea_freight'] ?? $data);
                $height += 24.0 + max(1, count($sea['relations'] ?? [])) * 34.0;
            } elseif ($kind === 'special_transport') {
                $special = \App\Services\SpecialTransportOfferService::forBlock($block, $data);
                $height += 30.0 + max(1, count($special['transports'])) * 32.0;
            } elseif ($kind === 'logistics_group') {
                $height += 120.0;
            }
        }
        return min(self::pageContentHeightMm() + 40.0, max(8.0, $height));
    }

    public static function shouldAutoPageBreak(array $block, array $data, float $remainingMm): bool {
        // Automatische Seitenumbruch-Logik wurde entfernt. Es gelten nur noch manuelle Seitenumbrueche.
        return false;
    }

    public static function remainingAfterBlock(float $remainingMm, float $blockHeightMm): float {
        $pageHeight = self::pageContentHeightMm();
        if ($blockHeightMm >= $pageHeight) { return $pageHeight - 20.0; }
        $remaining = $remainingMm - $blockHeightMm;
        return $remaining < 18.0 ? $pageHeight : $remaining;
    }
}
