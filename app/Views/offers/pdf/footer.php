<?php
// leftHtml is generated exclusively by PdfFooterTemplateService.
$left = $leftHtml ?? nl2br(htmlspecialchars($left, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
$dark = htmlspecialchars($dark ?? '#111429', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$accent = htmlspecialchars($accent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
echo '<div style="font-size:'.$fontSize.'pt;color:'.$dark.';border-top:0.25mm solid '.$accent.';padding-top:1.6mm;width:100%;font-family:inherit;">'
    . '<table style="width:100%;border-collapse:collapse;font-size:'.$fontSize.'pt;line-height:1.15;"><tr>'
    . '<td style="width:70%;text-align:left;vertical-align:middle;color:'.$dark.';letter-spacing:0.05mm;font-size:'.$fontSize.'pt;line-height:1.15;">'.$left.'</td>'
    . '<td style="width:30%;text-align:right;vertical-align:middle;color:#555;font-size:'.$fontSize.'pt;line-height:1.15;">Seite {PAGENO} von {nbpg}</td>'
    . '</tr></table></div>';
