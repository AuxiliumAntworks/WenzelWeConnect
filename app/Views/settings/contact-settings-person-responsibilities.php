<?php
declare(strict_types=1);
if ($currentContactIdForAreas > 0 && $responsibilityMatrix['hierarchy']['ready']) {
    $currentDepartment=null; $ledDepartments=[];
    foreach ($responsibilityMatrix['hierarchy']['rows'] as $row) {
        if ((int)$row['department']['id']===(int)($contactForm['department_id']??0)) $currentDepartment=$row;
        if (in_array($currentContactIdForAreas,array_map('intval',array_column($row['leaders'],'contact_id')),true)) $ledDepartments[]=$row['department']['name'];
    }
    ?>
    <details id="contact-responsibilities" class="wc-contact-responsibilities wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="git-branch" aria-hidden="true"></span><span class="wc-accordion__title">Verantwortlichkeiten dieser Person</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body">
        <div class="w-area-context-grid">
            <div class="w-area-context-box"><span>Bereich</span><?= e($currentDepartment['area_name']??'Noch nicht zugeordnet') ?></div>
            <div class="w-area-context-box"><span>Abteilung</span><?= e($currentDepartment['department']['name']??'Noch nicht zugeordnet') ?></div>
            <div class="w-area-context-box"><span>Bereichsleitung für Abteilungen</span><?= $responsibilityPills($ledDepartments) ?></div>
        </div>
        <p class="w-small w-muted">Der Bereich folgt der Abteilung. Bereichsleitung und Abteilungszuordnung werden zentral unter Verantwortlichkeiten gepflegt.</p>
        <?php if ($currentDepartment): ?><a class="uk-button uk-button-default uk-button-small" href="/system/settings/responsibilities?<?= e($contactTenantQuery) ?>edit=department_assignment&amp;id=<?= (int)$currentDepartment['department']['id'] ?>#department-assignment-editor">Abteilungszuordnung bearbeiten</a><?php else: ?><a href="#contact-editor">Abteilung beim Ansprechpartner festlegen</a><?php endif; ?>
    </div></details>
    <?php
    return;
}
if ($currentContactIdForAreas > 0) {
	        $currentContactNameForAreas = \App\Services\PersonNameService::admin($contactForm) ?: (string)($contactForm['name'] ?? 'Ansprechpartner');
	        $currentContactStandardArea = trim((string)($contactForm['area_name'] ?? ''));
	        if ($currentContactStandardArea === '') { $currentContactStandardArea = trim((string)($areaNamesById[(int)($contactForm['area_id'] ?? 0)] ?? '')); }
	        echo '<details id="contact-responsibilities" class="wc-contact-responsibilities wc-accordion"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="git-branch" aria-hidden="true"></span><span class="wc-accordion__title">Verantwortlichkeiten dieser Person</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary><div class="wc-accordion__body"><div class="w-area-context"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove">Verantwortlichkeiten von '.e($currentContactNameForAreas).'</h3><p class="w-card-subtitle">Bereichsleitung je Abteilung in der Matrix pflegen; Disposition kann hier je Bereich gewählt werden.</p></div><a class="uk-button uk-button-default uk-button-small" href="/system/settings/contacts?'.e($contactTenantQuery).'edit=contact&id='.$currentContactIdForAreas.'#contact-editor"><span uk-icon="user"></span> Mitarbeiterdaten</a></div><div class="w-area-context-grid uk-margin-small-top"><div class="w-area-context-box"><span>Standardbereich</span>'.e($currentContactStandardArea !== '' ? $currentContactStandardArea : 'nicht gesetzt').'</div><div class="w-area-context-box"><span>Bereichsleitung in</span>'.$responsibilityPills($contactAreaResponsibilities['area_lead']).'</div><div class="w-area-context-box"><span>Disposition in</span>'.$responsibilityPills($contactAreaResponsibilities['dispatcher']).'</div></div><form method="post" class="w-area-contact-form">'.csrf_field().$contactTenantFields.'<input type="hidden" name="revision" value="'.(int)($contactForm['revision']??0).'"><input type="hidden" name="action" value="save_contact_responsibilities"><input type="hidden" name="contact_id" value="'.$currentContactIdForAreas.'"><div class="uk-grid-small" uk-grid><div class="uk-width-1-2@m"><label class="uk-form-label">Bereichsleitung</label>'.($responsibilityMatrix['department_leads_ready'] ? '<p class="w-small w-muted">Die Bereichsleitung wird je Abteilung auf der Seite „Verantwortlichkeiten“ gepflegt.</p>'.implode('',array_map(static fn(int $areaId): string => '<input type="hidden" name="responsibility_area_leads[]" value="'.$areaId.'">',$contactResponsibilityAreaIds['area_lead'])) : $renderResponsibilityAreaChoices('responsibility_area_leads', $contactAreas, $contactResponsibilityAreaIds['area_lead'])).'</div><div class="uk-width-1-2@m"><label class="uk-form-label">Disposition</label>'.$renderResponsibilityAreaChoices('responsibility_dispatchers', $contactAreas, $contactResponsibilityAreaIds['dispatcher']).'</div><div class="uk-width-1-1 uk-text-right"><button class="uk-button w-primary uk-button-small" type="submit"><span uk-icon="check"></span> Verantwortlichkeiten speichern</button></div></div></form></div></div></details>';
	    }
    