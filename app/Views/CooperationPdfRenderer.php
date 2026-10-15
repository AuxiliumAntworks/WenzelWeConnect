<?php
declare(strict_types=1);

namespace App\Views;


final class CooperationPdfRenderer
{
    public static function signature(array $agreement, array $offer = [], string $offeringCompany = 'Wenzel Logistics GmbH'): string {
        $customer = trim((string)($agreement['customer_signatory_name'] ?? ''));
        $wenzel = trim((string)($agreement['wenzel_signatory_name'] ?? ''));
        $customerCompany = trim((string)($offer['customer_name'] ?? '')) ?: 'Kunde';
        $wenzelCompany = trim($offeringCompany);
        if ($wenzelCompany === '') { throw new \DomainException('Anbietendes Unternehmen fehlt.'); }
        $esc = static fn(string $value): string => htmlspecialchars($value !== '' ? $value : ' ', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<pagebreak /><h3>Unterschriften</h3>';
        $leftCell = 'width:50%;vertical-align:top;padding:0 10mm 0 0;';
        $rightCell = 'width:50%;vertical-align:top;padding:0 0 0 10mm;';
        $lineCell = 'background-color:#111;height:0.25mm;line-height:0.25mm;font-size:1px;padding:0;';
        $labelCell = 'font-size:9pt;color:#111429;line-height:1.35;padding:1.8mm 0 0 0;vertical-align:top;';
        $spacerCell = 'height:25mm;line-height:25mm;font-size:1px;padding:0;';
        $topSpacerCell = 'height:20mm;line-height:20mm;font-size:1px;padding:0;';
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">';
        $html .= '<tr><td style="'.$topSpacerCell.'" colspan="2">&nbsp;</td></tr>';
        $html .= '<tr><td style="'.$leftCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'">Datum, Ort</td></tr></table></td><td style="'.$rightCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'">Datum, Ort</td></tr></table></td></tr>';
        $html .= '<tr><td style="'.$leftCell.$spacerCell.'">&nbsp;</td><td style="'.$rightCell.$spacerCell.'">&nbsp;</td></tr>';
        $html .= '<tr><td style="'.$leftCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'"><strong>'.$esc($customerCompany).'</strong><br>'.$esc($customer).'</td></tr></table></td><td style="'.$rightCell.'"><table style="width:100%;border-collapse:collapse;"><tr><td style="'.$lineCell.'">&nbsp;</td></tr><tr><td style="'.$labelCell.'"><strong>'.$esc($wenzelCompany).'</strong><br>'.$esc($wenzel).'</td></tr></table></td></tr>';
        $html .= '</table>';
        return $html;
    }
}
