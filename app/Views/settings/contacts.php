<?php

page_start('Wenzel-Ansprechpartner','Wenzel-Ansprechpartner, Bereiche, Rollen und Signaturtexte zentral administrieren.'); alert_saved(); if(!empty($_SESSION['contact_save_error'])){ echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>'.e((string)$_SESSION['contact_save_error']).'</div>'; unset($_SESSION['contact_save_error']); } if(!empty($_SESSION['contact_upload_error'])){ echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['contact_upload_error']).'</div>'; unset($_SESSION['contact_upload_error']); } if(!empty($_SESSION['contact_delete_error'])){ echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gelöscht werden.</strong><br>'.e((string)$_SESSION['contact_delete_error']).'</div>'; unset($_SESSION['contact_delete_error']); } if(!empty($_SESSION['contact_delete_notice'])){ echo '<div class="uk-alert-success" uk-alert>'.e((string)$_SESSION['contact_delete_notice']).'</div>'; unset($_SESSION['contact_delete_notice']); }

	    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Ansprechpartnerverwaltung</h2><p class="w-card-subtitle">Personen, fachliche Verantwortlichkeiten und Rollen sind getrennte Ebenen. Auftragsmail-Adressen werden als Ansprechpartner bzw. Lagerstandort gepflegt.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/offers/blocks">Bausteine</a><a class="uk-button uk-button-default" href="/admin/offers">Angebote</a></div></div>';
	    echo '<style>.w-contact-page-nav{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin:14px 0 18px}.w-contact-page-nav a{display:flex;align-items:center;gap:10px;border:1px solid #e2e8f0;border-radius:8px;background:#fff;padding:11px 13px;color:#1f2937;font-weight:800;text-decoration:none}.w-contact-page-nav a:hover{border-color:#b8c3d2;background:#f8fafc;text-decoration:none}.w-contact-page-nav span{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:999px;background:#eef4e8;color:#365314;font-size:.82rem}.w-contact-model-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:10px;margin:0 0 14px}.w-contact-model-card{border:1px solid #dfe7ef;border-radius:8px;background:#fff;padding:12px 13px}.w-contact-model-card strong{display:block;color:#111827;font-size:.92rem;margin-bottom:4px}.w-contact-model-card span{display:block;color:#64748b;font-size:.82rem;line-height:1.35}.w-contact-model-card.is-primary{border-color:#d7e4cf;background:#f7fbf3}.w-contact-sections{display:flex;flex-direction:column;gap:18px}.w-contact-sections>#contacts{order:1;margin-top:0!important}.w-contact-sections>#structure{order:2}</style>';
	    echo '<div class="w-contact-model-grid"><div class="w-contact-model-card is-primary"><strong>Personen</strong><span>Stammdaten, Standardbereich, Funktion, Kontaktwege, Foto und Signatur.</span></div><div class="w-contact-model-card"><strong>Verantwortlichkeiten</strong><span>Matrix aus Bereich, Bereichsleitung und Disposition. Diese Ebene steuert den Angebotsandruck.</span></div><div class="w-contact-model-card"><strong>Rollen</strong><span>Technische Klassifikation wie Innendienst, Außendienst, Disposition, Bereichsleitung oder Auftragsmail.</span></div></div>';
	    echo '<nav class="w-contact-page-nav" aria-label="Ansprechpartnerverwaltung"><a href="#contacts"><span>1</span>Personen</a><a href="#areas"><span>2</span>Verantwortlichkeiten</a><a href="#roles"><span>3</span>Rollen</a></nav>';

	    $areaForm = $editArea ?: ['id'=>0,'name'=>'','sort_order'=>100,'is_active'=>1];
	    $roleForm = $editRole ?: ['id'=>0,'code'=>'','name'=>'','sort_order'=>100,'is_active'=>1];
	    $areaRolesByArea = [];
	    foreach (['area_lead','dispatcher'] as $areaRoleKey) {
	        foreach (wenzel_contact_area_role_rows($pdo, $areaRoleKey) as $areaRoleRow) {
	            $areaRolesByArea[(int)($areaRoleRow['area_id'] ?? 0)][$areaRoleKey][] = $areaRoleRow;
	        }
	    }
	    $areaRoleCandidates = array_values(array_filter($contactResponsibilityContacts ?? $contacts, static fn(array $row): bool => !empty($row['is_active']) && empty($row['deleted_at'])));
	    $selectedAreaLeadIds = array_values(array_unique(array_map(static fn(array $row): int => (int)($row['contact_id'] ?? 0), ((int)($areaForm['id'] ?? 0) > 0 ? wenzel_contact_area_role_rows($pdo, 'area_lead', (int)$areaForm['id']) : []))));
	    $selectedAreaDispatcherIds = array_values(array_unique(array_map(static fn(array $row): int => (int)($row['contact_id'] ?? 0), ((int)($areaForm['id'] ?? 0) > 0 ? wenzel_contact_area_role_rows($pdo, 'dispatcher', (int)$areaForm['id']) : []))));
	    $areaNamesById = [];
	    foreach ($contactAreas as $areaRow) { $areaNamesById[(int)($areaRow['id'] ?? 0)] = (string)($areaRow['name'] ?? ''); }
	    $contactAreaResponsibilities = ['area_lead'=>[], 'dispatcher'=>[]];
	    $contactResponsibilityAreaIds = ['area_lead'=>[], 'dispatcher'=>[]];
	    $currentContactIdForAreas = !empty($contactForm['deleted_at']) ? 0 : (int)($contactForm['id'] ?? 0);
	    if ($currentContactIdForAreas > 0) {
	        foreach ($areaRolesByArea as $areaId => $rolesForArea) {
	            foreach (['area_lead','dispatcher'] as $roleCode) {
	                foreach (($rolesForArea[$roleCode] ?? []) as $roleRow) {
	                    if ((int)($roleRow['contact_id'] ?? 0) === $currentContactIdForAreas) {
	                        $areaName = trim((string)($areaNamesById[(int)$areaId] ?? ''));
	                        if ($areaName !== '') { $contactAreaResponsibilities[$roleCode][] = $areaName; }
	                        $contactResponsibilityAreaIds[$roleCode][] = (int)$areaId;
	                    }
	                }
	            }
	        }
	        $contactAreaResponsibilities['area_lead'] = array_values(array_unique($contactAreaResponsibilities['area_lead']));
	        $contactAreaResponsibilities['dispatcher'] = array_values(array_unique($contactAreaResponsibilities['dispatcher']));
	        $contactResponsibilityAreaIds['area_lead'] = array_values(array_unique(array_filter(array_map('intval', $contactResponsibilityAreaIds['area_lead']))));
	        $contactResponsibilityAreaIds['dispatcher'] = array_values(array_unique(array_filter(array_map('intval', $contactResponsibilityAreaIds['dispatcher']))));
	    }
	    $responsibilityPills = static function(array $values): string {
	        if (!$values) { return '<span class="w-muted">keine Zuordnung</span>'; }
	        $html = '';
	        foreach ($values as $value) { $html .= '<span class="w-area-pill">'.e((string)$value).'</span>'; }
	        return $html;
	    };
	    $renderResponsibilityAreaChoices = static function(string $inputName, array $areas, array $selectedAreaIds): string {
	        if (!$areas) { return '<div class="w-empty">Noch keine Bereiche vorhanden.</div>'; }
	        $selectedAreaIds = array_map('intval', $selectedAreaIds);
	        $html = '<div class="w-area-responsibility-choices">';
	        foreach ($areas as $area) {
	            $areaId = (int)($area['id'] ?? 0);
	            if ($areaId <= 0) { continue; }
	            $html .= '<label><input class="uk-checkbox" type="checkbox" name="'.e($inputName).'[]" value="'.$areaId.'"'.(in_array($areaId, $selectedAreaIds, true) ? ' checked' : '').'> <span>'.e((string)($area['name'] ?? '')).'</span></label>';
	        }
	        return $html.'</div>';
	    };
	    $formatAreaRoles = static function(array $rows): string {
	        if (!$rows) { return '<span class="w-muted">—</span>'; }
	        $items = [];
	        foreach ($rows as $row) {
	            $name = wenzel_person_admin_name($row);
	            $email = trim((string)($row['email'] ?? ''));
	            $items[] = '<div><strong>'.e($name !== '' ? $name : ('Kontakt #'.(int)($row['contact_id'] ?? 0))).'</strong>'.($email !== '' ? '<div class="w-small w-muted">'.e($email).'</div>' : '').'</div>';
	        }
	        return implode('', $items);
	    };
	    $renderAreaRoleChoices = static function(string $inputName, array $candidates, array $selectedIds): string {
	        $selectedIds = array_map('intval', $selectedIds);
	        if (!$candidates) { return '<div class="w-empty">Noch keine aktiven Ansprechpartner vorhanden.</div>'; }
	        $html = '<div class="w-area-assignment-choices">';
	        foreach ($candidates as $candidate) {
	            $cid = (int)($candidate['id'] ?? 0);
	            if ($cid <= 0) { continue; }
	            $name = wenzel_person_admin_name($candidate);
	            $meta = array_values(array_filter([
	                trim((string)($candidate['area_name'] ?? '')),
	                trim((string)($candidate['contact_role_name'] ?? '')),
	                trim((string)($candidate['function_title'] ?? ($candidate['role_title'] ?? ''))),
	                trim((string)($candidate['email'] ?? '')),
	            ], static fn(string $value): bool => $value !== ''));
	            $html .= '<label class="w-area-assignment-choice"><input class="uk-checkbox" type="checkbox" name="'.e($inputName).'[]" value="'.$cid.'"'.(in_array($cid, $selectedIds, true) ? ' checked' : '').'><span><strong>'.e($name !== '' ? $name : (string)($candidate['name'] ?? 'Kontakt')).'</strong><small>'.e(implode(' · ', $meta)).'</small></span></label>';
	        }
	        return $html.'</div>';
	    };
	    echo '<div class="w-contact-sections">';
	    echo '<div id="structure" class="uk-grid-small uk-margin w-contact-structure" uk-grid>';
	    echo '<div id="areas" class="uk-width-1-1"><style>.w-contact-structure{align-items:flex-start}.w-area-context{border:1px solid #dbe6f1;border-radius:8px;background:#f8fafc;padding:14px;margin:0 0 12px}.w-area-context-grid{display:grid;grid-template-columns:minmax(220px,.8fr) 1fr 1fr;gap:12px;align-items:stretch}.w-area-context-box{border:1px solid #e3e8ef;border-radius:8px;background:#fff;padding:11px}.w-area-context-box span{display:block;color:#64748b;font-size:.78rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase;margin-bottom:7px}.w-area-pill{display:inline-block;border:1px solid #d7e4cf;border-radius:999px;background:#f3f8ef;color:#24351c;font-size:.82rem;font-weight:700;line-height:1.2;padding:5px 9px;margin:0 5px 5px 0}.w-area-contact-form{border-top:1px solid #dfe7ef;margin-top:12px;padding-top:12px}.w-area-responsibility-choices{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:7px}.w-area-responsibility-choices label{border:1px solid #e3e8ef;border-radius:8px;background:#fff;padding:8px 9px;font-weight:700;color:#1f2937}.w-area-admin-shell{display:flex;flex-direction:column;gap:14px;margin-top:14px}.w-area-editor-card{order:2;border:1px solid #e3e8ef;border-radius:8px;background:#fff;padding:14px}.w-area-overview{order:1;min-width:0}.w-area-editor-fields{display:grid;grid-template-columns:minmax(220px,1fr) 96px 120px;gap:10px;align-items:end}.w-area-editor-status{display:flex;align-items:center}.w-area-assignment-grid{display:grid;grid-template-columns:repeat(2,minmax(260px,1fr));gap:12px;margin-top:12px}.w-area-role-box{border:1px solid #e3e8ef;border-radius:8px;background:#f9fafb;padding:10px}.w-area-role-box>label{display:block;font-weight:800;margin-bottom:7px}.w-area-assignment-choices{display:grid;gap:7px;max-height:220px;overflow:auto;border:1px solid #e8edf3;border-radius:8px;padding:8px;background:#fff}.w-area-assignment-choice{display:flex;gap:8px;align-items:flex-start;border:1px solid #edf0f4;border-radius:8px;background:#fff;padding:8px;cursor:pointer}.w-area-assignment-choice input{margin-top:3px}.w-area-assignment-choice strong{display:block;font-size:.9rem;line-height:1.2}.w-area-assignment-choice small{display:block;color:#6b7280;line-height:1.25;margin-top:2px}.w-area-matrix-list{display:grid;gap:10px}.w-area-matrix-card{border:1px solid #e2e8f0;border-radius:8px;background:#fff;display:grid;grid-template-columns:minmax(150px,.48fr) minmax(190px,1fr) minmax(190px,1fr) 118px;gap:0;align-items:stretch;overflow:hidden}.w-area-matrix-head{background:#f8fafc;border-right:1px solid #e2e8f0;padding:12px}.w-area-matrix-head strong{display:block;color:#111827;font-size:.95rem;line-height:1.2}.w-area-matrix-meta{display:flex;gap:6px;flex-wrap:wrap;margin-top:8px}.w-area-matrix-meta span{border:1px solid #e2e8f0;border-radius:999px;background:#fff;color:#64748b;font-size:.72rem;font-weight:800;padding:3px 7px}.w-area-matrix-role{padding:12px;border-right:1px solid #eef2f7}.w-area-matrix-role h5{margin:0 0 7px;font-size:.76rem;letter-spacing:.06em;text-transform:uppercase;color:#64748b}.w-area-person-list{display:grid;gap:6px}.w-area-person{border:1px solid #edf2f7;border-radius:8px;background:#fbfdff;padding:7px 8px}.w-area-person strong{display:block;font-size:.85rem;color:#111827;line-height:1.2}.w-area-person small{display:block;color:#64748b;line-height:1.25;margin-top:2px}.w-area-missing{border:1px dashed #e5b8b8;border-radius:8px;background:#fff8f8;color:#9f1239;font-size:.82rem;font-weight:800;padding:8px}.w-area-matrix-action{display:flex;align-items:center;justify-content:center;padding:10px;background:#fbfcfe}.w-area-overview .uk-overflow-auto{max-width:100%}@media(max-width:1180px){.w-area-matrix-card{grid-template-columns:1fr}.w-area-matrix-head,.w-area-matrix-role{border-right:0;border-bottom:1px solid #e2e8f0}.w-area-matrix-action{justify-content:flex-start}}@media(max-width:960px){.w-area-context-grid,.w-area-assignment-grid,.w-area-editor-fields{grid-template-columns:1fr}}</style>';
	    if ($currentContactIdForAreas > 0) {
	        $currentContactNameForAreas = wenzel_person_admin_name($contactForm) ?: (string)($contactForm['name'] ?? 'Ansprechpartner');
	        $currentContactStandardArea = trim((string)($contactForm['area_name'] ?? ''));
	        if ($currentContactStandardArea === '') { $currentContactStandardArea = trim((string)($areaNamesById[(int)($contactForm['area_id'] ?? 0)] ?? '')); }
	        echo '<div class="w-area-context"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove">Verantwortlichkeiten von '.e($currentContactNameForAreas).'</h3><p class="w-card-subtitle">Direkt am Ansprechpartner pflegen oder unten je Bereich bearbeiten. Beide Wege schreiben in dieselbe Matrix.</p></div><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/contacts?edit=contact&id='.$currentContactIdForAreas.'#contact-editor"><span uk-icon="user"></span> Mitarbeiterdaten</a></div><div class="w-area-context-grid uk-margin-small-top"><div class="w-area-context-box"><span>Standardbereich</span>'.e($currentContactStandardArea !== '' ? $currentContactStandardArea : 'nicht gesetzt').'</div><div class="w-area-context-box"><span>Bereichsleitung in</span>'.$responsibilityPills($contactAreaResponsibilities['area_lead']).'</div><div class="w-area-context-box"><span>Disposition in</span>'.$responsibilityPills($contactAreaResponsibilities['dispatcher']).'</div></div><form method="post" class="w-area-contact-form">'.csrf_field().'<input type="hidden" name="action" value="save_contact_responsibilities"><input type="hidden" name="contact_id" value="'.$currentContactIdForAreas.'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label class="uk-form-label">Bereichsleitung</label>'.$renderResponsibilityAreaChoices('responsibility_area_leads', $contactAreas, $contactResponsibilityAreaIds['area_lead']).'</div><div class="uk-width-1-2@m"><label class="uk-form-label">Disposition</label>'.$renderResponsibilityAreaChoices('responsibility_dispatchers', $contactAreas, $contactResponsibilityAreaIds['dispatcher']).'</div><div class="uk-width-1-1 uk-text-right"><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="check"></span> Verantwortlichkeiten speichern</button></div></div></form></div>';
	    }
	    echo '<form method="post" class="w-form-panel">'.csrf_field().'<input type="hidden" name="action" value="save_area"><input type="hidden" name="id" value="'.(int)$areaForm['id'].'"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove">Verantwortungsmatrix pflegen</h3><p class="w-card-subtitle">Ein Bereich definiert die fachliche Leistung; Bereichsleitung und Disponenten definieren die Verantwortung im Angebot.</p></div><div class="w-actions">'.($editArea ? '<a class="uk-button uk-button-default uk-button-small" href="/admin/settings/contacts#areas"><span uk-icon="plus"></span> Neuer Bereich</a>' : '').'<button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="check"></span> Zuordnung speichern</button></div></div><div class="w-area-admin-shell"><div class="w-area-editor-card"><h4 class="uk-margin-small-bottom">'.($editArea ? 'Bereich und Zuordnung bearbeiten' : 'Bereich anlegen').'</h4><div class="w-area-editor-fields"><div><label>Bereich</label><input class="uk-input" name="name" value="'.e($areaForm['name']).'" placeholder="z.B. Stückgut" required></div><div><label>Sort.</label><input class="uk-input" type="number" name="sort_order" value="'.e((string)$areaForm['sort_order']).'"></div><div class="w-area-editor-status"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$areaForm['is_active']).'> aktiv</label></div></div>';
	    if ((int)($areaForm['id'] ?? 0) > 0) {
	        echo '<div class="w-area-assignment-grid"><div class="w-area-role-box"><label>Bereichsleitung</label>'.$renderAreaRoleChoices('area_leads', $areaRoleCandidates, $selectedAreaLeadIds).'</div><div class="w-area-role-box"><label>Disponenten</label>'.$renderAreaRoleChoices('area_dispatchers', $areaRoleCandidates, $selectedAreaDispatcherIds).'</div></div>';
	    } else {
	        echo '<div class="w-small w-muted uk-margin-top">Bereich zuerst anlegen; danach können Bereichsleitung und Disponenten zugeordnet werden.</div>';
	    }
	    echo '</div>';
	    echo '<div class="w-area-overview"><div class="w-actionbar uk-margin-remove"><div><h4 class="uk-margin-remove">Matrixübersicht</h4><p class="w-card-subtitle uk-margin-small-top">Je Bereich muss sichtbar sein, wer leitet und wer disponiert. Fehlende Zuordnungen sind bewusst markiert.</p></div></div><div class="w-area-matrix-list uk-margin-small-top">';
	    foreach($contactAreas as $a) {
	        $areaRoles = $areaRolesByArea[(int)$a['id']] ?? [];
	        $leadRows = $areaRoles['area_lead'] ?? [];
	        $dispatcherRows = $areaRoles['dispatcher'] ?? [];
	        $renderMatrixPeople = static function(array $people): string {
	            if (!$people) { return '<div class="w-area-missing">nicht zugeordnet</div>'; }
	            $html = '<div class="w-area-person-list">';
	            foreach ($people as $person) {
	                $name = wenzel_person_admin_name($person);
	                $email = trim((string)($person['email'] ?? ''));
	                $html .= '<div class="w-area-person"><strong>'.e($name !== '' ? $name : ('Kontakt #'.(int)($person['contact_id'] ?? 0))).'</strong>'.($email !== '' ? '<small>'.e($email).'</small>' : '').'</div>';
	            }
	            return $html.'</div>';
	        };
	        echo '<div class="w-area-matrix-card"><div class="w-area-matrix-head"><strong>'.e($a['name']).'</strong><div class="w-area-matrix-meta"><span>Sort. '.(int)$a['sort_order'].'</span><span>aktiv</span></div></div><div class="w-area-matrix-role"><h5>Bereichsleitung</h5>'.$renderMatrixPeople($leadRows).'</div><div class="w-area-matrix-role"><h5>Disposition</h5>'.$renderMatrixPeople($dispatcherRows).'</div><div class="w-area-matrix-action"><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/contacts?edit=area&id='.(int)$a['id'].'#areas"><span uk-icon="pencil"></span> Zuordnung</a></div></div>';
	    }
	    if(!$contactAreas) echo '<div class="w-empty">Noch keine Bereiche erfasst.</div>';
	    echo '</div></div></div></form></div>';
    echo '<div id="roles" class="uk-width-1-1"><form method="post" class="w-form-panel">'.csrf_field().'<input type="hidden" name="action" value="save_role"><input type="hidden" name="id" value="'.(int)$roleForm['id'].'"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove">'.($editRole ? 'Rolle bearbeiten' : 'Rollen').'</h3><p class="w-card-subtitle">Rollen definieren die fachliche Funktion eines Ansprechpartners.</p></div><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="check"></span> Rolle speichern</button></div><div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-1-3@m"><label>Name</label><input class="uk-input" name="name" value="'.e($roleForm['name']).'" placeholder="z.B. Innendienst" required></div><div class="uk-width-1-3@m"><label>Code</label><input class="uk-input" name="code" value="'.e($roleForm['code']).'" placeholder="z.B. processor"></div><div class="uk-width-1-6@m"><label>Sortierung</label><input class="uk-input" type="number" name="sort_order" value="'.e((string)$roleForm['sort_order']).'"></div><div class="uk-width-1-6@m uk-flex uk-flex-middle"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$roleForm['is_active']).'> aktiv</label></div></div><div class="uk-margin-top">'.($editRole ? ' <a class="uk-button uk-button-default uk-button-small" href="/admin/settings/contacts#roles">Neu</a>' : '').'</div>';
    echo '<div class="uk-margin-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Rolle</th><th>Code</th><th>Sort.</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach($contactRoles as $r) { echo '<tr><td><strong>'.e($r['name']).'</strong></td><td><code>'.e($r['code']).'</code></td><td>'.(int)$r['sort_order'].'</td><td><span class="uk-label w-badge-active">aktiv</span></td><td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/contacts?edit=role&id='.(int)$r['id'].'#roles"><span uk-icon="pencil"></span> Bearbeiten</a></td></tr>'; }
    if(!$contactRoles) echo '<tr><td colspan="5"><div class="w-empty">Noch keine aktiven Rollen erfasst.</div></td></tr>';
    echo '</tbody></table></div></form></div></div>';

    echo '<div id="contacts" class="w-contact-workspace uk-margin-large-top">';

    $contactCount = count($contacts);
    $deletedCount = count(array_filter($contacts, static fn($r) => !empty($r['deleted_at'])));
    $activeCount = count(array_filter($contacts, static fn($r) => empty($r['deleted_at']) && !empty($r['is_active'])));
    $pdfCount = count(array_filter($contacts, static fn($r) => !empty($r['show_on_pdf_default'])));
    $inactiveCount = $contactCount - $activeCount - $deletedCount;
    echo '<div class="uk-card uk-card-default w-card w-contact-admin-card w-contact-master-card"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove">Mitarbeiter</h3><p class="w-card-subtitle">Zentrale, kompakte Verwaltungsansicht. Liste zuerst, Bearbeitung darunter – damit auch viele Ansprechpartner sauber wartbar bleiben.</p></div><div class="w-actions"><a class="uk-button w-primary uk-button-small" href="/admin/settings/contacts?new=contact#contact-editor" data-contact-editor-open><span uk-icon="plus"></span> Mitarbeiter anlegen</a></div></div>';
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
	    echo '</div></div>';
    echo '<style>.w-table-sort{appearance:none;background:transparent;border:0;padding:0;color:inherit;font:inherit;font-weight:700;text-align:left;cursor:pointer}.w-table-sort span{display:inline-block;min-width:1em;margin-left:4px;color:#6b7280}.uk-text-right .w-table-sort{text-align:right}</style>';
    echo '<div class="w-contact-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle w-contact-admin-table w-contact-admin-table-pro js-sortable-table"><thead><tr><th><button type="button" class="w-table-sort" data-sort-key="name">Mitarbeiter <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="area">Bereich / Rolle <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="contact">Kontakt <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="pdf">PDF <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="user">Benutzer <span aria-hidden="true"></span></button></th><th class="uk-text-right">Aktion</th></tr></thead><tbody id="contactRows">';
    foreach($contacts as $c) {
        $isDeletedContact = !empty($c['deleted_at']);
        $contactAdminName = wenzel_person_admin_name($c);
        $areaLabel = trim((string)($c['area_name'] ?: $c['department_name'] ?: ''));
        $roleLabel = trim((string)($c['contact_role_name'] ?? ''));
        $functionLabel = trim((string)($c['function_title'] ?? ($c['role_title'] ?? '')));
        $searchText = mb_strtolower(trim($contactAdminName.' '.($c['name'] ?? '').' '.$areaLabel.' '.$roleLabel.' '.$functionLabel.' '.($c['email'] ?? '').' '.($c['phone'] ?? '').' '.($c['mobile'] ?? '')));
        $linkedUsers = $linkedUsersByContact[(int)$c['id']] ?? [];
        $linkedUserLabel = '—';
        if ($linkedUsers) {
            $names = [];
            foreach ($linkedUsers as $linkedUser) { $names[] = wenzel_person_admin_name($linkedUser, 'name') ?: (string)($linkedUser['email'] ?: 'Benutzer #'.(int)$linkedUser['id']); }
            $linkedUserLabel = implode(', ', $names);
        }
        $phoneLine = trim((string)(($c['phone'] ?? '') ?: ($c['mobile'] ?? '')));
        $statusKey = $isDeletedContact ? 'deleted' : (!empty($c['is_active']) ? 'active' : 'inactive');
        $pdfKey = !empty($c['show_on_pdf_default']) ? 'pdf' : 'nopdf';
        $photoMini = !empty($c['photo_path']) ? '<img src="/admin/offers/contact-asset?id='.(int)$c['id'].'&type=photo" alt="Foto" class="w-contact-mini-photo">' : '<span class="w-contact-mini-photo w-contact-mini-empty"><span uk-icon="user"></span></span>';
        $contactSortLine = trim((string)(($c['email'] ?? '') ?: (($c['phone'] ?? '') ?: ($c['mobile'] ?? ''))));
        echo '<tr class="w-contact-row" data-search="'.e($searchText).'" data-area="'.e(mb_strtolower($areaLabel)).'" data-role="'.e(mb_strtolower($roleLabel)).'" data-status="'.e($statusKey).'" data-pdf="'.e($pdfKey).'" data-sort-name="'.e(mb_strtolower($contactAdminName)).'" data-sort-area="'.e(mb_strtolower(trim($areaLabel.' '.$roleLabel))).'" data-sort-contact="'.e(mb_strtolower($contactSortLine)).'" data-sort-pdf="'.e($pdfKey).'" data-sort-user="'.e(mb_strtolower($linkedUserLabel)).'">';
        echo '<td><div class="w-contact-person">'.$photoMini.'<div><strong>'.e($contactAdminName).'</strong><div class="w-contact-row-meta">'.($isDeletedContact?'<span class="uk-label uk-label-danger">gelöscht</span>':(!empty($c['is_active'])?'<span class="uk-label w-badge-active">aktiv</span>':'<span class="uk-label w-badge-inactive">inaktiv</span>')).($functionLabel !== '' ? '<span>'.e($functionLabel).'</span>' : '').'</div></div></div></td>';
        echo '<td><div class="w-contact-taxonomy"><span class="w-pill">'.($areaLabel !== '' ? e($areaLabel) : 'ohne Bereich').'</span><span class="w-pill w-pill-soft">'.($roleLabel !== '' ? e($roleLabel) : 'ohne Rolle').'</span></div></td>';
        echo '<td><div class="w-contact-contactline">'.(!empty($c['email']) ? '<a href="mailto:'.e($c['email']).'">'.e($c['email']).'</a>' : '<span class="w-muted">keine E-Mail</span>').'</div><div class="w-small w-muted">'.($phoneLine !== '' ? e($phoneLine) : 'keine Telefonnummer').'</div></td>';
        echo '<td>'.(!empty($c['show_on_pdf_default']) ? '<span class="uk-label w-badge-active">PDF an</span>' : '<span class="uk-label w-badge-inactive">PDF aus</span>').'</td>';
        echo '<td><span class="w-small">'.e($linkedUserLabel).'</span></td>';
        echo '<td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small w-icon-button" href="/admin/settings/contacts?'.($isDeletedContact?'status=deleted&':'').'edit=contact&id='.(int)$c['id'].'#contact-editor" title="Bearbeiten" aria-label="Ansprechpartner bearbeiten"><span uk-icon="pencil"></span></a></td>';
        echo '</tr>';
    }
    if(!$contacts) echo '<tr><td colspan="6"><div class="w-empty">Noch keine Wenzel-Ansprechpartner erfasst.</div></td></tr>';
    echo '</tbody></table><div id="contactNoResults" class="w-empty" style="display:none">Keine Ansprechpartner zu diesen Filtern gefunden.</div></div></div>';

    $contactFormLinkedUsers = ((int)($contactForm['id'] ?? 0) > 0 && isset($linkedUsersByContact[(int)$contactForm['id']])) ? $linkedUsersByContact[(int)$contactForm['id']] : [];
    $contactFormLinkedUser = $contactFormLinkedUsers[0] ?? null;
    $contactFormLinkedUserSignature = $contactFormLinkedUser ? wenzel_user_signature_plain($contactFormLinkedUser) : '';

    $contactEditorOpen = $contactForm['id'] || (($_GET['new'] ?? '') === 'contact') || (isset($_GET['open']) && (string)$_GET['open'] === 'contact');
    $contactFormIsDeleted = !empty($contactForm['deleted_at']);
    echo '<details id="contact-editor" class="w-contact-editor-panel" '.($contactEditorOpen ? 'open' : '').'><summary><span>'.($contactForm['id']?'Mitarbeiter bearbeiten':'Neuen Mitarbeiter anlegen').'</span><small> Stammdaten, Rolle, PDF-Standard und Signatur pflegen</small></summary><form method="post" action="/admin/settings/contacts/" enctype="multipart/form-data" class="w-form-panel w-contact-editor-form">'.csrf_field().'<input type="hidden" name="action" value="save_contact"><input type="hidden" name="id" value="'.(int)$contactForm['id'].'">';
    if ($contactFormIsDeleted) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Gelöschter Ansprechpartner.</strong> Stammdaten können korrigiert werden; der Datensatz bleibt gelöscht und wird nicht wieder für neue Zuordnungen aktiviert.</div>';
    }
    echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-4@m"><label>Bereich</label><select class="uk-select" name="area_id"><option value="">Kein Bereich</option>';
    foreach($contactAreas as $a) echo '<option value="'.(int)$a['id'].'"'.selected($contactForm['area_id'] ?? 0,$a['id']).'>'.e($a['name']).'</option>';
    echo '</select></div><div class="uk-width-1-4@m"><label>Rolle</label><select class="uk-select" name="role_id"><option value="">Keine Rolle</option>';
    foreach($contactRoles as $r) echo '<option value="'.(int)$r['id'].'"'.selected($contactForm['role_id'] ?? 0,$r['id']).'>'.e($r['name']).'</option>';
    echo '</select></div><div class="uk-width-1-6@m"><label>Anrede</label><select class="uk-select" name="salutation"><option value=""></option><option value="frau"'.selected((string)($contactForm['salutation'] ?? ''),'frau').'>Frau</option><option value="herr"'.selected((string)($contactForm['salutation'] ?? ''),'herr').'>Herr</option><option value="divers"'.selected((string)($contactForm['salutation'] ?? ''),'divers').'>Divers</option></select></div><div class="uk-width-1-6@m"><label>Vorname</label><input class="uk-input" name="first_name" value="'.e((string)($contactForm['first_name'] ?? '')).'" required></div><div class="uk-width-1-6@m"><label>Nachname</label><input class="uk-input" name="last_name" value="'.e((string)($contactForm['last_name'] ?? '')).'" required></div><div class="uk-width-1-4@m"><label>Funktion</label><input class="uk-input" name="function_title" value="'.e((string)($contactForm['function_title'] ?? ($contactForm['role_title'] ?? ''))).'" placeholder="z.B. Produktspezialistin"></div></div>';
    echo '<input type="hidden" name="name" value="'.e(wenzel_person_display_name((string)($contactForm['first_name'] ?? ''), (string)($contactForm['last_name'] ?? ''), (string)($contactForm['name'] ?? ''))).'">';
    echo '<input type="hidden" name="department_id" value="'.e((string)($contactForm['department_id'] ?? '')).'"><input type="hidden" name="role_title" value="'.e((string)($contactForm['role_title'] ?? '')).'">';
    echo '<div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-1-3@m"><label>E-Mail</label><input class="uk-input" type="email" name="email" value="'.e($contactForm['email']).'"></div><div class="uk-width-1-6@m"><label>Telefon</label><input class="uk-input" name="phone" value="'.e($contactForm['phone']).'"></div><div class="uk-width-1-6@m"><label>Mobil</label><input class="uk-input" name="mobile" value="'.e($contactForm['mobile']).'"></div><div class="uk-width-1-6@m"><label>Sortierung</label><input class="uk-input" type="number" name="sort_order" value="'.e((string)$contactForm['sort_order']).'"></div><div class="uk-width-1-6@m w-contact-switches"><label><input class="uk-checkbox" type="checkbox" name="is_active"'.checked((bool)$contactForm['is_active']).'> aktiv</label><label><input class="uk-checkbox" type="checkbox" name="show_on_pdf_default"'.checked((bool)($contactForm['show_on_pdf_default'] ?? 1)).'> PDF</label></div></div>';
    $signatureFieldHtml = '';
    if ($contactFormLinkedUser) {
        $linkedName = trim(wenzel_person_admin_name($contactFormLinkedUser) ?: (string)($contactFormLinkedUser['email'] ?? 'verknüpfter Benutzer'));
        $signatureFieldHtml = '<label>User-Signatur</label><textarea class="uk-textarea" rows="5" readonly>'.e($contactFormLinkedUserSignature !== '' ? $contactFormLinkedUserSignature : 'Keine Signatur im Benutzerprofil hinterlegt.').'</textarea><input type="hidden" name="signature_text" value="'.e((string)($contactForm['signature_text'] ?? '')).'"><div class="w-small w-muted">Dieser Ansprechpartner ist mit dem Benutzer <strong>'.e($linkedName).'</strong> verknüpft. Für Angebote und Mailvariablen wird die Signatur aus dem Benutzerprofil verwendet.</div>';
    } else {
        $signatureFieldHtml = '<label>Signaturtext</label><textarea class="uk-textarea" rows="5" name="signature_text">'.e($contactForm['signature_text']).'</textarea><div class="w-small w-muted">Fallback nur für Ansprechpartner ohne verknüpften Benutzer.</div>';
    }
    echo '<div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-1-3@m">'.$signatureFieldHtml.'</div><div class="uk-width-1-3@m"><input type="hidden" name="existing_photo_path" value="'.e((string)($contactForm['photo_path'] ?? '')).'"><input type="hidden" name="existing_signature_svg_path" value="'.e((string)($contactForm['signature_svg_path'] ?? '')).'"><label>Foto</label><input class="uk-input" type="file" name="photo_file" accept="image/png,image/jpeg,image/webp,image/svg+xml"><div class="w-small w-muted">JPG, PNG, WEBP oder SVG.</div>';
    if(!empty($contactForm['photo_path'])) echo '<div class="uk-margin-small-top"><img src="/admin/offers/contact-asset?id='.(int)$contactForm['id'].'&type=photo" alt="Foto" style="width:72px;height:72px;object-fit:cover;border-radius:12px;border:1px solid #e5e5e5;background:#fff"></div>';
    echo '</div><div class="uk-width-1-3@m"><label>Unterschrift als SVG</label><input class="uk-input" type="file" name="signature_svg_file" accept="image/svg+xml,.svg"><div class="w-small w-muted">Nur SVG. PDF-Signatur über den Kontaktdaten.</div>';
    if(!empty($contactForm['signature_svg_path'])) { $previewSigHeight = wenzel_contact_signature_height_px($contactForm); echo '<div class="uk-margin-small-top" style="min-height:'.($previewSigHeight+16).'px;border:1px solid #e5e5e5;border-radius:12px;background:#fff;padding:8px"><img src="/admin/offers/contact-asset?id='.(int)$contactForm['id'].'&type=signature" alt="Unterschrift" style="height:'.$previewSigHeight.'px;max-height:'.$previewSigHeight.'px;max-width:180px;width:auto"></div>'; }
    echo '</div></div>';
    echo '<div class="uk-grid-small uk-margin-small-top" uk-grid><div class="uk-width-1-4@m"><label>Höhe Unterschrift im PDF (mm)</label><input class="uk-input" type="number" min="4" max="50" step="0.5" name="signature_height_mm" value="'.e(number_format(wenzel_contact_signature_height_mm($contactForm), 1, '.', '')).'"></div><div class="uk-width-1-4@m"><label>Offset nach oben (mm)</label><input class="uk-input" type="number" min="0" max="30" step="0.5" name="signature_offset_y_mm" value="'.e(number_format(wenzel_contact_signature_offset_y_mm($contactForm), 1, '.', '')).'"></div><div class="uk-width-1-4@m w-contact-switches"><label><input class="uk-checkbox" type="checkbox" name="is_processor"'.checked((bool)$contactForm['is_processor']).'> Innendienst</label><label><input class="uk-checkbox" type="checkbox" name="is_sales"'.checked((bool)$contactForm['is_sales']).'> Außendienst</label></div><div class="uk-width-1-4@m uk-flex uk-flex-bottom"><button class="uk-button w-primary uk-width-1-1" type="submit"><span uk-icon="check"></span> Mitarbeiter speichern</button></div></div>';
    echo '</form></details>';
    if ((int)($contactForm['id'] ?? 0) > 0 && current_user_is_superadmin() && !$contactFormIsDeleted) {
        echo '<form method="post" action="/admin/settings/contacts/" class="uk-margin-top uk-text-right" onsubmit="return confirm(&quot;Ansprechpartner wirklich löschen? Er steht danach für neue Angebote nicht mehr zur Verfügung. Historische Zuordnungen bleiben erhalten.&quot;);">'.csrf_field().'<input type="hidden" name="action" value="delete_contact"><input type="hidden" name="id" value="'.(int)$contactForm['id'].'"><button class="uk-button uk-button-danger" type="submit"><span uk-icon="trash"></span> Ansprechpartner löschen</button></form>';
    }
    echo '<script>(function(){function initSortableTables(root){(root||document).querySelectorAll(".js-sortable-table").forEach(table=>{const tbody=table.tBodies&&table.tBodies[0];if(!tbody)return;table.querySelectorAll("[data-sort-key]").forEach(btn=>{btn.addEventListener("click",()=>{const key=btn.dataset.sortKey||"";const current=btn.dataset.sortDirection==="asc"?"asc":(btn.dataset.sortDirection==="desc"?"desc":"");const dir=current==="asc"?"desc":"asc";table.querySelectorAll("[data-sort-key]").forEach(other=>{other.dataset.sortDirection="";const marker=other.querySelector("span");if(marker)marker.textContent="";});btn.dataset.sortDirection=dir;const marker=btn.querySelector("span");if(marker)marker.textContent=dir==="asc"?"▲":"▼";const rows=[...tbody.querySelectorAll("tr")];rows.sort((a,b)=>{const av=(a.dataset["sort"+key.charAt(0).toUpperCase()+key.slice(1)]||"").toLocaleLowerCase();const bv=(b.dataset["sort"+key.charAt(0).toUpperCase()+key.slice(1)]||"").toLocaleLowerCase();const cmp=av.localeCompare(bv,"de",{numeric:true,sensitivity:"base"});return dir==="asc"?cmp:-cmp;});rows.forEach(row=>tbody.appendChild(row));});});});}initSortableTables(document);const q=document.getElementById("contactSearch"),a=document.getElementById("contactAreaFilter"),r=document.getElementById("contactRoleFilter"),s=document.getElementById("contactStatusFilter"),rows=[...document.querySelectorAll(".w-contact-row")],empty=document.getElementById("contactNoResults"),quick=[...document.querySelectorAll(".w-contact-metric")];let quickValue="";function f(){const qq=(q&&q.value||"").toLowerCase().trim(),aa=(a&&a.value||"").toLowerCase(),rr=(r&&r.value||"").toLowerCase(),ss=quickValue||(s&&s.value||"");let shown=0;rows.forEach(row=>{const okQ=!qq||(row.dataset.search||"").includes(qq);const okA=!aa||(row.dataset.area||"")===aa;const okR=!rr||(row.dataset.role||"")===rr;const okS=!ss||(ss==="pdf"?(row.dataset.pdf==="pdf"):(ss==="nopdf"?(row.dataset.pdf==="nopdf"):(row.dataset.status===ss)));const on=okQ&&okA&&okR&&okS;row.style.display=on?"":"none";if(on) shown++;});if(empty) empty.style.display=shown?"none":"block";}function openEditor(){const editor=document.getElementById("contact-editor");if(!editor)return;editor.open=true;window.setTimeout(()=>{try{editor.scrollIntoView({behavior:"smooth",block:"start"});}catch(e){location.hash="contact-editor";}const name=editor.querySelector("input[name=name]");if(name&&!name.value){try{name.focus({preventScroll:true});}catch(e){name.focus();}}},40);}[q,a,r].forEach(el=>el&&el.addEventListener("input",()=>{quickValue="";quick.forEach(b=>b.classList.remove("is-active"));f();}));if(s)s.addEventListener("change",()=>{const value=s.value||"";window.location.href="/admin/settings/contacts"+(value?"?status="+encodeURIComponent(value):"")+"#contacts";});quick.forEach(btn=>btn.addEventListener("click",()=>{quickValue=btn.dataset.quick||"";quick.forEach(b=>b.classList.remove("is-active"));btn.classList.add("is-active");if(s) s.value="";f();}));document.querySelectorAll("[data-contact-editor-open]").forEach(btn=>btn.addEventListener("click",function(ev){ev.preventDefault();history.replaceState(null,"","/admin/settings/contacts?new=contact#contact-editor");openEditor();}));f();if(location.hash==="#contact-editor" || new URLSearchParams(location.search).get("new")==="contact" || new URLSearchParams(location.search).get("open")==="contact"){if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",openEditor);}else{openEditor();}}})();</script>';
    echo '</div>';

    page_end();
