<?php
$html = '';
$customerLogoLimits = $customerLogoLimits ?? \App\Services\OfferCustomerLogoService::limits();
$customerLogoStyle = \App\Services\OfferCustomerLogoService::imageStyle($customerLogoLimits);
$customerLogoHtml = $customerLogoPath
    ? '<img src="'.htmlspecialchars($customerLogoPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="Kundenlogo" style="'.$customerLogoStyle.'">'
    : '';
$customerLogoCombinedHtml = $customerLogoHtml;
$coverHeadingHtml = '<div class="cover-heading-block"><div class="cover-title">'.htmlspecialchars($documentLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').' '.htmlspecialchars($documentNumber !== '' ? $documentNumber : (string)$offer['offer_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</div>';
if (trim((string)$offer['title']) !== '') {
    $coverHeadingHtml .= '<div class="cover-subtitle">'.htmlspecialchars((string)$offer['title']).'</div>';
}
$coverHeadingHtml .= '</div>';
$coverMetaHtml = '<table class="cover-meta">';
$coverMetaHtml .= '<tr><th>Kunde:</th><td>'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $customerLines)).'</td></tr>';
if ($coverAddress !== '') $coverMetaHtml .= '<tr><th>Adresse:</th><td>'.htmlspecialchars($coverAddress, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td></tr>';
if (!empty($offer['contact_email'])) $coverMetaHtml .= '<tr><th>E-Mail:</th><td>'.htmlspecialchars((string)$offer['contact_email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td></tr>';
if (!empty($offer['project_name'])) $coverMetaHtml .= '<tr><th>Projekt:</th><td>'.htmlspecialchars((string)$offer['project_name']).'</td></tr>';
if ($referenceOfferNumber !== '') $coverMetaHtml .= '<tr><th>Referenz-Angebot:</th><td>'.htmlspecialchars($referenceOfferNumber).'</td></tr>';
$coverMetaHtml .= '<tr><th>Angebotsdatum:</th><td>'.htmlspecialchars((string)($offerDateDisplay ?? ($offer['offer_date'] ?: date('Y-m-d')))).'</td></tr>';
$coverMetaHtml .= '<tr><th>Gültig bis:</th><td>'.htmlspecialchars((string)($validUntilDisplay ?? ($offer['valid_until'] ?: '-'))).'</td></tr>';
if ($processorContact) {
    $lines = $processorLines;
    if ($lines) { $coverMetaHtml .= '<tr><th>Innendienst:</th><td>'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines)).'</td></tr>'; }
}
if ($salesContact) {
    $lines = $salesLines;
    if ($lines) { $coverMetaHtml .= '<tr><th>Außendienst:</th><td>'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines)).'</td></tr>'; }
}
$coverMetaHtml .= '</table>';
if ($introSeparate) {
    if ($customerLogoHtml !== '') { $html .= '<div class="cover-customer-logo">'.$customerLogoHtml.'</div>'; }
    $html .= '<div class="cover-bottom">'.$coverHeadingHtml.'<div class="cover-spacer">&nbsp;</div><div class="cover-divider"></div><div class="cover-spacer">&nbsp;</div>'.$coverMetaHtml.'</div>'.$pageBreak;
    if ($introContentHtml !== '') { $html .= $introContentHtml.$pageBreak; }
} else {
    $html .= '<div class="cover-combined"><table class="cover-combined-heading"><tr><td class="cover-combined-heading-main">'.$coverHeadingHtml.'</td><td class="cover-combined-logo">'.$customerLogoCombinedHtml.'</td></tr></table><div class="cover-divider"></div>';
    $html .= $coverMetaHtml;
    if ($introContentHtml !== '') { $html .= '<div class="cover-combined-intro">'.$introContentHtml.'</div>'; }
    if ($combinedSignatureHtml !== '') { $html .= '<div class="cover-combined-signature">'.$combinedSignatureHtml.'</div>'; }
    $html .= '</div>'.$pageBreak;
}
echo $html;
