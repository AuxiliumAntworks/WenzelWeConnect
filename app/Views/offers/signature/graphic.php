<?php
    $html = '<table class="offer-signature-graphic-box" cellpadding="0" cellspacing="0" style="border-collapse:collapse;border-spacing:0;width:auto;height:'.number_format($reservedGraphicHeightMm, 2, '.', '').'mm;margin:0;padding:0;">';
    if ($topSpacerMm > 0.01) {
        $html .= '<tr><td style="height:'.number_format($topSpacerMm, 2, '.', '').'mm;font-size:0;line-height:0;margin:0;padding:0;">&nbsp;</td></tr>';
    }
    $html .= '<tr><td style="height:'.number_format($graphicHeightMm, 2, '.', '').'mm;font-size:0;line-height:0;margin:0;padding:0;text-align:left;vertical-align:bottom;">';
    $html .= '<img class="offer-signature-graphic" src="'.$src.'" style="display:block;height:'.number_format($graphicHeightMm, 2, '.', '').'mm;max-height:50mm;width:auto;border:0;margin:0;padding:0;">';
    $html .= '</td></tr>';
    if ($offsetMm > 0.01) {
        $html .= '<tr><td style="height:'.number_format($offsetMm, 2, '.', '').'mm;font-size:0;line-height:0;margin:0;padding:0;">&nbsp;</td></tr>';
    }
    $html .= '</table>';
    echo $html;
