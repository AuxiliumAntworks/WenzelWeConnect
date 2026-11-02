<?php
declare(strict_types=1);

namespace App\Views;

/** Formats prepared freight matrices without database or request access. */
final class OfferFreightPdfRenderer
{
    /** @deprecated Compatibility for older callers during a staged file upload. */
    public static function groupHasWp(array $group): bool {
        return false;
    }

    /** @deprecated The automatic WP legend has been retired. */
    public static function wpLegendItem(): string {
        return '';
    }

    public static function price(float $value, string $currency = 'EUR'): string {
        return \App\Views\TextDisplay::price($value);
    }

    public static function metaLines(array $meta): array {
        $leading = [];
        $primary = [];
        $secondary = [];
        foreach ($meta as $item) {
            $text = trim((string)$item);
            if ($text === '') { continue; }
            if (str_starts_with($text, 'Zonenmodell:')) { continue; }
            if (str_starts_with($text, 'Lademittel:')) {
                $pallet = trim(substr($text, strlen('Lademittel:')));
                if ($pallet !== '') { $primary[] = $pallet; }
                continue;
            }
            if (str_starts_with($text, 'Gewicht:')) {
                $primary[] = $text;
                continue;
            }
            if (str_starts_with($text, 'Abmessungen:') || str_starts_with($text, 'Palettenhöhe:') || str_starts_with($text, 'Stapelbar:')) {
                $secondary[] = $text;
                continue;
            }
            $leading[] = $text;
        }
        if ($primary) { $leading[] = implode(', ', $primary); }
        if ($secondary) { $leading[] = implode(', ', $secondary); }
        return $leading;
    }

    public static function metaHtml(array $meta): string {
        $lines = self::metaLines($meta);
        if (!$lines) { return ''; }
        return implode('<br>', array_map(static fn($line) => htmlspecialchars($line), $lines));
    }

    public static function html(array $prepared, ?string $templateKind = null, ?array $spacingTiers = null): string {
        require_once dirname(__DIR__).'/Helpers/helpers.php';
        $groups = $prepared['groups'];
        $blockData = $prepared['block_data'];
        // v1027: Oberhalb der PDF-Matrix werden ausschließlich die im Angebot
        // gespeicherten Matrix-Grunddaten ausgegeben. Stammdaten aus dem Baustein,
        // der Tarifmatrix oder dem Lademittel werden hier bewusst nicht beigemischt.
        $basisPalletCode = trim((string)($blockData['freight_matrix_basis_pallet_type_code'] ?? ''));
        $basisPallet = trim((string)($blockData['freight_matrix_basis_pallet_type_name'] ?? ''));
        $basisDimensions = \App\Services\FreightMatrixFormatService::palletDimensionsLabel(
            $blockData['freight_matrix_basis_pallet_length_cm'] ?? '',
            $blockData['freight_matrix_basis_pallet_width_cm'] ?? ''
        );
        $basisHeight = \App\Services\FreightMatrixFormatService::palletHeightLabel($blockData['freight_matrix_basis_pallet_height_cm'] ?? '');
        $basisStackable = \App\Services\FreightMatrixFormatService::stackableLabel($blockData['freight_matrix_basis_stackable'] ?? '');
        $basisWeightFrom = trim((string)($blockData['freight_matrix_basis_weight_from'] ?? ''));
        $basisWeightTo = trim((string)($blockData['freight_matrix_basis_weight_to'] ?? ''));
        $basisDescription = trim(editorjs_plain_text((string)($blockData['freight_matrix_basis_description'] ?? '')));
        $basisWeight = '';
        if ($basisWeightFrom !== '' || $basisWeightTo !== '') {
            $fmtWeight = static function(string $value): string {
                $normalized = str_replace(',', '.', trim($value));
                if ($normalized === '' || !is_numeric($normalized)) { return trim($value); }
                $num = (float)$normalized;
                return number_format($num, abs($num - round($num)) < 0.005 ? 0 : 2, ',', '.');
            };
            $basisWeight = ($basisWeightFrom !== '' ? $fmtWeight($basisWeightFrom) : '0').'–'.($basisWeightTo !== '' ? $fmtWeight($basisWeightTo) : '').' kg';
        }
        if (!$groups) {
            return (new ViewRenderer())->render('offers/freight/empty-pdf');
        }
        $html = '';
        foreach ($groups as $group) {
            $group = \App\Services\OfferFreightLoadingUnits::group($group, $blockData);
            $group = \App\Services\FreightMatrixPalletToll::group($group);
            $meta = [];
            // Gewicht, Abmessungen und Palettenhöhe dürfen im PDF ausschließlich aus den
            // angebotsspezifischen Grunddaten dieser eingefügten Matrix kommen.
            // Kein Fallback auf Stammmatrix/Tarifdaten, damit kundenspezifische
            // Anpassungen nicht durch globale Stammdaten überschrieben wirken.
            $displayPallet = $basisPallet !== '' ? $basisPallet : trim((string)($group['pallet'] ?? ''));
            $loadingUnits = \App\Services\OfferFreightLoadingUnits::snapshot($blockData);
            if ($loadingUnits !== null) $displayPallet = implode(', ', array_column($loadingUnits, 'name'));
            $displayWeight = $basisWeight;
            $displayDimensions = $basisDimensions;
            $displayHeight = $basisHeight;
            if ($displayPallet !== '') { $meta[] = 'Lademittel: '.$displayPallet; }
            if ($displayWeight !== '') { $meta[] = 'Gewicht: '.$displayWeight; }
            if ($displayDimensions !== '') { $meta[] = 'Abmessungen: '.$displayDimensions; }
            if ($displayHeight !== '') { $meta[] = 'Palettenhöhe: '.$displayHeight; }
            if ($basisStackable !== '') { $meta[] = 'Stapelbar: '.ucfirst($basisStackable); }
            $priceUnit = \App\Services\OfferFreightPriceUnit::pdfLabel($blockData, $templateKind);
            if ($priceUnit !== '') $meta[] = $priceUnit;
            $metaHtml = self::metaHtml($meta);
            $firstColumnLabel = (string)$group['first_column_label'];
            foreach ($group['zones'] as &$zone) {
                $zone['plz_html'] = self::plzHtml((string)($zone['plz'] ?? ''));
            }
            unset($zone);
            foreach ($group['cells'] as &$cells) {
                foreach ($cells as &$cell) {
                    $cell['display_price'] = (in_array(($group['tariff_basis'] ?? ''), ['PARCEL_COUNTRIES', \App\Services\FreightMatrixPalletToll::BASIS], true) ? '€ ' : '').self::price((float)$cell['price'], (string)($cell['currency'] ?? $group['currency'] ?? 'EUR'));
                }
                unset($cell);
            }
            unset($cells);
            // The prepared heading already contains the same loading-unit short label
            // as the editor (e.g. EUP instead of the internal EUR_120x80 code).
            // Fixed quantity headings are not loading-unit abbreviations.
            $legendShort = in_array($firstColumnLabel, ['Land', 'Lademeter', 'Gewicht', 'Sendung', 'Paletten', ''], true)
                ? $basisPalletCode : $firstColumnLabel;
            $groupLegendItems = [];
            if ($legendShort !== '' && $basisPallet !== ''
                && mb_strtolower($legendShort, 'UTF-8') !== mb_strtolower($basisPallet, 'UTF-8')) {
                $groupLegendItems[] = $legendShort.' = '.$basisPallet;
            }
            if (array_key_exists('loading_unit_legend', $group)) $groupLegendItems = $group['loading_unit_legend'];
            $html .= (new ViewRenderer())->render('offers/freight/matrix-pdf', compact('group', 'metaHtml', 'basisDescription', 'firstColumnLabel', 'groupLegendItems', 'spacingTiers'));
        }
        return $html;
    }
    public static function plzLines(string $label, int $maxChars = 15): array {
        $label = str_replace(["\r\n", "\r"], "\n", $label);
        $label = preg_replace('~<br\s*/?>~i', "\n", $label) ?? $label;
        $label = trim($label);
        if ($label === '') { return ['']; }

        $lines = [];
        $sourceLines = preg_split('/\n+/u', $label) ?: [$label];
        foreach ($sourceLines as $sourceLine) {
            $sourceLine = trim(preg_replace('/[ \t]+/u', ' ', (string)$sourceLine) ?? (string)$sourceLine);
            $sourceLine = trim($sourceLine, " \t,;:");
            if ($sourceLine === '') { continue; }
            $parts = array_values(array_filter(array_map(static function($part): string {
                return trim((string)$part, " \t,;:");
            }, explode(',', $sourceLine)), static fn($v) => $v !== ''));
            if (!$parts) { $parts = [$sourceLine]; }
            $line = '';
            foreach ($parts as $part) {
                $candidate = $line === '' ? $part : $line . ', ' . $part;
                if ($line !== '' && mb_strlen($candidate) > $maxChars) {
                    $lines[] = $line;
                    $line = $part;
                } else {
                    $line = $candidate;
                }
            }
            if ($line !== '') { $lines[] = $line; }
        }
        return $lines ?: [$label];
    }

    public static function plzText(string $label, int $maxChars = 15): string {
        return implode("\n", self::plzLines($label, $maxChars));
    }

    public static function plzHtml(string $label, int $maxChars = 15): string {
        $lines = self::plzLines($label, $maxChars);
        return implode('<br>', array_map(static fn($line) => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines));
    }
}
