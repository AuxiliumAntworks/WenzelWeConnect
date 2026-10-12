<?php
    $html = '<div style="margin:0 0 6px 0;">';
    if ($location !== '' || $orderEmail !== '' || $date !== '' || $notes !== '') {
        $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;margin:0 0 16px 0;">';
        $metaRows = ['Lagerstandort:' => $location, 'Auftragsmail:' => $orderEmail, 'Verfügbar ab:' => $date, 'Hinweis:' => $notes];
        foreach ($metaRows as $label => $value) {
            if ($value === '') { continue; }
            $html .= '<tr><td style="width:25%;padding:4px 7px 4px 0;border:0;vertical-align:top;"><strong>'.e($label).'</strong></td>';
            $html .= '<td style="width:75%;padding:4px 7px;border:0;vertical-align:top;">'.($label === 'Hinweis:' ? nl2br(e($value)) : e($value)).'</td></tr>';
        }
        $html .= '</table>';
    }
    $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">';
    $html .= '<thead><tr><th scope="col" style="width:70%;text-align:left;padding:5px 7px 5px 0;">Leistungen</th><th scope="col" style="width:30%;text-align:right;padding:5px 7px;">Preis</th></tr><tr><td colspan="2" class="pdf-row-divider-cell"><hr class="pdf-row-divider"></td></tr></thead><tbody>';
    foreach ($modules as $moduleIndex => $module) {
        // mPDF simpleTables ignores cell bottom borders; HR draws a real row divider.
        if ($moduleIndex > 0) { $html .= '<tr><td colspan="2" class="pdf-row-divider-cell"><hr class="pdf-row-divider"></td></tr>'; }
        $details = [];
        if (trim((string)($module['description'] ?? '')) !== '') { $details[] = nl2br(e((string)$module['description'])); }
        $facts = [];
        if (trim((string)($module['storage_type'] ?? '')) !== '') { $facts[] = 'Lagerung: '.e((string)($storageTypes[(string)$module['storage_type']] ?? $module['storage_type'])); }
        if (trim((string)($module['loading_unit'] ?? '')) !== '') { $facts[] = 'Lademittel: '.e((string)$module['loading_unit']); }
        if (trim((string)($module['storage_location'] ?? '')) !== '') { $facts[] = 'Lagerbereich: '.e((string)$module['storage_location']); }
        if (trim((string)($module['quantity'] ?? '')) !== '') { $facts[] = 'Basis: '.e((string)$module['quantity']); }
        if ($facts) { $details[] = '<div style="color:#667085;line-height:1.42;">'.implode('<br>', $facts).'</div>'; }
        $html .= '<tr>';
        $html .= '<td style="padding:5px 7px 5px 0;border-bottom:1px solid #e7ebf0;vertical-align:top;"><strong>'.e((string)$module['title']).'</strong>'.($details ? '<div class="pdf-text-small">'.implode('<br>', $details).'</div>' : '').'</td>';
        $html .= '<td style="padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;text-align:right;">'.(trim((string)$module['price_value']) !== '' ? 'EUR '.e((string)$module['price_value']) : '<span style="color:#98a2b3;">auf Anfrage</span>').'<br><span class="pdf-text-small">'.e(\App\Services\OfferWarehouseCatalogService::moduleUnitLabel((string)$module['type'], (string)$module['unit'], $definitions)).'</span></td>';
        $html .= '</tr>';
    }
    if (!$modules) { $html .= '<tr><td colspan="2" style="padding:5px 7px 5px 0;border-bottom:1px solid #e7ebf0;color:#98a2b3;">Keine Lagerlogistik-Module erfasst.</td></tr>'; }
    $html .= '</tbody></table></div>';
    echo $html;
