<?php
declare(strict_types=1);

namespace App\Views;

/** Formats prepared freight matrices without database or request access. */
final class OfferFreightPdfRenderer
{
    public static function groupHasWp(array $group): bool {
        foreach ((array)($group['rows'] ?? []) as $row) {
            if (strtoupper(trim((string)($row['label'] ?? ''))) === 'WP') { return true; }
        }
        return false;
    }

    public static function wpLegendItem(): string {
        return 'WP = weitere Paletten';
    }

    public static function price(float $value, string $currency = 'EUR'): string {
        return format_price_number($value);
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

    public static function html(array $prepared): string {
        $groups = $prepared['groups'];
        $blockData = $prepared['block_data'];
        // v1027: Oberhalb der PDF-Matrix werden ausschließlich die im Angebot
        // gespeicherten Matrix-Grunddaten ausgegeben. Stammdaten aus dem Baustein,
        // der Tarifmatrix oder dem Lademittel werden hier bewusst nicht beigemischt.
        $basisPalletCode = trim((string)($blockData['freight_matrix_basis_pallet_type_code'] ?? ''));
        $basisPallet = trim((string)($blockData['freight_matrix_basis_pallet_type_name'] ?? ''));
        $basisDimensions = wenzel_freight_pallet_dimensions_label(
            $blockData['freight_matrix_basis_pallet_length_cm'] ?? '',
            $blockData['freight_matrix_basis_pallet_width_cm'] ?? ''
        );
        $basisHeight = wenzel_freight_pallet_height_label($blockData['freight_matrix_basis_pallet_height_cm'] ?? '');
        $basisStackable = wenzel_freight_stackable_label($blockData['freight_matrix_basis_stackable'] ?? '');
        $basisWeightFrom = trim((string)($blockData['freight_matrix_basis_weight_from'] ?? ''));
        $basisWeightTo = trim((string)($blockData['freight_matrix_basis_weight_to'] ?? ''));
        $basisDescription = trim((string)($blockData['freight_matrix_basis_description'] ?? ''));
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
        $loadingLegendItems = [];
        if ($basisPalletCode !== '' && $basisPallet !== '') {
            $legendLong = $basisPallet.($basisDimensions !== '' ? ' '.$basisDimensions : '');
            if (mb_strtolower($basisPalletCode, 'UTF-8') !== mb_strtolower($legendLong, 'UTF-8')) {
                $loadingLegendItems[] = $basisPalletCode.' = '.$legendLong;
            }
        }

        $html = '';
        foreach ($groups as $group) {
            $meta = [];
            // Gewicht, Abmessungen und Palettenhöhe dürfen im PDF ausschließlich aus den
            // angebotsspezifischen Grunddaten dieser eingefügten Matrix kommen.
            // Kein Fallback auf Stammmatrix/Tarifdaten, damit kundenspezifische
            // Anpassungen nicht durch globale Stammdaten überschrieben wirken.
            $displayPallet = $basisPallet !== '' ? $basisPallet : trim((string)($group['pallet'] ?? ''));
            $displayWeight = $basisWeight;
            $displayDimensions = $basisDimensions;
            $displayHeight = $basisHeight;
            if ($displayPallet !== '') { $meta[] = 'Lademittel: '.$displayPallet; }
            if ($displayWeight !== '') { $meta[] = 'Gewicht: '.$displayWeight; }
            if ($displayDimensions !== '') { $meta[] = 'Abmessungen: '.$displayDimensions; }
            if ($displayHeight !== '') { $meta[] = 'Palettenhöhe: '.$displayHeight; }
            if ($basisStackable !== '') { $meta[] = 'Stapelbar: '.ucfirst($basisStackable); }
            $metaHtml = self::metaHtml($meta);
            $firstColumnLabel = (string)$group['first_column_label'];
            foreach ($group['zones'] as &$zone) {
                $zone['plz_html'] = offer_plz_label_pdf_html((string)($zone['plz'] ?? ''));
            }
            unset($zone);
            foreach ($group['cells'] as &$cells) {
                foreach ($cells as &$cell) {
                    $cell['display_price'] = self::price((float)$cell['price'], (string)($cell['currency'] ?? $group['currency'] ?? 'EUR'));
                }
                unset($cell);
            }
            unset($cells);
            $groupLegendItems = $loadingLegendItems;
            if (self::groupHasWp($group)) { $groupLegendItems[] = self::wpLegendItem(); }
            $html .= (new ViewRenderer())->render('offers/freight/matrix-pdf', compact('group', 'metaHtml', 'basisDescription', 'firstColumnLabel', 'groupLegendItems'));
        }
        return $html;
    }
}
