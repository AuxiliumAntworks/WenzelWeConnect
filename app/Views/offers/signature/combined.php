<?php
    if (!$contacts) {
        echo '<p>Mit freundlichen Grüßen</p>'; return;
    }

    $html = '<div class="offer-signature" style="margin-left:0;padding-left:0;text-indent:0;page-break-inside:avoid;">';
    $html .= '<p class="offer-signature-greeting" style="margin:0 0 5mm 0;margin-left:0;padding-left:0;text-indent:0;">Mit freundlichen Grüßen</p>';

    // v189: Die Signatur besteht aus zwei getrennten Ebenen:
    // 1) Grafikzeile: SVG-Unterschriften nebeneinander. Die konfigurierte Hoehe gilt nur fuer die Grafik.
    // 2) Textzeile: Signatur-/Kontaktdaten nebeneinander. Beide Textblöcke beginnen exakt auf gleicher Höhe
    //    und verwenden die normale PDF-Grundschrift. Unterschiedliche Grafikhoehen beeinflussen
    //    diese Text-Baseline nicht.
    if (count($contacts) >= 2) {
        $html .= '<table class="offer-signature-grid offer-signature-two-layer" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;border-spacing:0;margin:0;padding:0;table-layout:fixed;">';
        $html .= '<tr class="offer-signature-graphic-row">';
        $html .= '<td class="offer-signature-cell-left" style="width:50%;vertical-align:bottom;margin:0;padding:0 12mm 0 0;text-align:left;height:'.number_format($reservedGraphicHeightMm, 2, '.', '').'mm;">'.$leftGraphicHtml.'</td>';
        $html .= '<td class="offer-signature-cell-right" style="width:50%;vertical-align:bottom;margin:0;padding:0 0 0 10mm;text-align:left;height:'.number_format($reservedGraphicHeightMm, 2, '.', '').'mm;">'.$rightGraphicHtml.'</td>';
        $html .= '</tr>';
        $html .= '<tr class="offer-signature-text-row">';
        $html .= '<td class="offer-signature-cell-left" style="width:50%;vertical-align:top;margin:0;padding:0 12mm 0 0;text-align:left;">'.$leftTextHtml.'</td>';
        $html .= '<td class="offer-signature-cell-right" style="width:50%;vertical-align:top;margin:0;padding:0 0 0 10mm;text-align:left;">'.$rightTextHtml.'</td>';
        $html .= '</tr>';
        $html .= '</table>';
    } else {
        $html .= '<div class="offer-signature-single" style="margin-left:0;padding-left:0;text-indent:0;">';
        if ($graphicHeightMm > 0) {
            $html .= '<div style="height:'.number_format($reservedSingleGraphicHeightMm, 2, '.', '').'mm;vertical-align:bottom;">'.$singleGraphicHtml.'</div>';
        }
        $html .= $singleTextHtml;
        $html .= '</div>';
    }

    $html .= '</div>';
    echo $html;
