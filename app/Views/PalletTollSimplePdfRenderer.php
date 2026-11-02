<?php
declare(strict_types=1);
namespace App\Views;

use App\Pdf\SimplePdf;
use App\Services\FreightMatrixPalletToll;

final class PalletTollSimplePdfRenderer
{
    public static function render(SimplePdf $pdf, array $group, float $width, array $blockData = []): void
    {
        $group = \App\Services\OfferFreightLoadingUnits::group($group, $blockData);
        $group = FreightMatrixPalletToll::group($group);
        if (!empty($group['title'])) $pdf->paragraph((string)$group['title'], 10, 13);
        $meta = [];
        if (($group['country'] ?? '') !== '') $meta[] = $group['country'].(!empty($group['country_scope']) ? ' · '.$group['country_scope'] : '');
        $loadingUnits = \App\Services\OfferFreightLoadingUnits::snapshot($blockData);
        if ($loadingUnits !== null) $blockData['freight_matrix_basis_pallet_type_name'] = implode(', ', array_column($loadingUnits, 'name'));
        $meta = array_merge($meta, \App\Services\FreightMatrixFormatService::basisMeta($blockData, $group));
        foreach (OfferFreightPdfRenderer::metaLines($meta) as $line) $pdf->paragraph($line, 9, 12);
        $rows = [];
        foreach ($group['rows'] as $id => $row) {
            $values = [$row['label']];
            foreach ($group['zones'] as $key => $zone) $values[] = '€ '.TextDisplay::price((float)$group['cells'][$id][$key]['price']);
            $rows[] = $values;
        }
        $pdf->table([$group['first_column_label'], 'Fracht', 'Maut Inl.', 'Gesamt'], $rows, [$width*.16,$width*.28,$width*.28,$width*.28], 9, 13, [1,2,3], true);
        foreach ($group['loading_unit_legend'] ?? [] as $legend) $pdf->paragraph($legend, 8, 11);
        OfferFreightBulkinessRenderer::simplePdf($pdf, $group['bulkiness_rules_json'] ?? null);
    }
}
