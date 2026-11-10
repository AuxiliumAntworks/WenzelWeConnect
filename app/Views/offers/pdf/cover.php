<?php
$afterCoverHtml = \App\Services\OfferPdfIntroduction::afterCover(get_defined_vars());
$coverLayout = \App\Services\OfferPdfCoverLayout::values($coverLayout ?? null);
echo \App\Services\OfferPdfCoverCompany::html($coverLayout, (float)($introPageMargins['left'] ?? 15), (float)($coverRightMm ?? 15));
if ($coverLayout['layout'] === 'stacked') {
    echo (new \App\Views\ViewRenderer())->render('offers/pdf/cover-stacked', get_defined_vars());
    return;
}
$headingAtTop = $coverLayout['layout'] === 'heading_top' && empty($repeatPageHeading);
$html = $headingAtTop ? (new \App\Views\ViewRenderer())->render('offers/pdf/cover-heading', get_defined_vars()) : '';
$customerLogoLimits = $customerLogoLimits ?? \App\Services\OfferCustomerLogoService::limits();
$customerLogoStyle = \App\Services\OfferCustomerLogoService::imageStyle($customerLogoLimits);
$customerLogoHtml = $customerLogoPath
    ? '<img src="'.htmlspecialchars($customerLogoPath, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" alt="Kundenlogo" style="'.$customerLogoStyle.'">'
    : '';
$customerLogoCombinedHtml = $customerLogoHtml;
$titleAtContentStart = \App\Services\OfferPdfCoverLayout::titleAtContentStart($coverLayout);
$coverHeadingHtml = '<div class="cover-heading-block"><div class="cover-title">'.((!empty($repeatPageHeading) || $headingAtTop) ? '&nbsp;' : htmlspecialchars($documentLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').' '.htmlspecialchars($documentNumber !== '' ? $documentNumber : (string)$offer['offer_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')).'</div>';
if (trim((string)$offer['title']) !== '') {
    $coverHeadingHtml .= '<div class="cover-subtitle">'.htmlspecialchars((string)$offer['title']).'</div>';
}
$coverHeadingHtml .= '</div>';
if ($titleAtContentStart) {
    $coverHeadingHtml = trim((string)$offer['title']) === '' ? '' : '<h3 style="margin:0;color:#111429;line-height:normal;">'.htmlspecialchars((string)$offer['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h3>';
}
$coverMetaHtml = '<table class="cover-meta">';
$coverMetaHtml .= '<tr><th>Kunde:</th><td>'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $customerLines)).'</td></tr>';
if ($coverAddress !== '') $coverMetaHtml .= '<tr><th>Adresse:</th><td>'.htmlspecialchars($coverAddress, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td></tr>';
if (!empty($offer['contact_email'])) $coverMetaHtml .= '<tr><th>E-Mail:</th><td>'.htmlspecialchars((string)$offer['contact_email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td></tr>';
if (!empty($offer['project_name'])) $coverMetaHtml .= '<tr><th>Projekt:</th><td>'.htmlspecialchars((string)$offer['project_name']).'</td></tr>';
if ($referenceOfferNumber !== '') $coverMetaHtml .= '<tr><th>Referenz-Angebot:</th><td>'.htmlspecialchars($referenceOfferNumber).'</td></tr>';
$coverMetaHtml .= '<tr><th>Angebotsdatum:</th><td>'.htmlspecialchars((string)($offerDateDisplay ?? ($offer['offer_date'] ?: date('Y-m-d')))).'</td></tr>';
$validityRow = \App\Services\OfferPdfCoverLayout::validityRow($offer, $coverLayout, $validUntilDisplay ?? null);
if ($validityRow !== null) {
    [$validityLabel, $validityValue] = $validityRow;
    $coverMetaHtml .= '<tr><th>'.htmlspecialchars($validityLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').':</th><td>'.htmlspecialchars($validityValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td></tr>';
}
// Widerrufsvorbehalt als eigene Zeile (nur Jahresofferte, siehe OfferValidityRevocation::pdfRow).
if (!empty($validityRevocationRow)) {
    $coverMetaHtml .= '<tr><th>'.htmlspecialchars((string)$validityRevocationRow[0], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').':</th><td>'.htmlspecialchars((string)$validityRevocationRow[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</td></tr>';
}
if ($processorContact) {
    $lines = $processorLines;
    if ($lines) { $coverMetaHtml .= '<tr><th>'.htmlspecialchars($coverProcessorLabel ?? 'Innendienst', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').':</th><td>'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines)).'</td></tr>'; }
}
if (!empty($salesOrderMailEmails)) {
    $coverMetaHtml .= '<tr><th>Auftragsmail:</th><td>'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $salesOrderMailEmails)).'</td></tr>';
}
if ($salesContact) {
    $lines = $salesLines;
    if ($lines) { $coverMetaHtml .= '<tr><th>Kundenbetreuer:</th><td>'.implode('<br>', array_map(static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $lines)).'</td></tr>'; }
}
$coverMetaHtml .= '</table>';
if ($introSeparate) {
    if ($customerLogoHtml !== '') { $html .= '<div class="cover-customer-logo">'.$customerLogoHtml.'</div>'; }
    if ($titleAtContentStart) { $html .= $coverHeadingHtml; $coverHeadingHtml = ''; }
    $html .= '<div class="cover-bottom">'.$coverHeadingHtml.'<div class="cover-spacer">&nbsp;</div><div class="cover-divider"></div><div class="cover-spacer">&nbsp;</div>'.$coverMetaHtml.'</div>'.$afterCoverHtml;
} else {
    $html .= '<div class="cover-combined"'.($titleAtContentStart ? ' style="padding-top:0;"' : '').'><table class="cover-combined-heading"><tr><td class="cover-combined-heading-main"'.($titleAtContentStart ? ' style="vertical-align:top;line-height:normal;"' : '').'>'.$coverHeadingHtml.'</td><td class="cover-combined-logo">'.$customerLogoCombinedHtml.'</td></tr></table><div class="cover-divider"></div>';
    $html .= $coverMetaHtml;
    if ($introContentHtml !== '') { $html .= '<div class="cover-combined-intro">'.$introContentHtml.'</div>'; }
    if ($combinedSignatureHtml !== '') { $html .= '<div class="cover-combined-signature">'.$combinedSignatureHtml.'</div>'; }
    $html .= '</div>'.$pageBreak;
}
echo $html;
