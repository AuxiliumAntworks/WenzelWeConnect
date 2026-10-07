<?php
declare(strict_types=1);
$contactCount = count($contacts);
    $deletedCount = count(array_filter($contacts, static fn($r) => !empty($r['deleted_at'])));
    $activeCount = count(array_filter($contacts, static fn($r) => empty($r['deleted_at']) && !empty($r['is_active'])));
    $pdfCount = count(array_filter($contacts, static fn($r) => !empty($r['show_on_pdf_default'])));
    $inactiveCount = $contactCount - $activeCount - $deletedCount;
    echo '<div class="uk-card uk-card-default w-card w-contact-admin-card w-contact-master-card"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove">Mitarbeiter</h3><p class="w-card-subtitle">Ansprechpartner suchen, filtern und bearbeiten.</p></div><div class="w-actions"><a class="uk-button w-primary uk-button-small" href="/system/settings/contacts?'.e($contactTenantQuery).'new=contact#contact-editor" data-contact-editor-open><span uk-icon="plus"></span> Mitarbeiter anlegen</a></div></div>';
    echo '<div class="w-contact-summary w-contact-summary-pro"><button type="button" class="w-contact-metric is-active" data-quick=""><strong>'.(int)$contactCount.'</strong><span>Gesamt</span></button><button type="button" class="w-contact-metric" data-quick="active"><strong>'.(int)$activeCount.'</strong><span>Aktiv</span></button><button type="button" class="w-contact-metric" data-quick="inactive"><strong>'.(int)$inactiveCount.'</strong><span>Inaktiv</span></button>'.($showDeletedContacts?'<button type="button" class="w-contact-metric" data-quick="deleted"><strong>'.(int)$deletedCount.'</strong><span>Gelöscht</span></button>':'<button type="button" class="w-contact-metric" data-quick="pdf"><strong>'.(int)$pdfCount.'</strong><span>PDF-Standard</span></button>').'</div>';
    echo '<div class="w-contact-filterbar w-contact-filterbar-pro uk-grid-small" uk-grid>';
    echo '<div class="uk-width-expand@m"><label class="w-filter-label">Suche</label><div class="w-contact-search"><span uk-icon="search"></span><input class="uk-input uk-form-small" id="contactSearch" type="search" placeholder="Name, Funktion, E-Mail, Telefon ..."></div></div>';
    echo '<div class="uk-width-1-5@m"><label class="w-filter-label">Bereich</label><select class="uk-select uk-form-small" id="contactAreaFilter"><option value="">Alle</option>';
    foreach ($contactAreas as $a) { echo '<option value="'.e(mb_strtolower((string)$a['name'])).'">'.e($a['name']).'</option>'; }
    echo '</select></div>';
    echo '<div class="uk-width-1-5@m"><label class="w-filter-label">Rolle</label><select class="uk-select uk-form-small" id="contactRoleFilter"><option value="">Alle</option>';
    foreach ($contactRoles as $r) { echo '<option value="'.e(mb_strtolower((string)$r['name'])).'">'.e($r['name']).'</option>'; }
    echo '</select></div>';
    echo '<div class="uk-width-1-5@m"><label class="w-filter-label">Status</label><select class="uk-select uk-form-small" id="contactStatusFilter"><option value=""'.selected($contactStatusFilter, '').'>Alle</option><option value="active"'.selected($contactStatusFilter, 'active').'>Aktiv</option><option value="inactive"'.selected($contactStatusFilter, 'inactive').'>Inaktiv</option><option value="pdf"'.selected($contactStatusFilter, 'pdf').'>PDF an</option><option value="nopdf"'.selected($contactStatusFilter, 'nopdf').'>PDF aus</option>'.(current_user_is_superadmin() && $hasContactSoftDelete?'<option value="deleted"'.selected($contactStatusFilter, 'deleted').'>Gelöscht</option>':'').'</select></div>';
	    echo '</div>';
    echo '<style>.w-table-sort{appearance:none;background:transparent;border:0;padding:0;color:inherit;font:inherit;font-weight:700;text-align:left;cursor:pointer}.w-table-sort span{display:inline-block;min-width:1em;margin-left:4px;color:#6b7280}.uk-text-right .w-table-sort{text-align:right}</style>';
    echo '<div class="w-contact-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle w-contact-admin-table w-contact-admin-table-pro js-sortable-table"><thead><tr><th><button type="button" class="w-table-sort" data-sort-key="name">Mitarbeiter <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="area">Bereich / Rolle <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="contact">Kontakt <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="pdf">PDF <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="user">Benutzer <span aria-hidden="true"></span></button></th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="contactRows">';
    foreach(\App\Services\PersonNameService::forList($contacts) as $c) {
        $isDeletedContact = !empty($c['deleted_at']);
        $contactAdminName = \App\Services\PersonNameService::admin($c);
        $areaLabel = trim((string)($c['area_name'] ?: $c['department_name'] ?: ''));
        $roleLabel = trim((string)($c['contact_role_name'] ?? ''));
        $functionLabel = trim((string)($c['function_title'] ?? ($c['role_title'] ?? '')));
        $searchText = mb_strtolower(trim($contactAdminName.' '.($c['name'] ?? '').' '.$areaLabel.' '.$roleLabel.' '.$functionLabel.' '.($c['email'] ?? '').' '.($c['email_secondary'] ?? '').' '.($c['phone'] ?? '').' '.($c['mobile'] ?? '')));
        $linkedUsers = $linkedUsersByContact[(int)$c['id']] ?? [];
        $linkedUserLabel = '—';
        if ($linkedUsers) {
            $names = [];
            foreach (\App\Services\PersonNameService::forList($linkedUsers) as $linkedUser) { $names[] = \App\Services\PersonNameService::admin($linkedUser, 'name') ?: (string)($linkedUser['email'] ?: 'Benutzer #'.(int)$linkedUser['id']); }
            $linkedUserLabel = implode(', ', $names);
        }
        $phoneLine = trim((string)(($c['phone'] ?? '') ?: ($c['mobile'] ?? '')));
        $statusKey = $isDeletedContact ? 'deleted' : (!empty($c['is_active']) ? 'active' : 'inactive');
        $pdfKey = !empty($c['show_on_pdf_default']) ? 'pdf' : 'nopdf';
        $photoMini = !empty($c['photo_path']) ? '<img src="/system/offers/contact-asset?id='.(int)$c['id'].'&type=photo" alt="Foto" class="w-contact-mini-photo">' : '<span class="w-contact-mini-photo w-contact-mini-empty"><span uk-icon="user"></span></span>';
        $contactSortLine = trim((string)(($c['email'] ?? '') ?: (($c['phone'] ?? '') ?: ($c['mobile'] ?? ''))));
        echo '<tr class="w-contact-row" data-search="'.e($searchText).'" data-area="'.e(mb_strtolower($areaLabel)).'" data-role="'.e(mb_strtolower($roleLabel)).'" data-status="'.e($statusKey).'" data-pdf="'.e($pdfKey).'" data-sort-name="'.e(mb_strtolower($contactAdminName)).'" data-sort-area="'.e(mb_strtolower(trim($areaLabel.' '.$roleLabel))).'" data-sort-contact="'.e(mb_strtolower($contactSortLine)).'" data-sort-pdf="'.e($pdfKey).'" data-sort-user="'.e(mb_strtolower($linkedUserLabel)).'">';
        echo '<td><div class="w-contact-person">'.$photoMini.'<div><strong>'.e($contactAdminName).'</strong><div class="w-contact-row-meta">'.($isDeletedContact?'<span class="uk-label uk-label-danger">gelöscht</span>':(!empty($c['is_active'])?'<span class="uk-label w-badge-active">aktiv</span>':'<span class="uk-label w-badge-inactive">inaktiv</span>')).($functionLabel !== '' ? '<span>'.e($functionLabel).'</span>' : '').'</div></div></div></td>';
        echo '<td><div class="w-contact-taxonomy"><span class="w-pill">'.($areaLabel !== '' ? e($areaLabel) : 'ohne Bereich').'</span><span class="w-pill w-pill-soft">'.($roleLabel !== '' ? e($roleLabel) : 'ohne Rolle').'</span></div></td>';
        echo '<td><div class="w-contact-contactline">'.(!empty($c['email']) ? '<a href="mailto:'.e($c['email']).'">'.e($c['email']).'</a>' : '<span class="w-muted">keine E-Mail</span>').'</div>'.(!empty($c['email_secondary']) ? '<div class="w-contact-contactline"><a href="mailto:'.e($c['email_secondary']).'">'.e($c['email_secondary']).'</a></div>' : '').'<div class="w-small w-muted">'.($phoneLine !== '' ? e($phoneLine) : 'keine Telefonnummer').'</div></td>';
        echo '<td>'.(!empty($c['show_on_pdf_default']) ? '<span class="uk-label w-badge-active">PDF an</span>' : '<span class="uk-label w-badge-inactive">PDF aus</span>').'</td>';
        echo '<td><span class="w-small">'.e($linkedUserLabel).'</span></td>';
        echo '<td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/system/settings/contacts?'.e($contactTenantQuery).''.($isDeletedContact?'status=deleted&':'').'edit=contact&id='.(int)$c['id'].'#contact-editor" title="Bearbeiten" aria-label="Ansprechpartner bearbeiten"><span uk-icon="pencil"></span></a></td>';
        echo '</tr>';
    }
    if(!$contacts) echo '<tr><td colspan="6"><div class="w-empty">Noch keine Wenzel-Ansprechpartner erfasst.</div></td></tr>';
    echo '</tbody></table><div id="contactNoResults" class="w-empty" style="display:none">Keine Ansprechpartner zu diesen Filtern gefunden.</div></div></div>';

    