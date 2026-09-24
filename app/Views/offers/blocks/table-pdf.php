<?php
$headerDivider = !empty($headerDivider) && count($headers) > 0;
$columnStyle = $headerDivider ? ' style="width:'.(100 / count($headers)).'%;"' : '';
// mPDF simpleTables ignores individual header-cell borders; draw on the header table.
$html = '<table class="data"'.($headerDivider ? ' style="border-bottom:0.2mm solid #999;margin-bottom:0;"' : '').'><thead><tr>';
foreach ($headers as $header) {
    $html .= '<th'.$columnStyle.'>'.htmlspecialchars((string)$header).'</th>';
}
$html .= '</tr></thead>';
if ($headerDivider) {
    $html .= '</table><table class="data" style="margin-top:0;">';
}
$html .= '<tbody>';
foreach ($rows as $row) {
    if (!is_array($row)) { continue; }
    $html .= '<tr>';
    foreach ($headers as $i => $header) {
        $html .= '<td'.$columnStyle.'>'.htmlspecialchars((string)($row[$i] ?? '')).'</td>';
    }
    $html .= '</tr>';
}
echo $html.'</tbody></table>';
