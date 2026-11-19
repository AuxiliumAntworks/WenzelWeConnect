<?php
$html = "";
if ($metaHtml !== '') {
    $html .= '<p style="margin:10px 0 2px 0;font-weight:bold;">'.$metaHtml.'</p>';
}
if ($basisDescription !== '') {
    $html .= '<p class="muted" style="margin:0 0 6px 0;">'.nl2br(htmlspecialchars($basisDescription)).'</p>';
}
$weightColumnHeaders = ($group['tariff_basis'] ?? '') === 'IBC_DESTINATIONS' ? null : \App\Views\FreightMatrixPdfHeaders::weightColumns($group['zones']);
// Nutzerauftrag 12.11.2026: zweite Kopfzeile mit Gebiets-Freitext und/oder PLZ („Gebiet“, „PLZ“, „Gebiet / PLZ“).
$matrixBasis = (string)($group['tariff_basis'] ?? '');
$areaRow = \App\Views\FreightMatrixPdfHeaders::areaRow($group['zones'], $matrixBasis, $weightColumnHeaders !== null);
$zoneCount = max(1, count($group['zones']));
// mPDF verteilt Spalten bei langen PLZ-/Zonentexten nicht immer exakt nach colgroup.
// Daher werden feste Prozentbreiten zusätzlich direkt auf jede Kopf- und Datenzelle geschrieben.
// Breite Matrizen werden zusätzlich typografisch verdichtet. Dadurch bleiben auch
// vierstellige Preise wie 1.457,65 bei neun Zonen zuverlässig in einer Zeile.
$firstColPct = $zoneCount >= 9 ? 12.0 : ($zoneCount >= 6 ? 14.0 : 16.0);
$isCountryParcel = ($group['tariff_basis'] ?? '') === 'PARCEL_COUNTRIES';
if ($isCountryParcel) $firstColPct=22.0;
// Nutzerauftrag 09.11.2026: optionale Spalte „Hinweis“ rechts nach den Preisen, nur
// wenn diese Frachttabelle mindestens einen Hinweis enthält. Ohne Hinweis unverändert.
$hasHints = !empty($group['has_hints']);
$hintColPct = $hasHints ? ($zoneCount >= 6 ? 14.0 : 20.0) : 0.0;
$zoneColPct = round((100.0 - $firstColPct - $hintColPct) / $zoneCount, 6);
$matrixFontSizePt = $zoneCount >= 10 ? 7.6 : ($zoneCount >= 9 ? 8.2 : ($zoneCount >= 8 ? 8.6 : ($zoneCount >= 7 ? 9.0 : 0.0)));
$matrixHorizontalPaddingMm = $zoneCount >= 10 ? 0.45 : ($zoneCount >= 9 ? 0.55 : ($zoneCount >= 8 ? 0.65 : ($zoneCount >= 7 ? 0.8 : 1.5)));
$cellRightPaddingAndFont = 'padding-right:'.number_format($matrixHorizontalPaddingMm, 2, '.', '').'mm;'
    .($matrixFontSizePt > 0 ? 'font-size:'.number_format($matrixFontSizePt, 1, '.', '').'pt;' : '');
$compactCellStyle = 'padding-left:'.number_format($matrixHorizontalPaddingMm, 2, '.', '').'mm;'.$cellRightPaddingAndFont;
$firstCellStyle = 'padding-left:0;'.$cellRightPaddingAndFont;
$singleLineValueStyle = 'white-space:nowrap;overflow-wrap:normal;word-wrap:normal;line-height:1.15;';
$firstColStyle = 'width:'.number_format($firstColPct, 6, '.', '').'%;min-width:'.number_format($firstColPct, 6, '.', '').'%;max-width:'.number_format($firstColPct, 6, '.', '').'%;';
$zoneColStyle = 'width:'.number_format($zoneColPct, 6, '.', '').'%;min-width:'.number_format($zoneColPct, 6, '.', '').'%;max-width:'.number_format($zoneColPct, 6, '.', '').'%;';
$hintColStyle = 'width:'.number_format($hintColPct, 6, '.', '').'%;min-width:'.number_format($hintColPct, 6, '.', '').'%;max-width:'.number_format($hintColPct, 6, '.', '').'%;';
$hintCellStyle = $hintColStyle.'padding-left:2mm;'.$cellRightPaddingAndFont.'text-align:left;white-space:normal;overflow-wrap:break-word;';
$matrixColspan = $zoneCount + 1 + ($hasHints ? 1 : 0);
$matrixRuleRow = '<tr><td colspan="'.$matrixColspan.'" style="padding:0;height:0.22mm;line-height:0.22mm;font-size:0;background:#9aa3af;border:0;">&nbsp;</td></tr>';
$matrixPadding = isset($spacingTiers) ? \App\Services\FreightMatrixPdfSpacingTiers::padding($spacingTiers, count($group['rows'])) : null;
$matrixDataPadding = $matrixPadding === null ? '' : 'padding-top:'.number_format($matrixPadding, 2, '.', '').'mm;padding-bottom:'.number_format($matrixPadding, 2, '.', '').'mm;';
$matrixRowClass = !isset($spacingTiers) && count($group['rows']) > 10 ? ' freight-matrix-large' : '';
$html .= '<table class="data freight-matrix'.$matrixRowClass.'" style="width:100%;table-layout:fixed;border-collapse:collapse;"><colgroup><col style="'.$firstColStyle.'">';
foreach ($group['zones'] as $_zone) {
    $html .= '<col style="'.$zoneColStyle.'">';
}
if ($hasHints) { $html .= '<col style="'.$hintColStyle.'">'; }
$html .= '</colgroup><thead><tr><th style="'.$firstColStyle.$firstCellStyle.($weightColumnHeaders !== null ? 'vertical-align:bottom;' : '').'">'.htmlspecialchars($firstColumnLabel).'</th>';
foreach ($group['zones'] as $zoneId => $zone) {
    $label = \App\Views\FreightMatrixPdfHeaders::zoneHeading($zone, $matrixBasis);
    $headerHtml = $weightColumnHeaders !== null ? nl2br(htmlspecialchars($weightColumnHeaders[$zoneId]), false) : htmlspecialchars($label);
    $html .= '<th class="pdf-table-numeric" style="'.$zoneColStyle.$compactCellStyle.'text-align:right;'.($weightColumnHeaders !== null ? 'vertical-align:top;' : '').'">'.$headerHtml.'</th>';
}
if ($hasHints) { $html .= '<th style="'.$hintCellStyle.($weightColumnHeaders !== null ? 'vertical-align:bottom;' : '').'">Hinweis</th>'; }
$html .= '</tr>'.$matrixRuleRow;
if ($areaRow !== null) {
    $html .= '<tr><th style="'.$firstColStyle.$firstCellStyle.'font-weight:bold;color:#555;vertical-align:top;">'.htmlspecialchars($areaRow['label']).'</th>';
    foreach ($group['zones'] as $zoneId => $zone) {
        $html .= '<th class="pdf-table-numeric" style="'.$zoneColStyle.$compactCellStyle.'font-weight:normal;color:#555;font-size:8.5pt;text-align:right;vertical-align:top;">'.implode('<br>', array_map(static fn(string $line): string => htmlspecialchars($line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $areaRow['cells'][$zoneId] ?? [])).'</th>';
    }
    if ($hasHints) { $html .= '<th style="'.$hintCellStyle.'"></th>'; }
    $html .= '</tr>';
}
$html .= '</thead><tbody>'.$matrixRuleRow;
foreach ($group['rows'] as $rowId => $row) {
    $rowLabel = (string)($row['label'] ?? '');
    // Nutzerentscheidung 10.11.2026 (alle PDF-Vorlagen): „je <Lademittel>“ kleiner (84 % der Zeilenschrift, bei 10 pt = 8,4 pt), nicht fett, grau, ohne Umbruch.
    $perUnitLabel = !$isCountryParcel && \App\Services\OfferFreightRowLabelService::isPerUnit($rowLabel);
    $rowLabelCore = $perUnitLabel ? \App\Services\OfferFreightRowLabelService::withoutPerUnit($rowLabel) : $rowLabel;
    $rowLabelHtml = '<strong>'.htmlspecialchars($rowLabelCore).'</strong>'
        .($perUnitLabel ? '&nbsp;<span style="font-size:0.84em;font-weight:normal;color:#555;">'.str_replace(' ', '&nbsp;', htmlspecialchars(trim(mb_substr($rowLabel, mb_strlen($rowLabelCore))))).'</span>' : '');
    $html .= '<tr><td style="'.$firstColStyle.$firstCellStyle.$matrixDataPadding.(!$perUnitLabel && ($isCountryParcel || isset($group['loading_unit_legend'])) ? 'white-space:normal;overflow-wrap:break-word;' : $singleLineValueStyle).'">'.$rowLabelHtml.'</td>';
    foreach ($group['zones'] as $zoneId => $zone) {
        $cell = $group['cells'][$rowId][$zoneId] ?? null;
        $html .= '<td class="pdf-table-numeric" style="'.$zoneColStyle.$compactCellStyle.$matrixDataPadding.$singleLineValueStyle.'text-align:right;">'.($cell === null ? '—' : ($zoneId === 'component_total' ? '<strong>'.htmlspecialchars($cell['display_price']).'</strong>' : htmlspecialchars($cell['display_price']))).'</td>';
    }
    if ($hasHints) { $html .= '<td style="'.$hintCellStyle.$matrixDataPadding.'">'.htmlspecialchars((string)($row['hint'] ?? '')).'</td>'; }
    $html .= '</tr>';
}
$html .= '</tbody></table>';
if ($groupLegendItems) {
    $html .= '<p class="muted" style="margin:2px 0 6px 0;font-size:8.4pt;">Legende: '.htmlspecialchars(implode(', ', $groupLegendItems)).'</p>';
}
if (($group['tariff_basis'] ?? '') === 'PARCEL_COUNTRIES') {
    $html .= '<p class="muted">– = nicht verfügbar. ** Inselzuschlag (PLZ-Liste auf Anfrage).</p>';
}
$html .= \App\Views\OfferFreightBulkinessRenderer::html($group['bulkiness_rules_json']??null);
echo $html;
