<?php
$sectionStyle = $keepTogether
    ? 'margin:0 0 7mm 0;page-break-inside:avoid;'
    : 'margin:0 0 7mm 0;page-break-inside:auto;';
$out = '<div class="logistics-services-section" style="'.$sectionStyle.'">';
if ($showTitle && trim($sectionTitle) !== '') {
    $out .= '<div style="font-size:10.8pt;line-height:1.25;font-weight:bold;color:#111429;margin:0 0 3mm 0;padding:0 0 1.2mm 0;border-bottom:0.25mm solid #d8dde6;">'.htmlspecialchars($sectionTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
}
echo $out.$inner.'</div>';
