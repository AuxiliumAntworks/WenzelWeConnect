<?php
$html = '<div class="offer-block-additional-info" style="margin-top:8px;page-break-inside:avoid;">';
$html .= '<table style="width:100%;border-collapse:collapse;">';
foreach ($items as $item) {
    $label = htmlspecialchars((string)$item[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $value = htmlspecialchars((string)$item[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $html .= '<tr>';
    $html .= '<td style="width:28%;padding:3px 6px 3px 0;color:#6b7280;vertical-align:top;">'.$label.'</td>';
    $html .= '<td style="padding:3px 0;vertical-align:top;">'.$value.'</td>';
    $html .= '</tr>';
}
echo $html.'</table></div>';
