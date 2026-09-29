<?php
    $html = '<div style="margin:0 0 6px 0;">';
    if ($location !== '' || $orderEmail !== '' || $date !== '' || $notes !== '') {
        $html .= '<table style="width:100%;border-collapse:collapse;margin:0 0 7px 0;"><tr>';
        if ($location !== '') { $html .= '<td style="width:25%;padding:4px 7px;border:1px solid #e7ebf0;background:#f7f9fb;"><strong>Lagerstandort:</strong><br>'.e($location).'</td>'; }
        if ($orderEmail !== '') { $html .= '<td style="width:30%;padding:4px 7px;border:1px solid #e7ebf0;background:#f7f9fb;"><strong>Auftragsmail:</strong><br>'.e($orderEmail).'</td>'; }
        if ($date !== '') { $html .= '<td style="width:30%;padding:4px 7px;border:1px solid #e7ebf0;background:#f7f9fb;"><strong>Verfügbar ab:</strong><br>'.e($date).'</td>'; }
        if ($notes !== '') { $html .= '<td style="padding:4px 7px;border:1px solid #e7ebf0;background:#f7f9fb;"><strong>Hinweis:</strong><br>'.nl2br(e($notes)).'</td>'; }
        $html .= '</tr></table>';
    }
    $html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">';
    $html .= '<thead><tr><th style="width:30%;text-align:left;padding:5px 7px;background:#111429;color:#fff;">Leistungen</th><th style="width:34%;text-align:left;padding:5px 7px;background:#111429;color:#fff;">Details</th><th style="width:18%;text-align:left;padding:5px 7px;background:#111429;color:#fff;">Einheit</th><th style="width:18%;text-align:right;padding:5px 7px;background:#111429;color:#fff;">Preis</th></tr></thead><tbody>';
    foreach ($modules as $module) {
        $typeLabel = \App\Services\OfferWarehouseCatalogService::moduleTypeLabel((string)$module['type'], $definitions);
        $showTypeLabel = \App\Services\OfferWarehouseCatalogService::normalizeTitleCompare((string)$module['title']) !== \App\Services\OfferWarehouseCatalogService::normalizeTitleCompare($typeLabel);
        $details = [];
        if (trim((string)($module['description'] ?? '')) !== '') { $details[] = nl2br(e((string)$module['description'])); }
        $facts = [];
        if (trim((string)($module['storage_type'] ?? '')) !== '') { $facts[] = 'Lagerung: '.e((string)($storageTypes[(string)$module['storage_type']] ?? $module['storage_type'])); }
        if (trim((string)($module['loading_unit'] ?? '')) !== '') { $facts[] = 'Lademittel: '.e((string)$module['loading_unit']); }
        if (trim((string)($module['storage_location'] ?? '')) !== '') { $facts[] = 'Lagerbereich: '.e((string)$module['storage_location']); }
        if (trim((string)($module['quantity'] ?? '')) !== '') { $facts[] = 'Basis: '.e((string)$module['quantity']); }
        if ($facts) { $details[] = '<div style="color:#667085;line-height:1.42;">'.implode('<br>', $facts).'</div>'; }
        $html .= '<tr>';
        $html .= '<td style="padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;"><strong>'.e((string)$module['title']).'</strong>'.($showTypeLabel?'<br><span style="color:#667085;font-size:8pt;">'.e($typeLabel).'</span>':'').'</td>';
        $html .= '<td style="padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;">'.($details ? implode('<br>', $details) : '<span style="color:#98a2b3;">—</span>').'</td>';
        $html .= '<td style="padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;">'.e(\App\Services\OfferWarehouseCatalogService::moduleUnitLabel((string)$module['type'], (string)$module['unit'], $definitions)).'</td>';
        $html .= '<td style="padding:5px 7px;border-bottom:1px solid #e7ebf0;vertical-align:top;text-align:right;">'.(trim((string)$module['price_value']) !== '' ? 'EUR '.e((string)$module['price_value']) : '<span style="color:#98a2b3;">auf Anfrage</span>').'</td>';
        $html .= '</tr>';
    }
    if (!$modules) { $html .= '<tr><td colspan="4" style="padding:5px 7px;border-bottom:1px solid #e7ebf0;color:#98a2b3;">Keine Lagerlogistik-Module erfasst.</td></tr>'; }
    $html .= '</tbody></table></div>';
    echo $html;
