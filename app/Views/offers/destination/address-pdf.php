<?php
$html = '<table style="width:100%;border-collapse:collapse;page-break-inside:avoid;"><tr>';
$html .= '<td style="width:22px;vertical-align:top;padding:1px 7px 0 0;">'.$iconHtml.'</td>';
$html .= '<td style="vertical-align:top;padding:0;">';
$html .= '<div style="font-size:7.5pt;line-height:1.2;text-transform:uppercase;letter-spacing:.06em;color:#555b66;font-weight:bold;margin-bottom:3px;">'.htmlspecialchars($roleLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
if ($label !== '') {
    $html .= '<div style="font-size:10.1pt;line-height:1.22;font-weight:bold;color:#111429;margin-bottom:3px;">'.htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
}
if ($name !== '') {
    $html .= '<div style="font-size:9.1pt;line-height:1.25;color:#111429;margin-bottom:3px;">'.htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
}
if ($street !== '') {
    $html .= '<div style="font-size:8.6pt;line-height:1.25;color:#2d3340;">'.htmlspecialchars($street, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
}
if ($placeCountry !== '') {
    $html .= '<div style="font-size:8.6pt;line-height:1.25;color:#2d3340;">'.htmlspecialchars($placeCountry, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
}
$html .= '</td></tr></table>';
echo $html;
