<?php
// PDF-optimierte Darstellung: keine breite Datentabelle, sondern ein ruhiger Routenblock.
// mPDF rendert Tabellen wesentlich stabiler als Flex/Grid; deshalb wird die Route als
// 3-spaltige Tabelle mit optischer Mittelachse aufgebaut.
$html = '<div class="destination-route-output" style="margin:2px 0 10px 0;page-break-inside:avoid;">';
$html .= '<table style="width:100%;border-collapse:collapse;table-layout:fixed;border-top:1px solid #d8dde6;border-bottom:1px solid #d8dde6;page-break-inside:avoid;">';
$html .= '<tr>';
$html .= '<td style="width:46%;vertical-align:top;padding:10px 12px 10px 0;">'.$pickupHtml.'</td>';
$html .= '<td style="width:8%;vertical-align:middle;text-align:center;padding:0;border-left:1px solid #e5e9ef;border-right:1px solid #e5e9ef;">';
$html .= '<div style="font-size:12pt;line-height:1;color:#111429;font-weight:bold;text-align:center;">&#8594;</div>';
$html .= '</td>';
$html .= '<td style="width:46%;vertical-align:top;padding:10px 0 10px 12px;">'.$deliveryHtml.'</td>';
$html .= '</tr>';
$html .= '</table>';
$html .= '</div>';
echo $html;
