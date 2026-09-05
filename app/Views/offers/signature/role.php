<?php
    $html = '<div class="offer-signature offer-signature-role" style="margin-left:0;padding-left:0;text-indent:0;page-break-inside:avoid;">';
    if ($withGreeting) {
        $html .= '<p class="offer-signature-greeting" style="margin:0 0 5mm 0;margin-left:0;padding-left:0;text-indent:0;">Mit freundlichen Grüßen</p>';
    }
    $html .= '<div class="offer-signature-single" style="margin-left:0;padding-left:0;text-indent:0;">';
    if ($graphicHeightMm > 0) {
        $html .= '<div style="height:'.number_format($reservedGraphicHeightMm, 2, '.', '').'mm;vertical-align:bottom;">'.$graphicHtml.'</div>';
    }
    $html .= $textHtml;
    $html .= '</div></div>';
    echo $html;
