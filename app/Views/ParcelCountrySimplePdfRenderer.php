<?php
declare(strict_types=1);
namespace App\Views;

use App\Pdf\SimplePdf;
use App\Services\ParcelCountryMatrixPresentation;

/** Native fallback for the same captured country/weight matrix as the HTML PDF. */
final class ParcelCountrySimplePdfRenderer
{
    public static function render(SimplePdf $pdf,array $group,float $width,array $blockData=[]): void
    {
        $group=ParcelCountryMatrixPresentation::apply($group,(string)($group['parcel_country_layout'] ?? ''));
        if (!empty($group['title'])) $pdf->paragraph((string)$group['title'],10,13);
        $meta=[];
        if (($group['country'] ?? '') !== '') $meta[]=$group['country'].(!empty($group['country_scope']) ? ' · '.$group['country_scope'] : '');
        $meta=array_merge($meta,\App\Services\FreightMatrixFormatService::basisMeta($blockData,$group));
        foreach (OfferFreightPdfRenderer::metaLines($meta) as $line) $pdf->paragraph($line,9,12);
        $headers=['Land'];$widths=[$width*0.22];$rows=[];
        $weightColumnHeaders=FreightMatrixPdfHeaders::weightColumns($group['zones']);
        $headers[0]=FreightMatrixPdfHeaders::rowLabel($headers[0],$weightColumnHeaders);
        foreach ($group['zones'] as $zoneId=>$zone) {$headers[]=$weightColumnHeaders[$zoneId]??$zone['label'];$widths[]=$width*0.78/count($group['zones']);}
        foreach ($group['rows'] as $id=>$row) {
            $values=[$row['label']];
            foreach ($group['zones'] as $key=>$zone) {
                $cell=$group['cells'][$id][$key] ?? null;
                $values[]=$cell===null ? '-' : '€ '.TextDisplay::price((float)$cell['price']);
            }
            $rows[]=$values;
        }
        $pdf->table($headers,$rows,$widths,7.2,10,range(1,count($group['zones'])),true);
        $pdf->paragraph('- = nicht verfügbar. ** Inselzuschlag (PLZ-Liste auf Anfrage).',8,11);
        OfferFreightBulkinessRenderer::simplePdf($pdf,$group['bulkiness_rules_json']??null);
    }
}
