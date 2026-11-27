<?php
declare(strict_types=1);
/**
 * Gemeinsame Angebotstabelle für /system/offers und den Kunden-Tab „Angebote & Ausschreibungen“.
 * Nutzerauftrag 04.11.2026: Beide Listen sind inhaltlich gleich; nur der Kundenname entfällt im Kundenbereich
 * ($showCustomer=false). Änderungen an Spalten, Zeileninhalt oder Aktionen ausschließlich hier vornehmen.
 *
 * Erwartet: $offers (mit status_key/status_html, sales_contact_names, dispatcher_contact_names),
 * $canViewOfferSalesPotential, $tenantId, $statusOptions. Optional: $showCustomer, $approvalScopeActive,
 * $returnParam, $rowIdPrefix, $rowClass, $emptyText.
 */
$offerRowViews = new \App\Views\ViewRenderer();
$offers = $offers ?? [];
$tenantId = (int)($tenantId ?? 0);
$tenantSuffix = $tenantId ? '&tenant='.$tenantId : '';
$showCustomer = $showCustomer ?? true;
$approvalScopeActive = !empty($approvalScopeActive);
$canViewOfferSalesPotential = !empty($canViewOfferSalesPotential);
$statusOptions = $statusOptions ?? [];
$returnParam = (string)($returnParam ?? rawurlencode('/system/offers'));
$rowIdPrefix = (string)($rowIdPrefix ?? 'offer-');
$rowClass = trim((string)($rowClass ?? ''));
$emptyText = (string)($emptyText ?? 'Keine Angebote für die gewählten Filter gefunden.');
$ownerInitials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn(string $part): bool => $part !== ''));
    if (!$parts) { return '—'; }
    $first = mb_substr($parts[0], 0, 1, 'UTF-8');
    $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first.$last, 'UTF-8');
};
$roleAvatars = static function (array $names, string $roleClass) use ($ownerInitials): string {
    $names = array_values(array_unique(array_filter(array_map(static fn(mixed $name): string => trim((string)$name), $names))));
    if (!$names) { return '<span class="wc-owner-avatar wc-owner-avatar--empty" title="Nicht zugeordnet">—</span>'; }
    $html = '<span class="wc-offer-role-avatars" aria-label="'.e(implode(', ', $names)).'">';
    foreach ($names as $name) {
        $html .= '<span class="wc-owner-avatar '.e($roleClass).'" title="'.e($name).'" uk-tooltip="title: '.e($name).'; pos: top">'.e($ownerInitials($name)).'</span>';
    }
    return $html.'</span>';
};
$columnCount = ($canViewOfferSalesPotential ? 8 : 7);
echo '<div class="uk-card uk-card-default w-card w-table-card w-entity-mobile-list-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle w-entity-mobile-list w-offer-list-table"><thead><tr><th>Angebot</th><th class="wc-owner-cell">Inh.</th><th class="wc-owner-cell" title="Kundenbetreuer">KB</th><th class="wc-owner-cell" title="Disponent">D</th><th>'.($showCustomer ? 'Kunde / Projekt / Angebot' : 'Projekt / Angebot').'</th><th>Datum<br><span class="w-small w-muted">Gültig bis</span></th>'.($canViewOfferSalesPotential ? '<th>Umsatzpotenzial</th>' : '').'<th class="uk-text-right">Status / Aktion</th></tr></thead><tbody>';
foreach ($offers as $offer) {
    $offerId = (int)$offer['id'];
    $rowSearch = trim(implode(' ', array_filter([(string)($offer['offer_number'] ?? ''), (string)($offer['main_customer_number'] ?? ''), $showCustomer ? (string)($offer['customer_name'] ?? '') : '', (string)($offer['title'] ?? ''), (string)($offer['project_name'] ?? ''), (string)($offer['offer_date'] ?? ''), (string)($offer['valid_until'] ?? ''), (string)($offer['status'] ?? ''), (string)($statusOptions[(string)($offer['status'] ?? '')] ?? '')])));
    $approvalBadge = $approvalAction = '';
    if ($approvalScopeActive) {
        $meta = \App\Services\OfferApprovalService::statusMeta(\App\Services\OfferApprovalService::status($offer));
        $approvalBadge = '<div class="uk-margin-small-top"><span class="uk-label '.e((string)$meta['class']).'">Freigabe: '.e((string)$meta['label']).'</span></div>';
        $approvalAction = '<a class="uk-button uk-button-primary uk-button-small" title="Freigabe prüfen" aria-label="Freigabe prüfen" href="/system/offers/approval?id='.$offerId.'"><span uk-icon="check"></span><span class="w-offer-list-desktop-label">Freigabe</span><span class="w-offer-list-mobile-label">Freigabe prüfen</span></a>';
    }
    $offerDate = !empty($offer['offer_date']) ? date('d.m.Y', strtotime((string)$offer['offer_date'])) : '—';
    $validUntil = !empty($offer['valid_until']) ? date('d.m.Y', strtotime((string)$offer['valid_until'])) : '—';
    $mobileOfferDate = $offerDate;
    $mobileValidUntil = $validUntil;
    $validityRevocationText = (string)($offer['validity_revocation_text'] ?? '');
    $statusRowClass = match ($offer['status_key'] ?? '') { 'accepted' => ' w-offer-list-row--accepted', 'rejected' => ' w-offer-list-row--rejected', default => '' };
    $ownerName = \App\Services\PersonNameService::admin(['name'=>$offer['owner_name'] ?? '']);
    $ownerLabel = $ownerName !== '' ? $ownerName : 'Datensatzinhaber nicht hinterlegt';
    $ownerAvatar = '<span class="wc-owner-avatar'.($ownerName === '' ? ' wc-owner-avatar--empty' : '').'" title="'.e($ownerLabel).'" uk-tooltip="title: '.e($ownerLabel).'; pos: top">'.e($ownerInitials($ownerName)).'</span>';
    $salesNames = (array)($offer['sales_contact_names'] ?? []);
    $dispatcherNames = (array)($offer['dispatcher_contact_names'] ?? []);
    $roleSearch = implode(' ', array_merge($salesNames, $dispatcherNames));
    $detailsAction = '<a class="uk-button uk-button-default uk-button-small w-icon-button w-offer-list-open-action" href="/system/offers/show?id='.$offerId.$tenantSuffix.'" title="Angebot öffnen" aria-label="Angebot öffnen"><span uk-icon="eye"></span></a>';
    // Nutzerauftrag 12.11.2026: PDF-Icon links vom Status (Desktop), nicht mehr in der Aktionszeile.
    $pdfAction = '<a class="uk-button uk-button-default uk-button-small w-icon-button w-offer-list-secondary-action" href="/system/offers/pdf?id='.$offerId.'" target="wc-offer-pdf-'.$offerId.'" title="PDF öffnen" aria-label="PDF öffnen"><span uk-icon="file-pdf"></span><span class="w-offer-list-mobile-label">PDF</span></a>';
    $editAction = '<a class="uk-button uk-button-default uk-button-small w-icon-button w-offer-list-secondary-action" href="/system/offers/edit?id='.$offerId.'&return_to='.$returnParam.'" title="Angebot bearbeiten" aria-label="Angebot bearbeiten"><span uk-icon="pencil"></span><span class="w-offer-list-mobile-label">Bearbeiten</span></a>';
    // Entscheidung E2 (26.11.2026): im Mandantenweg je Zeile nach Mandantenrecht und Objektbereich (OfferListRowService).
    $rowActions = $tenantId ? (array)($offer['list_actions'] ?? []) : ['pdf'=>true, 'edit'=>true, 'approval'=>true];
    if (empty($rowActions['pdf'])) { $pdfAction = ''; }
    if (empty($rowActions['edit'])) { $editAction = ''; }
    if (empty($rowActions['approval'])) { $approvalAction = ''; }
    $actions = '<div class="w-table-actions w-offer-list-actions'.($approvalAction !== '' ? ' has-approval-action' : '').'"><div class="w-offer-list-actions__row w-offer-list-actions__row--primary">'.$approvalAction.$detailsAction.$editAction.'</div></div>';
    $mobilePdfAction = '<a class="w-mobile-offer-quick-action" href="/system/offers/pdf?id='.$offerId.'" target="wc-offer-pdf-'.$offerId.'" title="PDF öffnen" aria-label="PDF öffnen"><span uk-icon="file-pdf"></span></a>';
    $mobileEditAction = '<a class="w-mobile-offer-quick-action" href="/system/offers/edit?id='.$offerId.'&return_to='.$returnParam.'" title="Angebot bearbeiten" aria-label="Angebot bearbeiten"><span uk-icon="pencil"></span></a>';
    $mobileApprovalAction = $approvalAction !== '' ? '<a class="w-mobile-offer-approval-action" href="/system/offers/approval?id='.$offerId.'"><span uk-icon="check"></span> Freigabe prüfen</a>' : '';
    if (empty($rowActions['pdf'])) { $mobilePdfAction = ''; }
    if (empty($rowActions['edit'])) { $mobileEditAction = ''; }
    if (empty($rowActions['approval'])) { $mobileApprovalAction = ''; }
    $offerSalesPotentialHtml = $canViewOfferSalesPotential ? $offerRowViews->render('offers/sales-potential-list', ['offer'=>$offer]) : '';
    $mobilePeople = [
        ['label'=>'Inhaber', 'short'=>'INH', 'names'=>$ownerName !== '' ? $ownerName : 'Nicht zugeordnet', 'avatars'=>$ownerAvatar],
        ['label'=>'Kundenbetreuer', 'short'=>'KB', 'names'=>$salesNames ? implode(', ', $salesNames) : 'Nicht zugeordnet', 'avatars'=>$roleAvatars($salesNames, 'wc-owner-avatar--sales')],
        ['label'=>'Disposition', 'short'=>'DISPO', 'names'=>$dispatcherNames ? implode(', ', $dispatcherNames) : 'Nicht zugeordnet', 'avatars'=>$roleAvatars($dispatcherNames, 'wc-owner-avatar--dispatcher')],
    ];
    $mobileCustomerNumber = trim((string)($offer['main_customer_number'] ?? ''));
    $mobileOfferNumber = '<span class="w-mobile-offer-number">'.e((string)$offer['offer_number']).'</span>'.($mobileCustomerNumber !== '' ? '<span class="w-mobile-offer-customer-number">Kd. '.e($mobileCustomerNumber).'</span>' : '');
    $mobileProjectName = trim((string)($offer['project_name'] ?? ''));
    $offerTitleHtml = \App\Views\TextDisplay::truncated((string)($offer['title'] ?? ''), 50, '');
    $offerDescriptionLine = implode(' | ', array_filter([e($mobileProjectName), $offerTitleHtml], static fn(string $value): bool => $value !== ''));
    $customerName = (string)($offer['customer_name'] ?? '');
    $mobileHeading = $showCustomer
        ? '<strong class="w-mobile-list-summary__title">'.e($customerName).'</strong><div class="w-mobile-list-summary__subtitle">'.$offerDescriptionLine.'</div>'
        : '<strong class="w-mobile-list-summary__title">'.($offerDescriptionLine !== '' ? $offerDescriptionLine : '—').'</strong>';
    $mobileCardLabel = 'Angebot '.(string)$offer['offer_number'].($showCustomer ? ' von '.$customerName : '').' öffnen';
    $mobileOfferSummary = '<div class="w-mobile-offer-summary"><a class="w-mobile-offer-card-link" href="/system/offers/show?id='.$offerId.$tenantSuffix.'" aria-label="'.e($mobileCardLabel).'"></a><div class="w-mobile-list-summary__head"><span class="w-mobile-list-summary__eyebrow">'.$mobileOfferNumber.'</span><div class="w-mobile-offer-summary__status">'.$offer['status_html'].'</div></div><div class="w-mobile-offer-heading"><div class="w-mobile-offer-summary__main">'.$mobileHeading.'</div><div class="w-mobile-offer-quick-actions">'.$mobilePdfAction.$mobileEditAction.'</div></div><div class="w-mobile-offer-context"><div class="w-mobile-offer-dates"><div class="w-mobile-offer-dates__point"><span>Vom</span><strong>'.e($mobileOfferDate).'</strong></div><span class="w-mobile-offer-dates__line" aria-hidden="true"></span><div class="w-mobile-offer-dates__point"><span>Bis</span><strong>'.e($mobileValidUntil).'</strong>'.($validityRevocationText !== '' ? '<small class="w-muted">'.e($validityRevocationText).'</small>' : '').'</div></div><div class="w-mobile-offer-team" aria-label="Zuständigkeiten"><span class="w-mobile-offer-team__heading">Team</span><div class="w-mobile-offer-team__roster">';
    foreach ($mobilePeople as $person) { $mobileOfferSummary .= '<span class="w-mobile-offer-team__person" title="'.e((string)$person['label'].': '.(string)$person['names']).'"><span class="w-mobile-offer-team__avatars">'.$person['avatars'].'</span><small>'.e((string)$person['short']).'</small></span>'; }
    $mobileOfferSummary .= '</div></div></div>'.$mobileApprovalAction.$approvalBadge.$offerSalesPotentialHtml.'</div>';
    $descriptionCell = ($showCustomer ? '<div class="w-offer-list-customer">'.\App\Views\TextDisplay::truncated($customerName).'</div>' : '').'<div class="w-small w-muted w-offer-list-title">'.$offerDescriptionLine.'</div>';
    $searchText = mb_strtolower($rowSearch.' '.$ownerName.' '.$roleSearch.' '.(string)($offer['offer_company_name'] ?? ''), 'UTF-8');
    echo '<tr id="'.e($rowIdPrefix).$offerId.'" class="js-offer-row'.($rowClass !== '' ? ' '.e($rowClass) : '').$statusRowClass.'" data-row-link="/system/offers/show?id='.$offerId.$tenantSuffix.'" data-status="'.e((string)($offer['status_key'] ?? '')).'" data-company="'.(int)($offer['offer_company_id'] ?? 0).'" data-search="'.e($searchText).'"><td><div class="w-desktop-list-cell"><strong class="w-offer-number-nowrap">'.e((string)$offer['offer_number']).'</strong><div class="w-small w-muted">'.e((string)($offer['main_customer_number'] ?: '—')).'</div></div>'.$mobileOfferSummary.'</td><td class="wc-owner-cell w-mobile-list-secondary-cell">'.$ownerAvatar.'</td><td class="wc-owner-cell w-mobile-list-secondary-cell">'.$roleAvatars($salesNames, 'wc-owner-avatar--sales').'</td><td class="wc-owner-cell w-mobile-list-secondary-cell">'.$roleAvatars($dispatcherNames, 'wc-owner-avatar--dispatcher').'</td><td class="w-mobile-list-secondary-cell w-offer-list-description">'.$descriptionCell.'</td><td class="w-mobile-list-secondary-cell">'.e($offerDate).'<div class="w-small w-muted w-offer-list-valid-until">gültig bis '.e($validUntil).'</div>'.($validityRevocationText !== '' ? '<div class="w-small w-muted w-offer-list-valid-until-revocation">'.e($validityRevocationText).'</div>' : '').'</td>'.($canViewOfferSalesPotential ? '<td class="w-mobile-list-secondary-cell">'.$offerSalesPotentialHtml.'</td>' : '').'<td class="w-mobile-list-action-cell"><div class="w-offer-list-status-actions"><div class="w-offer-list-status-row">'.$pdfAction.'<div class="w-offer-list-status">'.$offer['status_html'].$approvalBadge.'</div></div>'.$actions.'</div></td></tr>';
}
if (!$offers) { echo '<tr><td colspan="'.$columnCount.'"><div class="w-empty">'.e($emptyText).'</div></td></tr>'; }
echo '</tbody></table></div>';
