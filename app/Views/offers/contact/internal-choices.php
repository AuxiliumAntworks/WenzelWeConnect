<?php declare(strict_types=1);
    if (!$canManageSales) {
        echo '<p class="w-small w-muted">Der Kunden-Außendienst wird automatisch übernommen. Änderungen dürfen nur berechtigte Benutzer durchführen.</p>';
    }
    echo '<input type="hidden" name="wenzel_contacts_present" value="1"><div class="w-form-section w-offer-internal-contacts"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title">Interne Ansprechpartner</h3><p class="w-card-subtitle">Die Zuordnung und der PDF-Andruck werden hier für das gesamte Angebot festgelegt.</p></div><a class="uk-button uk-button-default uk-button-small" href="/system/settings/contacts" target="_blank" rel="noopener"><span uk-icon="settings"></span> Ansprechpartner-Einstellungen</a></div>';
    echo '<style>.w-offer-contact-grid{display:grid;grid-template-columns:repeat(3,minmax(220px,1fr));gap:12px;margin-top:14px}.w-offer-contact-card{border:1px solid #e2e8f0;border-radius:10px;background:#fff;padding:12px}.w-offer-contact-card h4{margin:0 0 8px;font-size:.95rem}.w-offer-contact-choices{display:grid;gap:6px;max-height:210px;overflow:auto}.w-offer-contact-choice{display:flex;gap:8px;align-items:flex-start;border:1px solid #edf0f4;border-radius:8px;padding:8px;background:#fafbfc}.w-offer-contact-choice input{margin-top:3px}.w-offer-contact-choice strong,.w-offer-contact-choice small{display:block}.w-offer-contact-choice small{color:#64748b}.w-offer-derived-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px}.w-offer-derived-card{border:1px solid #cfe5aa;border-radius:10px;background:#f7fbef;padding:12px}.w-offer-derived-card h4{margin:0 0 7px}.w-offer-derived-list{display:grid;gap:5px}.w-offer-derived-item{border:1px solid #dceac6;border-radius:7px;background:#fff;padding:7px 9px}.w-offer-derived-empty{color:#64748b;font-size:.85rem}@media(max-width:900px){.w-offer-contact-grid{grid-template-columns:1fr}.w-offer-derived-grid{grid-template-columns:1fr}}</style><div class="w-offer-contact-grid">';
    foreach ($wenzelOfferContactRoles as $roleKey => $roleConfig) {
        $selectedIds = array_map('intval', (array)($assignedWenzelContacts[$roleKey] ?? []));
        echo '<section class="w-offer-contact-card"><h4>'.e((string)$roleConfig['label']).(!empty($roleConfig['required']) ? ' *' : '').'</h4>'.(!empty($roleConfig['multiple'])?'<div class="w-small w-muted uk-margin-small-bottom">Mehrfachauswahl möglich</div>':'').'<div class="w-offer-contact-choices">';
        echo '<label class="w-small">Ansprechpartner suchen · Livesuche<input class="uk-input uk-form-small" type="search" data-offer-contact-search placeholder="Name, E-Mail oder Telefon …"></label>';
        foreach (\App\Services\PersonNameService::sorted((array)($roleConfig['contacts'] ?? [])) as $internalContact) {
            $contactId = (int)($internalContact['id'] ?? 0);
            if ($contactId <= 0) { continue; }
            $meta = array_values(array_filter([trim((string)($internalContact['department_name'] ?? '')), trim((string)($internalContact['area_name'] ?? '')), trim((string)($internalContact['email'] ?? ''))], static fn(string $value): bool => $value !== ''));
            if (!empty($offerContactDepartments['options'][$roleKey][$contactId]) && $meta) $meta[0] = 'Hauptabteilung: '.$meta[0];
            echo '<div data-offer-contact-choice data-search="'.e(mb_strtolower(implode(' ',array_map(static fn($value): string => is_scalar($value)?(string)$value:'',array_intersect_key($internalContact,array_flip(['name','first_name','last_name','email','email_secondary','phone','mobile','department_name'])))))).'">';
            echo '<label class="w-offer-contact-choice"><input class="uk-checkbox" type="checkbox" name="wenzel_contacts['.e($roleKey).'][]" value="'.$contactId.'" data-offer-contact-role="'.e($roleKey).'"'.(in_array($contactId,$selectedIds,true)?' checked':'').($roleKey==='dispatcher'?' data-offer-dispatcher':'').($roleKey==='sales'&&!$canManageSales?' disabled':'').'><span><strong>'.e(\App\Services\PersonNameService::admin($internalContact) ?: (string)($internalContact['name'] ?? 'Kontakt')).'</strong><small>'.e(implode(' · ',$meta)).'</small></span></label>';
            require __DIR__.'/department-choice.php';
            echo '</div>';
        }
        if (empty($roleConfig['contacts'])) { echo '<div class="w-offer-derived-empty">Keine aktiven Kontakte für diese Rolle gepflegt.</div>'; }
        echo '</div>';
        if ($roleKey==='sales' && !$canManageSales && $id>0) { echo '<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/system/sales-assignment-requests/create?entity_type=offer&amp;entity_id='.(int)$id.'">Änderung anfordern</a></div>'; }
        echo '</section>';
    }
    echo '</div><div class="w-offer-derived-grid"><section class="w-offer-derived-card"><h4>Bereichsleitung <span class="uk-label">automatisch</span></h4><div class="w-offer-derived-list" data-derived-area-leads>';
    foreach ($derivedAreaLeadContexts as $leadContext) { $areas=array_values(array_filter(array_map(static fn(array $area): string=>trim((string)($area['name']??'')),(array)($leadContext['areas']??[])))); echo '<div class="w-offer-derived-item">'.e(trim((string)($leadContext['name']??'Bereichsleitung')).($areas?' · '.implode(', ',$areas):'')).'</div>'; }
    if (!$derivedAreaLeadContexts) { echo '<div class="w-offer-derived-empty">Wird aus den gewählten Disponenten und deren Bereichen ermittelt.</div>'; }
    echo '</div></section><section class="w-offer-derived-card"><h4>Auftragsmail <span class="uk-label">automatisch</span></h4><div class="w-offer-derived-list" data-derived-order-mails>';
    foreach ($derivedOrderMailContexts as $mailContext) { echo '<div class="w-offer-derived-item">'.e(trim((string)($mailContext['department_name']??'Abteilung')).' · '.trim((string)($mailContext['email']??''))).'</div>'; }
    if (!$derivedOrderMailContexts) { echo '<div class="w-offer-derived-empty">Wird aus den Abteilungen der gewählten Disponenten ermittelt.</div>'; }
    echo '</div>';
    echo (new \App\Views\ViewRenderer())->render('offers/contact/booking-fallback', ['bookingFallbackText'=>$bookingFallbackText ?? \App\Services\OfferBookingFallbackService::DEFAULT_TEXT]);
    echo '</section></div><script type="application/json" id="offer-contact-derivations">'.json_encode(['legacy'=>$dispatcherDerivations??[], 'departments'=>$offerContactDepartments['derivations']??[]],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script><script src="/assets/admin/offer-contact-departments.js?v=1" defer></script></div>';

