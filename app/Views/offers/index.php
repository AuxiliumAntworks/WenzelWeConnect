<?php

\page_start($title, $subtitle);
\alert_saved();
$returnTo = wenzel_admin_list_return_url($_SERVER['REQUEST_URI'] ?? '/admin/offers', ['/admin/offers'], '/admin/offers');
$returnParam = rawurlencode($returnTo);
if ($scope === 'mine' && $offerListScope) { echo '<div class="uk-alert-primary" uk-alert><strong>Filter „Meine Angebote“ aktiv:</strong> '.e((string)($offerListScope['description'] ?? 'eigene Angebote')).'. <a href="/admin/offers?scope=all">Alle Angebote anzeigen</a></div>'; }
if ($approvalScopeActive) {
    if (!$approvalSchemaReady) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Freigabespalten fehlen.</strong><br>Die Freigabeliste kann erst nach angewendeter Freigabe-Migration vollständig genutzt werden.</div>';
    } elseif (!$approvalContactIds) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Kein Wenzel-Ansprechpartner verknüpft.</strong><br>Der angemeldete Benutzer ist keinem aktiven Wenzel-Ansprechpartner zugeordnet. Verknüpfung bitte in der Benutzerverwaltung setzen oder E-Mail-Adresse angleichen.</div>';
    } else {
        echo '<div class="uk-alert-primary" uk-alert><strong>Filter „Meine Freigaben“ aktiv:</strong> Freigaben für '.e(implode(', ', $approvalContactLabels) ?: ('Kontakt #'.implode(', #', $approvalContactIds))).'. <a href="/admin/offers?scope=all">Alle Angebote anzeigen</a></div>';
    }
}
$scopeButtons = '';
if ($scope !== '') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/admin/offers?scope=all"><span uk-icon="list"></span> Alle Angebote</a>'; }
if ($scope !== 'mine') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/admin/offers?scope=mine"><span uk-icon="user"></span> Meine Angebote</a>'; }
if ($scope !== 'approvals') { $scopeButtons .= '<a class="uk-button uk-button-default" href="/admin/offers?scope=approvals"><span uk-icon="check"></span> Meine Freigaben</a>'; }
$scopeHidden = in_array($scope, ['mine', 'approvals'], true) ? '<input type="hidden" name="scope" value="'.e($scope).'">' : '';
$resetUrl = '/admin/offers?'.http_build_query(array_filter(['scope' => in_array($scope, ['mine', 'approvals'], true) ? $scope : null, '_filter_reset' => 1], static fn(mixed $value): bool => $value !== null));
echo '<div class="w-actionbar w-offers-actionbar"><form class="w-filter-grid" method="get" id="offersFilterForm">'.$scopeHidden.'<input type="hidden" name="page" value="1"><input type="hidden" name="per_page" value="'.(int)$pagination['per_page'].'"><div><label>Livesuche</label><input class="uk-input" id="offersLiveSearch" name="q" placeholder="Angebotsnummer, Titel, Projekt, Kunde, Firma" value="'.e($q).'" autocomplete="off"></div><div><label>Status</label><select class="uk-select" name="status" id="offersStatusFilter"><option value="">Alle Stati</option>';
foreach ($statusOptions as $key => $label) { echo '<option value="'.e((string)$key).'"'.selected($status, (string)$key).'>'.e((string)$label).'</option>'; }
echo '</select></div><div><label>Anbietendes Unternehmen</label><select class="uk-select" name="offer_company_id"><option value="0">Alle Unternehmen</option>';
foreach($offerCompanies as $company) echo '<option value="'.(int)$company['id'].'"'.selected($offerCompanyId,(int)$company['id']).'>'.e((string)$company['name']).'</option>';
echo '</select></div><div><button class="uk-button uk-button-default">Filtern</button></div><div><a class="uk-button uk-button-default" href="'.e($resetUrl).'" data-filter-reset="true"><span uk-icon="refresh"></span> Zurücksetzen</a></div></form><div class="w-actions">'.$scopeButtons.'<a class="uk-button uk-button-default" href="/admin/offers/trash"><span uk-icon="trash"></span> Papierkorb</a><a class="uk-button uk-button-default" href="/admin/settings/offer-numbering">Einstellungen</a><a class="uk-button w-primary" href="/admin/offers/create?return_to='.$returnParam.'"><span uk-icon="plus"></span> Angebot anlegen</a></div></div><div class="w-muted w-small uk-margin-small-bottom" id="offersLiveSearchInfo">'.($q !== '' ? ((int)$total.' Treffer im Gesamtbestand') : '').'</div>';
echo wenzel_admin_pagination_controls($pagination);
$ownerInitials = static function (string $name): string {
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $parts = array_values(array_filter($parts, static fn(string $part): bool => $part !== ''));
    if (!$parts) { return '—'; }
    $first = mb_substr($parts[0], 0, 1, 'UTF-8');
    $last = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first.$last, 'UTF-8');
};
echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Angebot</th><th>Anbietende Firma</th><th>Inhaber</th><th>Kunde</th><th>Projekt</th><th>Angebotsdatum<br><span class="w-small w-muted">Gültig bis</span></th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
foreach ($offers as $offer) {
    $rowSearch = trim(implode(' ', array_filter([(string)($offer['offer_number'] ?? ''), (string)($offer['main_customer_number'] ?? ''), (string)($offer['customer_name'] ?? ''), (string)($offer['title'] ?? ''), (string)($offer['project_name'] ?? ''), (string)($offer['offer_date'] ?? ''), (string)($offer['valid_until'] ?? ''), (string)($offer['status'] ?? ''), (string)($statusOptions[(string)($offer['status'] ?? '')] ?? '')])));
    $approvalBadge = $approvalAction = '';
    if ($approvalScopeActive) {
        $meta = wenzel_offer_approval_status_meta(wenzel_offer_approval_status($offer));
        $approvalBadge = '<div class="uk-margin-small-top"><span class="uk-label '.e((string)$meta['class']).'">Freigabe: '.e((string)$meta['label']).'</span></div>';
        $approvalAction = '<a class="uk-button uk-button-primary uk-button-small" href="/admin/offers/approval?id='.(int)$offer['id'].'"><span uk-icon="check"></span> Freigabe</a>';
    }
    $version = max(1, (int)($offer['version_number'] ?? 1));
    $rootId = (int)($offer['version_root_id'] ?? 0);
    $versionMeta = $version > 1 ? '<div class="w-small"><span class="uk-label w-badge-active">Version '.$version.'</span>'.($rootId > 0 ? ' <a class="w-muted" href="/admin/offers/show?id='.$rootId.'">Basisangebot</a>' : '').'</div>' : (($rootId === (int)$offer['id'] && $rootId > 0) ? '<div class="w-small"><span class="uk-label">Version 1</span></div>' : '');
    $offerDate = !empty($offer['offer_date']) ? date('d.m.Y', strtotime((string)$offer['offer_date'])) : '—';
    $validUntil = !empty($offer['valid_until']) ? date('d.m.Y', strtotime((string)$offer['valid_until'])) : '—';
    $rowClass = match (wenzel_offer_status_key((string)($offer['status'] ?? ''))) { 'accepted' => ' w-offer-list-row--accepted', 'rejected' => ' w-offer-list-row--rejected', default => '' };
    $ownerName = trim((string)($offer['owner_name'] ?? ''));
    $ownerLabel = $ownerName !== '' ? $ownerName : 'Datensatzinhaber nicht hinterlegt';
    $ownerAvatar = '<span class="wc-owner-avatar'.($ownerName === '' ? ' wc-owner-avatar--empty' : '').'" title="'.e($ownerLabel).'" uk-tooltip="title: '.e($ownerLabel).'; pos: top">'.e($ownerInitials($ownerName)).'</span>';
    echo '<tr id="offer-'.(int)$offer['id'].'" class="js-offer-row'.$rowClass.'" data-search="'.e(mb_strtolower($rowSearch.' '.$ownerName.' '.(string)($offer['offer_company_name']??''))).'"><td><strong>'.e($offer['offer_number']).'</strong>'.$versionMeta.'<div class="w-small w-muted">'.e($offer['main_customer_number'] ?: '—').'</div></td><td>'.e((string)($offer['offer_company_name']??'—')).'<div class="w-small w-muted">'.e((string)($offer['offer_company_prefix']??'')).'</div></td><td class="wc-owner-cell">'.$ownerAvatar.'</td><td>'.wenzel_truncated_tooltip_html((string)($offer['customer_name'] ?? '')).'<div class="w-small w-muted">'.wenzel_truncated_tooltip_html((string)($offer['title'] ?? '')).'</div></td><td>'.e($offer['project_name'] ?: '—').'</td><td>'.e($offerDate).'<div class="w-small w-muted">gültig bis '.e($validUntil).'</div></td><td>'.offer_status_label($offer['status']).$approvalBadge.'</td><td><div class="w-table-actions">'.$approvalAction.'<a class="uk-button uk-button-default uk-button-small w-icon-button" href="/admin/offers/pdf?id='.(int)$offer['id'].'" target="_blank" rel="noopener" title="PDF öffnen" aria-label="PDF öffnen"><span uk-icon="file-pdf"></span></a><a class="uk-button uk-button-default uk-button-small" href="/admin/offers/show?id='.(int)$offer['id'].'">Details</a><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/admin/offers/edit?id='.(int)$offer['id'].'&return_to='.$returnParam.'" title="Angebot bearbeiten" aria-label="Angebot bearbeiten"><span uk-icon="pencil"></span></a><form method="post" action="/admin/offers/hide" class="uk-display-inline" onsubmit="return confirm(&quot;Angebot in den Papierkorb verschieben? Es wird nur ausgeblendet und kann wiederhergestellt werden.&quot;);">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$offer['id'].'"><button class="uk-button uk-button-default uk-button-small w-icon-button" type="submit" title="In Papierkorb verschieben" aria-label="In Papierkorb verschieben"><span uk-icon="trash"></span></button></form></div></td></tr>';
}
if (!$offers) { echo '<tr><td colspan="8"><div class="w-empty">Noch keine Angebote vorhanden. Lege das erste Angebot an, um die Struktur zu testen.</div></td></tr>'; }
echo '</tbody></table></div>'.wenzel_admin_pagination_controls($pagination);
echo wenzel_admin_server_live_search_script('offersLiveSearch');
\page_end();
