<?php
    $html = '<div style="margin:0 0 6px 0;">';
    if ($locationMetadata !== [] || $location !== '' || $orderEmail !== '' || $date !== '' || $notes !== '') {
        $html .= '<div class="warehouse-location-metadata">';
        $detailsOpen = false;
        $locationOpen = false;
        foreach ($locationMetadata as [$label, $value]) {
            if ($value === '') { continue; }
            $isLocation = in_array($label, ['Lagerstandort:', 'Externer Lagerort:'], true);
            if ($isLocation) {
                if ($detailsOpen) { $html .= '</table></div>'; $detailsOpen = false; }
                if ($locationOpen) { $html .= '</div>'; }
                $html .= '<div class="warehouse-location-group">';
                $locationOpen = true;
                $html .= '<table class="warehouse-location-heading"><tr><td class="warehouse-meta-label"><strong>'.e($label).'</strong></td><td class="warehouse-meta-value">'.e($value).'</td></tr></table>';
                continue;
            }
            if (!$detailsOpen) {
                $html .= '<div class="warehouse-location-details"><table class="warehouse-meta-table">';
                $detailsOpen = true;
            }
            $html .= '<tr><td class="warehouse-meta-label"><strong>'.e($label).'</strong></td><td class="warehouse-meta-value">';
            if ($label === 'Anlieferzeiten:') {
                $html .= '<table class="warehouse-delivery-hours">';
                foreach (explode("\n", $value) as $line) {
                    // The existing formatter separates the weekday from its windows with ": ".
                    [$day, $windows] = array_pad(explode(': ', $line, 2), 2, '');
                    $html .= '<tr><td class="warehouse-delivery-day">'.e($day).':</td><td class="warehouse-delivery-windows">'.e($windows).'</td></tr>';
                }
                $html .= '</table>';
            } else {
                $html .= $label === 'Adresse:' ? nl2br(e($value)) : e($value);
            }
            $html .= '</td></tr>';
        }
        if ($detailsOpen) { $html .= '</table></div>'; }
        if ($locationOpen) { $html .= '</div>'; }
        if ($date !== '' || $notes !== '') {
            $html .= '<table class="warehouse-meta-table">';
            foreach ([['Verfügbar ab:', $date], ['Hinweis:', $notes]] as [$label, $value]) {
                if ($value === '') { continue; }
                $html .= '<tr><td class="warehouse-meta-label"><strong>'.e($label).'</strong></td><td class="warehouse-meta-value'.($label === 'Verfügbar ab:' ? ' warehouse-meta-value-aligned' : '').'">'.nl2br(e($value)).'</td></tr>';
            }
            $html .= '</table>';
        }
        $html .= '</div>';
    }
    $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">';
    $html .= '<thead><tr><th scope="col" style="width:70%;text-align:left;padding:5px 7px 5px 0;">Leistungen</th><th scope="col" style="width:30%;text-align:right;padding:5px 7px;">Preis</th></tr><tr><td colspan="2" class="pdf-row-divider-cell"><hr class="pdf-row-divider"></td></tr></thead><tbody>';
    foreach ($modules as $moduleIndex => $module) {
        // mPDF simpleTables ignores cell bottom borders; HR draws a real row divider.
        if ($moduleIndex > 0) { $html .= '<tr><td colspan="2" class="pdf-row-divider-cell"><hr class="pdf-row-divider"></td></tr>'; }
        $details = [];
        if (trim((string)($module['description'] ?? '')) !== '') { $details[] = '<tr><td colspan="2" class="warehouse-module-description">'.nl2br(e((string)$module['description'])).'</td></tr>'; }
        $facts = [];
        if (trim((string)($module['storage_type'] ?? '')) !== '') { $facts[] = ['Lagerung:', (string)($storageTypes[(string)$module['storage_type']] ?? $module['storage_type'])]; }
        if (trim((string)($module['loading_unit'] ?? '')) !== '') { $facts[] = ['Lademittel:', (string)$module['loading_unit']]; }
        if (trim((string)($module['storage_location'] ?? '')) !== '') { $facts[] = ['Lagerbereich:', (string)$module['storage_location']]; }
        if (trim((string)($module['quantity'] ?? '')) !== '') { $facts[] = ['Basis:', (string)$module['quantity']]; }
        foreach ($facts as [$factLabel, $factValue]) {
            $details[] = '<tr><td class="warehouse-meta-label">'.e($factLabel).'</td><td class="warehouse-meta-value">'.e($factValue).'</td></tr>';
        }
        if ($details) $details[0] = str_replace('<tr>', '<tr class="warehouse-module-info-start">', $details[0]);
        $html .= '<tr>';
        $html .= '<td style="padding:5px 7px 5px 0;border-bottom:1px solid #e7ebf0;vertical-align:top;"><strong>'.e((string)$module['title']).'</strong>'.($details ? '<div class="warehouse-module-info pdf-text-small"><table class="warehouse-meta-table warehouse-module-facts pdf-text-small">'.implode('', $details).'</table></div>' : '').'</td>';
        $html .= '<td style="padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;text-align:right;">'.(trim((string)$module['price_value']) !== '' ? 'EUR '.e((string)$module['price_value']) : '<span style="color:#98a2b3;">auf Anfrage</span>').'<br><span class="pdf-text-small">'.e(\App\Services\OfferWarehouseCatalogService::moduleUnitLabel((string)$module['type'], (string)$module['unit'], $definitions)).'</span></td>';
        $html .= '</tr>';
    }
    if (!$modules) { $html .= '<tr><td colspan="2" style="padding:5px 7px 5px 0;border-bottom:1px solid #e7ebf0;color:#98a2b3;">Keine Lagerlogistik-Module erfasst.</td></tr>'; }
    $html .= '</tbody></table></div>';
    echo $html;
