<?php
$html = '<table class="data"><thead><tr>';
foreach ($headers as $header) {
    $html .= '<th>'.htmlspecialchars((string)$header).'</th>';
}
$html .= '</tr></thead><tbody>';
foreach ($rows as $row) {
    if (!is_array($row)) { continue; }
    $html .= '<tr>';
    foreach ($headers as $i => $header) {
        $html .= '<td>'.htmlspecialchars((string)($row[$i] ?? '')).'</td>';
    }
    $html .= '</tr>';
}
echo $html.'</tbody></table>';
