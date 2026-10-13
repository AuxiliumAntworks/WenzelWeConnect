<?php
$headerDivider = !empty($headerDivider) && count($headers) > 0;
$columnStyle = $headerDivider ? ' style="width:'.(100 / count($headers)).'%;"' : '';
// Apply the global PDF price/tariff rule to the final semantic value column.
$lastColumn = array_key_last($headers);
$lastHeading = $lastColumn === null ? '' : mb_strtolower(trim(strip_tags((string)$headers[$lastColumn])), 'UTF-8');
if ($lastColumn !== null && preg_match('/\b(?:preis(?:e)?|einzelpreis|gesamtpreis|nettopreis|bruttopreis|aufpreis|tarif(?:e)?|aufschlag|zuschlag|prämie(?:n)?|praemie(?:n)?|betrag|kosten|summe|price|tariff|premium|amount)\b/iu', $lastHeading)) {
    $rightAlignedColumns = array_unique(array_merge($rightAlignedColumns ?? [], [$lastColumn]));
}
$columnClasses = [];
foreach ($headers as $i => $header) {
    $classes = [];
    if ($i === 0 && !empty($flushLeft)) { $classes[] = 'data-cell-flush-left'; }
    // The LVS SP premium is also numeric, even before the final LP column.
    $isSpPremium = preg_match('/^prämie\s+sp\s+in\s+eur$/iu', trim((string)$header)) === 1;
    if ($isSpPremium || in_array($i, $rightAlignedColumns ?? [], true)) { $classes[] = 'pdf-table-numeric'; }
    $columnClasses[$i] = $classes ? ' class="'.implode(' ', $classes).'"' : '';
}
// mPDF simpleTables ignores individual header-cell borders; draw on the header table.
$tableClass = 'data'.(!empty($compactRows) ? ' data-rows-compact' : '');
$html = '<table class="'.$tableClass.'"'.($headerDivider ? ' style="border-bottom:0.2mm solid #999;margin-bottom:0;"' : '').'><thead><tr>';
foreach ($headers as $i => $header) {
    $html .= '<th'.$columnClasses[$i].$columnStyle.'>'.htmlspecialchars((string)$header).'</th>';
}
$html .= '</tr>';
// Keep natural column widths and repeated headers with mPDF simpleTables.
if (!empty($headerRowDivider)) {
    $html .= '<tr><td colspan="'.count($headers).'" class="pdf-row-divider-cell"><hr class="pdf-row-divider"></td></tr>';
}
$html .= '</thead>';
if ($headerDivider) {
    $html .= '</table><table class="'.$tableClass.'" style="margin-top:0;">';
}
$html .= '<tbody>';
$inFuelNoteTable = false;
foreach ($rows as $row) {
    if (!is_array($row)) { continue; }
    // A fuel continuation note is prose, not a diesel-price range. Keep the
    // existing columns in separate tables instead of a page-edge colspan.
    $isFuelNote = !empty($fuelNotesFullWidth)
        && preg_match('/^\s*je weitere\b/iu', (string)($row[0] ?? '')) === 1
        && count(array_filter($row, static fn($cell) => trim((string)$cell) !== '')) === 1;
    if ($isFuelNote !== $inFuelNoteTable) {
        $html .= '</tbody></table><table class="'.$tableClass.'" style="margin-top:0;"><tbody>';
        $inFuelNoteTable = $isFuelNote;
    }
    if ($isFuelNote) {
        $html .= '<tr><td'.(!empty($flushLeft) ? ' class="data-cell-flush-left"' : '').'>'.htmlspecialchars((string)$row[0]).'</td></tr>';
        continue;
    }
    $html .= '<tr>';
    foreach ($headers as $i => $header) {
        $html .= '<td'.$columnClasses[$i].$columnStyle.'>'.htmlspecialchars((string)($row[$i] ?? '')).'</td>';
    }
    $html .= '</tr>';
}
echo $html.'</tbody></table>';
