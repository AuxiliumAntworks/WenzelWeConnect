<?php
    $html = '<div class="contact-group-output" style="margin:0 0 7mm 0;page-break-inside:auto;">';
    $has = (bool)$renderedSections;
    foreach ($renderedSections as $section) {
        if (!empty($section['break_before'])) { $html .= \App\Views\OfferContentRenderer::pageBreakHtml(); }
        $sectionTitle = $section['title'];
        $inner = $section['html'];
        $html .= '<div class="contact-group-section" style="margin:0 0 7mm 0;page-break-inside:avoid;">';
        $html .= '<div class="pdf-contact-block-heading" style="font-size:10.8pt;line-height:1.25;font-weight:bold;color:#111429;margin:0 0 3mm 0;padding:0 0 1.2mm 0;">'.htmlspecialchars($sectionTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
        $html .= $inner;
        $html .= '</div>';
        if (!empty($section['break_after'])) { $html .= \App\Views\OfferContentRenderer::pageBreakHtml(); }
    }
    if (!$has) { $html .= '<p class="muted">Noch keine Kontakt-Bausteine für Unternehmen, Ansprechpartner oder Auftragskontakt vorhanden.</p>'; }
    $html .= '</div>';
    echo $html;
