<?php
    $html = '<div class="cover-contact offer-contact-block" style="margin-left:0;padding-left:0;text-indent:0;">';
    if (trim($label) !== '') {
        $html .= '<strong>'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</strong><br>';
    }

    if ($includeSignature && $reservedHeightMm > 0) {
        // v179: Grafik- und Textbereich sind bewusst KEINE gemeinsame Skalierungseinheit mehr.
        // Der reservierte Grafikbereich richtet nur die Text-Baseline beider Ansprechpartner aus.
        // Der Text steht danach in einem eigenen Block mit expliziter Schriftgröße und wird nicht
        // durch die Signaturhoehe, Tabellenzeilenhoehe oder 1px-Hilfswerte beeinflusst.
        $boxHeightMm = min(53.0, $reservedHeightMm + 3.0);
        $html .= '<div class="offer-signature-graphic-box" style="height:'.number_format($boxHeightMm, 2, '.', '').'mm;min-height:'.number_format($boxHeightMm, 2, '.', '').'mm;margin:0 0 0.5mm 0;padding:2mm 0 1mm 0;overflow:hidden;line-height:normal;font-size:'.number_format($signatureTextFontSize, 2, '.', '').'pt;">';
        if ($sigFile) {
            $html .= '<img class="offer-signature-graphic" src="'.htmlspecialchars($sigFile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" style="display:block;height:'.number_format($graphicHeightMm, 2, '.', '').'mm;max-height:50mm;width:auto;border:0;margin:0;padding:0;">';
        } else {
            $html .= '&nbsp;';
        }
        $html .= '</div>';
        $html .= '<div class="offer-signature-text" style="'.$textStyle.'">'.$contactHtml.'</div>';
    } else {
        $html .= '<div class="offer-signature-text" style="'.$textStyle.'">'.$contactHtml.'</div>';
    }

    $html .= '</div>';
    echo $html;
