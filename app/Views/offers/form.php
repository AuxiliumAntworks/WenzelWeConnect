<?php declare(strict_types=1);
    page_start($id?'Angebot bearbeiten':'Angebot anlegen','Angebotsdaten, Kunde und Ansprechpartner sauber erfassen.');
    alert_saved();
    if ($offerMailImportNotice !== '') {
        echo '<div class="uk-alert-success" uk-alert><strong>Kundenmail übernommen.</strong><br>'.e($offerMailImportNotice).' Unternehmen, Ansprechpartner, Titel und interne Notiz können vor dem Speichern geändert werden.</div>';
    }
    if ($offerMailImportError !== '') {
        echo '<div class="uk-alert-danger" uk-alert>'.e($offerMailImportError).'</div>';
    }
    if (isset($_GET['mail_document_error'])) {
        echo '<div class="uk-alert-danger" uk-alert><strong>Angebot wurde gespeichert, die Originalmail jedoch nicht.</strong><br>'.e((string)$_GET['mail_document_error']).'</div>';
    }
    if ((int)($_GET['contact_error'] ?? 0) === 1) {
        echo '<div class="uk-alert-danger" uk-alert><strong>Angebot wurde gespeichert, Ansprechpartner konnten jedoch nicht zugeordnet werden.</strong><br>Bitte Ansprechpartner erneut auswählen und speichern. Der technische Fehler wurde protokolliert.</div>';
    }
    $offerFormError = trim((string)($_GET['error'] ?? ''));
    if ($offerFormError === 'customer_required') {
        echo '<div class="uk-alert-danger" uk-alert>Bitte ein Unternehmen über die Livesuche auswählen.</div>';
    } elseif ($offerFormError === 'customer_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Das ausgewählte Unternehmen wurde nicht gefunden. Bitte erneut suchen.</div>';
    } elseif ($offerFormError === 'contact_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Der ausgewählte Ansprechpartner gehört nicht zum Unternehmen. Bitte erneut auswählen.</div>';
    } elseif ($offerFormError === 'address_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Die ausgewählte Niederlassung gehört nicht zum Unternehmen. Bitte erneut auswählen.</div>';
    } elseif ($offerFormError === 'owner_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Der ausgewählte Besitzer ist nicht verfügbar. Bitte einen aktiven Benutzer auswählen.</div>';
    } elseif ($offerFormError === 'offer_company_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Bitte ein aktives anbietendes Unternehmen auswählen.</div>';
    } elseif ($offerFormError === 'offer_company_scope_standard_on_intermodal') {
        echo '<div class="uk-alert-danger" uk-alert>Die gewählte Intermodal-Gesellschaft kann für dieses Angebot nicht verwendet werden, weil bereits andere Transportleistungen enthalten sind.</div>';
    } elseif ($offerFormError === 'offer_company_scope_intermodal_on_standard') {
        echo '<div class="uk-alert-danger" uk-alert>Die gewählte Gesellschaft kann für dieses Angebot nicht verwendet werden, weil bereits eine Intermodal-Leistung enthalten ist.</div>';
    } elseif ($offerFormError === 'offer_company_number_conflict') {
        echo '<div class="uk-alert-danger" uk-alert>Die Angebotsnummer wäre nach der Firmenkorrektur bereits vergeben. Bitte die Nummernkreis-Einstellungen prüfen.</div>';
    }
    echo '<link rel="stylesheet" href="/assets/admin/offer-create-livesearch.css?v=1430">';
    echo '<style>.w-offer-company-first{border:1px solid rgba(130,188,33,.42);background:linear-gradient(135deg,#fbfdf7 0%,#f4f8ed 100%)}.w-offer-company-first__head{display:flex;gap:12px;align-items:flex-start;margin-bottom:16px}.w-offer-company-first__step{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;flex:0 0 34px;border-radius:11px;background:#82bc21;color:#111429;font-weight:900}.w-offer-company-first__head h3{margin:0}.w-offer-company-first__head p{margin:4px 0 0;color:#64748b}.w-customer-note-inline{display:none;margin-top:10px;padding:12px 14px;border-radius:14px;background:#fff7ed;border:1px solid #fed7aa;color:#92400e}.w-customer-note-inline.is-visible{display:block}.w-customer-note-inline strong{display:block;margin-bottom:4px}.w-offer-load-securing-preview{display:none;margin-top:10px;padding:14px;border-radius:14px;background:#f1f7e9;border:1px solid rgba(130,188,33,.55);color:#263b0e}.w-offer-load-securing-preview.is-visible{display:block}.w-offer-load-securing-preview__head{display:flex;gap:8px;align-items:center;font-weight:850;margin-bottom:6px}.w-offer-load-securing-preview__text{white-space:pre-wrap;line-height:1.45}.w-offer-load-securing-preview__images{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:10px}.w-offer-load-securing-preview__images img{display:block;width:100%;height:86px;object-fit:cover;border-radius:9px;border:1px solid rgba(17,20,41,.12)}.w-customer-note-modal{max-width:680px}.w-note-modal-head{display:flex;gap:14px;align-items:flex-start;margin-bottom:18px}.w-note-modal-icon{width:42px;height:42px;border-radius:14px;background:#fff7ed;color:#b45309;display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto}.w-note-modal-customer{font-weight:800;font-size:1.05rem;margin:10px 0 8px}.w-note-modal-text{white-space:pre-wrap;background:#f8fafc;border:1px solid #e5e7eb;border-radius:14px;padding:16px;line-height:1.5;color:#111827}</style>';
    echo '<form method="post" class="w-form-panel" id="offer-form" data-offer-id="'.(int)$id.'" data-customer-search-url="/admin/offers/customer-search" data-contact-search-url="/admin/offers/contact-search" data-address-search-url="/admin/offers/address-search">'.csrf_field().'<input type="hidden" name="return_to" value="'.e($offerReturnTo).'"><input type="hidden" name="customer_contacts_present" value="1">'.($offerMailMessageId!==''?'<input type="hidden" name="mail_message_id" value="'.e($offerMailMessageId).'"><input type="hidden" name="mail_connection_id" value="'.$offerMailConnectionId.'"><input type="hidden" name="mail_mailbox_id" value="'.$offerMailMailboxId.'"><input type="hidden" name="mail_folder_id" value="'.e($offerMailFolderId).'"><input type="hidden" name="mail_subject" value="'.e($offerMailSubject).'">':'');
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Angebotsdaten</h2><p class="w-card-subtitle">Kunde, Ansprechpartner, Gültigkeit und Notizen sind die Basis des Angebotsdokuments.</p></div><div class="w-actions"><button class="uk-button uk-button-default" type="submit" name="save_action" value="save"><span uk-icon="check"></span> Speichern</button><button class="uk-button w-primary" type="submit" name="save_action" value="save_close"><span uk-icon="check"></span> Speichern &amp; schließen</button><a class="uk-button uk-button-default" href="'.e($offerReturnTo).'">Abbrechen</a></div></div>';

    echo '<section class="w-form-section w-offer-company-first"><div class="w-offer-company-first__head"><span class="w-offer-company-first__step">1</span><div><h3 class="w-section-title">Anbietendes Unternehmen wählen</h3><p>'.($id>0?'Die Gesellschaft kann korrigiert werden. Vorhandene Leistungen werden vor dem Speichern auf Kompatibilität geprüft.':'Die Vorauswahl folgt Ihrer hinterlegten Abteilung: Intermodal verwendet WeCombi, alle anderen Abteilungen Wenzel Logistics.').'</p></div></div>';
    echo '<label for="offer-company-select">Anbietendes Unternehmen <span aria-hidden="true">*</span></label><select class="uk-select uk-form-large" name="offer_company_id" id="offer-company-select" required><option value="">Bitte wählen</option>';
    foreach($offerCompanies as $company) {
        $scopeLabel=(string)($company['service_scope']??'all')==='intermodal'?' · Intermodal':' · Standardbereiche';
        echo '<option value="'.(int)$company['id'].'" data-prefix="'.e((string)$company['number_prefix']).'" data-preview="'.e((string)$company['number_preview']).'"'.selected((int)($offer['offer_company_id']??0),(int)$company['id']).'>'.e((string)$company['name'].$scopeLabel).'</option>';
    }
    echo '</select><div class="w-small w-muted uk-margin-small-top">Steuert Angebotsnummer, Briefpapier, Absenderdaten und die zulässigen Leistungen.</div></section>';

    echo '<div class="w-form-section w-offer-party-section"><div class="w-offer-party-heading"><div><span class="w-offer-party-eyebrow"><span uk-icon="users"></span> 2 · Angebotsempfänger</span><h3 class="w-section-title">Unternehmen & Ansprechpartner</h3><p>Unternehmen über die Livesuche auswählen. Danach werden ausschließlich die zugehörigen Ansprechpartner angeboten.</p></div><span class="w-offer-live-indicator"><span class="w-offer-live-indicator__dot"></span> Live verbunden</span></div><div class="w-offer-live-grid">';
    echo '<div class="w-offer-live-field" id="offerCustomerPicker"><div class="w-offer-live-label"><label for="offer-customer-search">Unternehmen <span aria-hidden="true">*</span></label><span><span uk-icon="search"></span> Livesuche</span></div><div class="w-offer-search-control"><span class="w-offer-search-control__icon" uk-icon="search"></span><input class="uk-input" type="search" id="offer-customer-search" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort …" aria-autocomplete="list" aria-controls="offer-customer-results" aria-required="true"><button class="w-offer-search-clear" type="button" id="offer-customer-clear" aria-label="Unternehmen entfernen"><span uk-icon="close"></span></button></div><div class="w-offer-live-results" id="offer-customer-results" role="listbox"></div><div class="w-offer-selected-value" id="offer-customer-selected" aria-live="polite"></div><select class="w-offer-hidden-select" name="customer_id" id="offer-customer-select" aria-hidden="true" tabindex="-1"><option value="">Bitte wählen</option>';
    foreach($customers as $c) {
        $customerInternalNote = trim(editorjs_plain_text((string)($c['internal_note'] ?? '')));
        $customerLocation = trim((string)($c['zip'] ?? '').' '.(string)($c['city'] ?? ''));
        echo '<option value="'.(int)$c['id'].'" data-customer-name="'.e((string)$c['name']).'" data-customer-number="'.e((string)($c['main_customer_number'] ?? '')).'" data-customer-city="'.e((string)($c['city'] ?? '')).'" data-customer-location="'.e($customerLocation).'" data-internal-note="'.e($customerInternalNote).'" data-default-processor-contact-id="'.(int)($c['default_processor_contact_id'] ?? 0).'" data-default-sales-contact-id="'.(int)($c['default_sales_contact_id'] ?? 0).'"'.selected($offer['customer_id'],$c['id']).'>'.e($c['name'].((string)($c['main_customer_number'] ?? '') !== '' ? ' · '.$c['main_customer_number'] : '')).'</option>';
    }
    echo '</select><div id="customer-internal-note-inline" class="w-customer-note-inline"><strong>Interne Kundennotiz</strong><span id="customer-internal-note-inline-text"></span></div>'.(!$id?'<div id="offer-load-securing-preview" class="w-offer-load-securing-preview" aria-live="polite"><div class="w-offer-load-securing-preview__head"><span uk-icon="image"></span><span>Ladungssicherungsanforderungen des Unternehmens</span></div><div id="offer-load-securing-preview-text" class="w-offer-load-securing-preview__text"></div><div id="offer-load-securing-preview-images" class="w-offer-load-securing-preview__images"></div></div>':'').'</div>';
    echo '<div class="w-offer-live-field" id="offerContactPicker"><div class="w-offer-live-label"><label for="offer-contact-search">Ansprechpartner</label><span><span uk-icon="user"></span> Livesuche</span></div><div class="w-offer-search-control"><span class="w-offer-search-control__icon" uk-icon="user"></span><input class="uk-input" type="search" id="offer-contact-search" autocomplete="off" placeholder="Name, Funktion, E-Mail oder Telefon …" aria-autocomplete="list" aria-controls="offer-contact-results"><button class="w-offer-search-clear" type="button" id="offer-contact-clear" aria-label="Ansprechpartner entfernen"><span uk-icon="close"></span></button></div><div class="w-offer-live-results" id="offer-contact-results" role="listbox"></div><div class="w-offer-selected-value" id="offer-contact-selected" aria-live="polite"></div><select class="w-offer-hidden-select" name="customer_contact_id" id="offer-contact-select" aria-hidden="true" tabindex="-1"><option value="">Kein Ansprechpartner ausgewählt</option>';
    foreach(\App\Services\PersonNameService::forList($contacts) as $ct) {
        $contactName = \App\Services\PersonNameService::listLabel($ct);
        $contactEmail = trim((string)($ct['email'] ?? ''));
        if ($contactName === '') { $contactName = $contactEmail !== '' ? $contactEmail : 'Kontakt #'.(int)$ct['id']; }
        $suffix = trim(($ct['position'] ?: '').($ct['department'] ? ' · '.$ct['department'] : ''));
        $contactPhone = trim((string)($ct['mobile'] ?? '')) !== '' ? trim((string)$ct['mobile']) : trim((string)($ct['phone'] ?? ''));
        echo '<option data-customer-id="'.(int)$ct['customer_id'].'" data-customer-address-id="'.(int)($ct['customer_address_id'] ?? 0).'" data-contact-name="'.e($contactName).'" data-contact-meta="'.e($suffix).'" data-contact-email="'.e($contactEmail).'" data-contact-phone="'.e($contactPhone).'" value="'.(int)$ct['id'].'"'.selected($offer['customer_contact_id'] ?? '', $ct['id']).'>'.e($contactName.($suffix ? ' · '.$suffix : '').($contactEmail !== '' ? ' · '.$contactEmail : '')).'</option>';
    }
    echo '</select><select class="w-offer-hidden-select" name="customer_contact_ids[]" id="offer-contact-ids-select" multiple aria-hidden="true" tabindex="-1">';
    foreach(\App\Services\PersonNameService::forList($contacts) as $ct) {
        $contactName = \App\Services\PersonNameService::listLabel($ct);
        $contactEmail = trim((string)($ct['email'] ?? ''));
        if ($contactName === '') { $contactName = $contactEmail !== '' ? $contactEmail : 'Kontakt #'.(int)$ct['id']; }
        $suffix = trim(($ct['position'] ?: '').($ct['department'] ? ' · '.$ct['department'] : ''));
        $contactPhone = trim((string)($ct['mobile'] ?? '')) !== '' ? trim((string)$ct['mobile']) : trim((string)($ct['phone'] ?? ''));
        echo '<option selected data-customer-id="'.(int)$ct['customer_id'].'" data-customer-address-id="'.(int)($ct['customer_address_id'] ?? 0).'" data-contact-name="'.e($contactName).'" data-contact-meta="'.e($suffix).'" data-contact-email="'.e($contactEmail).'" data-contact-phone="'.e($contactPhone).'" data-receive-email="'.(array_key_exists('receive_email', $ct) ? (int)$ct['receive_email'] : 1).'" value="'.(int)$ct['id'].'">'.e($contactName).'</option>';
    }
    echo '</select><div class="w-offer-contact-help" id="offer-contact-help"><span uk-icon="info"></span><span>Mehrere Kontakte auswählen. Der erste Kontakt ist der Hauptansprechpartner; weitere werden persönlich angesprochen und beim Versand als CC vorgeschlagen.</span></div></div>';
    if (db_column_exists('offers', 'customer_address_id')) {
        echo '<div class="w-offer-live-field" id="offerAddressPicker"><div class="w-offer-live-label"><label for="offer-address-select">Empfängeradresse</label><span><span uk-icon="location"></span> Niederlassung</span></div><select class="uk-select" name="customer_address_id" id="offer-address-select"><option value="0">Hauptadresse des Unternehmens</option>';
        foreach ($branchAddresses as $branch) {
            $label = trim((string)($branch['label'] ?: $branch['name'] ?: ('Niederlassung #'.(int)$branch['id'])));
            $place = trim((string)($branch['street'] ?? '').', '.trim((string)($branch['zip'] ?? '').' '.(string)($branch['city'] ?? '')), ' ,');
            echo '<option value="'.(int)$branch['id'].'"'.selected((int)($offer['customer_address_id'] ?? 0),(int)$branch['id']).'>'.e($label.($place!==''?' · '.$place:'')).'</option>';
        }
        echo '</select><div class="w-offer-contact-help"><span uk-icon="info"></span><span>Die gewählte Adresse erscheint als Empfängeranschrift im Angebot und PDF.</span></div></div>';
    }
    echo '</div><div class="w-offer-party-actions">'.(!$id ? '<a class="uk-button w-primary uk-button-small" href="/admin/leads/mail-inbox?target=offer"><span uk-icon="mail"></span> Kundenmail aus Posteingang</a>' : '').'<a class="uk-button uk-button-default uk-button-small" id="offer-new-contact-button" href="#new-customer-contact-modal" uk-toggle><span uk-icon="plus"></span> Neuen Ansprechpartner anlegen</a><a class="uk-button uk-button-text uk-button-small" id="offer-open-customer-button" href="/admin/customers" target="_blank" rel="noopener"><span uk-icon="database"></span> Kundenstamm öffnen</a></div></div>';

    $dispatcherDerivations = [];
    foreach ((array)($wenzelOfferContactRoles['dispatcher']['contacts'] ?? []) as $dispatcherContact) {
        $dispatcherId = (int)($dispatcherContact['id'] ?? 0);
        if ($dispatcherId <= 0) { continue; }
        $leadLabels = [];
        foreach (\App\Services\OfferContactAreaService::leadContextsForDispatchers($pdo, [$dispatcherId]) as $leadContext) {
            $areas = array_values(array_filter(array_map(static fn(array $area): string => trim((string)($area['name'] ?? '')), (array)($leadContext['areas'] ?? []))));
            $leadLabels[] = trim((string)($leadContext['name'] ?? 'Bereichsleitung')).($areas ? ' · '.implode(', ', $areas) : '');
        }
        $mailLabels = [];
        foreach (\App\Services\OfferContactAreaService::orderMailContextsForDispatchers($pdo, [$dispatcherId]) as $mailContext) {
            $mailLabels[] = trim((string)($mailContext['department_name'] ?? 'Abteilung')).' · '.trim((string)($mailContext['email'] ?? ''));
        }
        $dispatcherDerivations[$dispatcherId] = ['area_leads'=>$leadLabels, 'order_mails'=>$mailLabels];
    }
    if (!$canManageSales) {
        echo '<p class="w-small w-muted">Der Kunden-Außendienst wird automatisch übernommen. Änderungen dürfen nur berechtigte Benutzer durchführen.</p>';
    }
    echo '<input type="hidden" name="wenzel_contacts_present" value="1"><div class="w-form-section w-offer-internal-contacts"><div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title">Interne Ansprechpartner</h3><p class="w-card-subtitle">Die Zuordnung und der PDF-Andruck werden hier für das gesamte Angebot festgelegt.</p></div><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/contacts" target="_blank" rel="noopener"><span uk-icon="settings"></span> Ansprechpartner-Einstellungen</a></div>';
    echo '<style>.w-offer-contact-grid{display:grid;grid-template-columns:repeat(3,minmax(220px,1fr));gap:12px;margin-top:14px}.w-offer-contact-card{border:1px solid #e2e8f0;border-radius:10px;background:#fff;padding:12px}.w-offer-contact-card h4{margin:0 0 8px;font-size:.95rem}.w-offer-contact-choices{display:grid;gap:6px;max-height:210px;overflow:auto}.w-offer-contact-choice{display:flex;gap:8px;align-items:flex-start;border:1px solid #edf0f4;border-radius:8px;padding:8px;background:#fafbfc}.w-offer-contact-choice input{margin-top:3px}.w-offer-contact-choice strong,.w-offer-contact-choice small{display:block}.w-offer-contact-choice small{color:#64748b}.w-offer-derived-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px}.w-offer-derived-card{border:1px solid #cfe5aa;border-radius:10px;background:#f7fbef;padding:12px}.w-offer-derived-card h4{margin:0 0 7px}.w-offer-derived-list{display:grid;gap:5px}.w-offer-derived-item{border:1px solid #dceac6;border-radius:7px;background:#fff;padding:7px 9px}.w-offer-derived-empty{color:#64748b;font-size:.85rem}@media(max-width:900px){.w-offer-contact-grid{grid-template-columns:1fr}.w-offer-derived-grid{grid-template-columns:1fr}}</style><div class="w-offer-contact-grid">';
    foreach ($wenzelOfferContactRoles as $roleKey => $roleConfig) {
        $selectedIds = array_map('intval', (array)($assignedWenzelContacts[$roleKey] ?? []));
        echo '<section class="w-offer-contact-card"><h4>'.e((string)$roleConfig['label']).(!empty($roleConfig['required']) ? ' *' : '').'</h4>'.(!empty($roleConfig['multiple'])?'<div class="w-small w-muted uk-margin-small-bottom">Mehrfachauswahl möglich</div>':'').'<div class="w-offer-contact-choices">';
        foreach (\App\Services\PersonNameService::sorted((array)($roleConfig['contacts'] ?? [])) as $internalContact) {
            $contactId = (int)($internalContact['id'] ?? 0);
            if ($contactId <= 0) { continue; }
            $meta = array_values(array_filter([trim((string)($internalContact['department_name'] ?? '')), trim((string)($internalContact['area_name'] ?? '')), trim((string)($internalContact['email'] ?? ''))], static fn(string $value): bool => $value !== ''));
            echo '<label class="w-offer-contact-choice"><input class="uk-checkbox" type="checkbox" name="wenzel_contacts['.e($roleKey).'][]" value="'.$contactId.'" data-offer-contact-role="'.e($roleKey).'"'.(in_array($contactId,$selectedIds,true)?' checked':'').($roleKey==='dispatcher'?' data-offer-dispatcher':'').($roleKey==='sales'&&!$canManageSales?' disabled':'').'><span><strong>'.e(\App\Services\PersonNameService::admin($internalContact) ?: (string)($internalContact['name'] ?? 'Kontakt')).'</strong><small>'.e(implode(' · ',$meta)).'</small></span></label>';
        }
        if (empty($roleConfig['contacts'])) { echo '<div class="w-offer-derived-empty">Keine aktiven Kontakte für diese Rolle gepflegt.</div>'; }
        echo '</div>';
        if ($roleKey==='sales' && !$canManageSales && $id>0) { echo '<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/admin/sales-assignment-requests/create?entity_type=offer&amp;entity_id='.(int)$id.'">Änderung anfordern</a></div>'; }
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
    echo '</section></div><script>(function(){const map='.json_encode($dispatcherDerivations,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).';const dispatcherInputs=[...document.querySelectorAll("[data-offer-dispatcher]")],leadBox=document.querySelector("[data-derived-area-leads]"),mailBox=document.querySelector("[data-derived-order-mails]");function render(box,values,empty){if(!box)return;box.innerHTML="";[...new Set(values)].forEach(value=>{const item=document.createElement("div");item.className="w-offer-derived-item";item.textContent=value;box.appendChild(item);});if(!box.children.length){const item=document.createElement("div");item.className="w-offer-derived-empty";item.textContent=empty;box.appendChild(item);}}function sync(){let leads=[],mails=[];dispatcherInputs.filter(input=>input.checked).forEach(input=>{const data=map[input.value]||{};leads=leads.concat(data.area_leads||[]);mails=mails.concat(data.order_mails||[]);});render(leadBox,leads,"Wird aus den gewählten Disponenten und deren Bereichen ermittelt.");render(mailBox,mails,"Keine Auftragsmail für die Abteilungen der gewählten Disponenten hinterlegt.");}dispatcherInputs.forEach(input=>input.addEventListener("change",sync));sync();})();</script></div>';

    echo (new \App\Views\ViewRenderer())->render('offers/contact/pdf-controls', ['contactPdfRoles'=>$contactPdfRoles ?? []]);

    echo '<div class="w-form-section"><h3 class="w-section-title">Angebot</h3><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-3@m"><label>Angebotsnummer</label><input class="uk-input" id="offer-number-preview" value="'.e($offer['offer_number']).'" readonly aria-readonly="true"><input type="hidden" name="offer_number_display" value="'.e($offer['offer_number']).'"><div class="w-small w-muted uk-margin-small-top">Gemeinsame laufende Nummer; nur das Firmenpräfix unterscheidet sich.</div></div>';
    echo '<script>(function(){var company=document.getElementById("offer-company-select"),preview=document.getElementById("offer-number-preview");if(!company||!preview)return;var originalNumber='.json_encode((string)$offer['offer_number']).',initial=company.options[company.selectedIndex],originalPrefix=initial?String(initial.dataset.prefix||""):"",editing='.($id?'true':'false').';function sync(){var option=company.options[company.selectedIndex];if(!option)return;if(!editing){if(option.dataset.preview)preview.value=option.dataset.preview;return;}var prefix=String(option.dataset.prefix||"");if(originalPrefix&&originalNumber.toUpperCase().indexOf(originalPrefix.toUpperCase())===0)preview.value=prefix+originalNumber.slice(originalPrefix.length);else preview.value=originalNumber.replace(/^[A-Za-z]+/,prefix);}company.addEventListener("change",sync);sync();})();</script>';
    if ($id > 0 && current_user_is_superadmin() && !empty($ownerUsers)) {
        echo '<div class="uk-width-1-3@m"><label>Besitzer</label><select class="uk-select" name="owner_user_id" required><option value=""'.selected((int)($offer['created_by'] ?? 0),0).'>Bitte wählen</option>';
        foreach (\App\Services\PersonNameService::forList($ownerUsers) as $ownerUser) {
            $ownerName = trim((string)($ownerUser['name'] ?? ''));
            $ownerEmail = trim((string)($ownerUser['email'] ?? ''));
            $ownerStatus = trim((string)($ownerUser['status'] ?? ''));
            $ownerLabel = $ownerName !== '' ? $ownerName : ($ownerEmail !== '' ? $ownerEmail : 'Benutzer #'.(int)$ownerUser['id']);
            if ($ownerStatus !== '' && $ownerStatus !== 'active') $ownerLabel .= ' · inaktiv';
            echo '<option value="'.(int)$ownerUser['id'].'"'.selected((int)($offer['created_by'] ?? 0),(int)$ownerUser['id']).'>'.e($ownerLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted uk-margin-small-top">Nur Superadmins können den Datensatzinhaber ändern.</div></div>';
    }
    echo '<div class="uk-width-1-3@m"><label>Status</label><select class="uk-select" name="status">';
    foreach($offerFormStatusOptions as $k=>$l) echo '<option value="'.e((string)$k).'"'.selected($offerFormStatusKey,(string)$k).'>'.e((string)$l).'</option>';
    echo '</select></div>';
    echo '<div class="uk-width-1-3@m"><label>Währung</label><input class="uk-input" name="currency" maxlength="3" value="'.e($offer['currency']).'"></div>';
    echo '<div class="uk-width-1-2@m"><label>Titel</label><input class="uk-input" name="title" value="'.e(wenzel_display_text((string)$offer['title'])).'" required></div>';
    echo '<div class="uk-width-1-2@m"><label>Projektname</label><input class="uk-input" name="project_name" value="'.e(wenzel_display_text((string)$offer['project_name'])).'"></div>';
    echo '<div class="uk-width-1-3@m"><label>Angebotsdatum</label><input class="uk-input" type="date" name="offer_date" value="'.e($offer['offer_date']).'"></div>';
    echo '<div class="uk-width-1-3@m"><label>Gültig bis</label><input class="uk-input" type="date" name="valid_until" value="'.e($offer['valid_until']).'"></div>';
    echo '<div class="uk-width-1-3@m"><label>Reminder Kunde nach Tagen</label><input class="uk-input" type="number" min="0" max="365" name="customer_reminder_days" value="'.e((string)($offer['customer_reminder_days'] ?? $customerReminderDefaultDays)).'"><div class="w-small w-muted">0 deaktiviert. Standard kommt aus Maileinstellungen und kann je Angebot überschrieben werden.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>Reminder Außendienst nach Tagen</label><input class="uk-input" type="number" min="0" max="365" name="sales_reminder_days" value="'.e((string)($offer['sales_reminder_days'] ?? $salesReminderDefaultDays)).'"><div class="w-small w-muted">0 deaktiviert. Standard kommt aus Maileinstellungen und kann je Angebot überschrieben werden.</div></div>';
    echo '<div class="uk-width-1-3@m"><label>Vorlage</label><select class="uk-select" name="template_id"><option value="">Keine Vorlage</option>';
    foreach($templates as $t) echo '<option value="'.(int)$t['id'].'"'.selected($offer['template_id'],$t['id']).'>'.e($t['name']).'</option>';
    echo '</select></div></div></div>';

    echo '<div class="w-form-section"><h3 class="w-section-title">Notizen</h3><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Kundennotiz</label><textarea class="uk-textarea" rows="5" name="customer_note">'.e($offer['customer_note']).'</textarea></div>';
    echo '<div class="uk-width-1-2@m"><label>Interne Notiz</label><textarea class="uk-textarea" rows="5" name="internal_note">'.e($offer['internal_note']).'</textarea></div>';
    $loadSecuringMode = (string)($offer['load_securing_mode'] ?? 'customer');
    echo '<div class="uk-width-1-1"><hr><h3 class="w-section-title">Ladungssicherung</h3><div class="w-small w-muted uk-margin-small-bottom">Unternehmensstandard übernehmen, für dieses Angebot abweichend definieren oder deaktivieren.</div></div>';
    echo '<div class="uk-width-1-2@m"><label>Vorgabe</label><select class="uk-select" name="load_securing_mode" id="offerLoadSecuringMode"><option value="customer"'.selected($loadSecuringMode,'customer').'>Unternehmensstandard übernehmen</option><option value="custom"'.selected($loadSecuringMode,'custom').'>Abweichend für dieses Angebot</option><option value="none"'.selected($loadSecuringMode,'none').'>Keine Ladungssicherungsanforderung</option></select></div>';
    echo '<div class="uk-width-1-2@m"><label>Darstellung</label><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="show_load_securing" value="1"'.checked(!empty($offer['show_load_securing'])).'> Im Angebots-PDF darstellen</label><div class="w-small w-muted uk-margin-small-top">Die Unternehmensbilder werden als Galerie ergänzt.</div></div>';
    echo '<div class="uk-width-1-1" id="offerLoadSecuringCustom"><label>Abweichende Anforderungen</label><textarea class="uk-textarea" data-editorjs="off" rows="6" name="load_securing_requirements" placeholder="Nur ausfüllen, wenn „Abweichend“ gewählt ist">'.e((string)($offer['load_securing_requirements'] ?? '')).'</textarea></div>';
    echo '<script>(function(){var mode=document.getElementById("offerLoadSecuringMode"),box=document.getElementById("offerLoadSecuringCustom");function sync(){if(box){box.hidden=!mode||mode.value!=="custom";}}if(mode){mode.addEventListener("change",sync);}sync();})();</script>';
    echo '</div></div>';

    echo '<div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Angebot speichern</button></div></form>';

    echo '<div id="customer-internal-note-modal" uk-modal><div class="uk-modal-dialog uk-modal-body uk-border-rounded w-customer-note-modal"><button class="uk-modal-close-default" type="button" uk-close></button><div class="w-note-modal-head"><span class="w-note-modal-icon" uk-icon="warning"></span><div><h2 class="uk-modal-title">Interne Kundennotiz</h2></div></div><div class="w-note-modal-customer" id="customer-note-modal-customer"></div><div class="w-note-modal-text" id="customer-note-modal-text"></div><div class="uk-margin-top uk-text-right"><button class="uk-button w-primary uk-modal-close" type="button" data-ack-offer-internal-note>Verstanden</button></div></div></div>';

    echo '<div id="new-customer-contact-modal" uk-modal><div class="uk-modal-dialog uk-modal-body uk-border-rounded"><button class="uk-modal-close-default" type="button" uk-close></button><h2 class="uk-modal-title">Ansprechpartner anlegen</h2><p class="w-muted">Der Ansprechpartner wird dem aktuell gewählten Kunden zugeordnet und als Angebotskontakt vorgemerkt.</p><form method="post" action="/admin/offers/customer-contact/create/">'.csrf_field().'<input type="hidden" name="offer_id" value="'.(int)$id.'"><input type="hidden" name="customer_id" id="new-contact-customer-id" value="'.(int)($offer['customer_id'] ?? 0).'"><div class="uk-grid-small" uk-grid>';
    echo '<style>.w-signature-parser-box{border:1px solid #e5e7eb;background:#f8fafc;border-radius:16px;padding:14px;margin:8px 0 12px}.w-signature-parser-box label{font-weight:800;color:#111429}.w-signature-parser-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:8px}.w-signature-parser-hit{color:#31570f;font-weight:700}.w-signature-parser-warn{color:#9a3412;font-weight:700}</style>';
    echo '<div class="uk-width-1-1"><div class="w-signature-parser-box js-contact-signature-parser"><label>Signatur des Kunden einfügen</label><textarea class="uk-textarea" rows="6" data-signature-source data-editorjs="off" data-plain-text="1" placeholder="Kundensignatur hier einfügen, z. B. aus einer E-Mail …"></textarea><div class="w-signature-parser-actions"><button class="uk-button uk-button-default uk-button-small" type="button" data-signature-parse><span uk-icon="bolt"></span> Kontaktdaten aus Signatur auslesen</button><span class="w-small w-muted" data-signature-status>Die Felder darunter können danach manuell korrigiert werden.</span></div></div></div>';

    echo '<div class="uk-width-1-3"><label>Anrede</label><select class="uk-select" name="salutation"><option value="">—</option><option value="frau">Frau</option><option value="herr">Herr</option><option value="divers">Divers</option></select></div><div class="uk-width-1-3"><label>Titel</label><input class="uk-input" name="title"></div><div class="uk-width-1-3"><label>Abteilung</label><input class="uk-input" name="department"></div>';
    echo '<div class="uk-width-1-2"><label>Vorname</label><input class="uk-input" name="first_name"></div><div class="uk-width-1-2"><label>Nachname</label><input class="uk-input" name="last_name" required></div>';
    echo '<div class="uk-width-1-2"><label>Position</label><input class="uk-input" name="position"></div><div class="uk-width-1-2"><label>E-Mail</label><input class="uk-input" type="email" name="email"></div>';
    echo '<div class="uk-width-1-2"><label>Telefon</label><input class="uk-input" name="phone"></div><div class="uk-width-1-2"><label>Mobil</label><input class="uk-input" name="mobile"></div>';
    if (db_column_exists('customer_contacts', 'customer_address_id')) {
        echo '<div class="uk-width-1-1"><label>Niederlassung</label><select class="uk-select" name="customer_address_id" id="new-contact-address-select"><option value="0">Hauptadresse / keine feste Niederlassung</option>';
        foreach ($branchAddresses as $branch) { $label=trim((string)($branch['label'] ?: $branch['name'] ?: ('Niederlassung #'.(int)$branch['id']))); echo '<option value="'.(int)$branch['id'].'">'.e($label).'</option>'; }
        echo '</select></div>';
    }
    echo '<div class="uk-width-1-2"><label><input class="uk-checkbox" type="checkbox" name="is_primary"> Hauptansprechpartner</label></div></div><div class="uk-margin-top"><button class="uk-button w-primary">Ansprechpartner speichern</button></div></form></div></div>';

    echo '<script>
(function(){
  const customer = document.getElementById("offer-customer-select");
  const contact = document.getElementById("offer-contact-select");
  const processorSelect = document.getElementById("wenzel-processor-contact-select");
  const salesSelect = document.getElementById("wenzel-sales-contact-select");
  const modalCustomer = document.getElementById("new-contact-customer-id");
  const noteModal = document.getElementById("customer-internal-note-modal");
  const noteCustomer = document.getElementById("customer-note-modal-customer");
  const noteText = document.getElementById("customer-note-modal-text");
  const noteInline = document.getElementById("customer-internal-note-inline");
  const noteInlineText = document.getElementById("customer-internal-note-inline-text");
  const loadSecuringPreview = document.getElementById("offer-load-securing-preview");
  const loadSecuringPreviewText = document.getElementById("offer-load-securing-preview-text");
  const loadSecuringPreviewImages = document.getElementById("offer-load-securing-preview-images");
  const isCreateMode = '.($id ? 'false' : 'true').';
  const shownNotes = new Set();
  function setInlineNote(note){
    note = (note || "").trim();
    if(!noteInline || !noteInlineText) return;
    if(!note){
      noteInline.classList.remove("is-visible");
      noteInlineText.textContent = "";
      return;
    }
    noteInlineText.textContent = note;
    noteInline.classList.add("is-visible");
  }
  function setLoadSecuringPreview(loadSecuring){
    if(!loadSecuringPreview || !loadSecuringPreviewText || !loadSecuringPreviewImages) return;
    const data = loadSecuring && typeof loadSecuring === "object" ? loadSecuring : {};
    const text = String(data.text || "").trim();
    const images = Array.isArray(data.images) ? data.images : [];
    loadSecuringPreviewText.textContent = text;
    loadSecuringPreviewText.hidden = !text;
    loadSecuringPreviewImages.replaceChildren();
    images.forEach(function(image){
      if(!image || !image.url) return;
      const link = document.createElement("a");
      link.href = String(image.url);
      link.target = "_blank";
      link.rel = "noopener";
      const img = document.createElement("img");
      img.src = String(image.url);
      img.alt = String(image.name || "Ladungssicherung");
      link.appendChild(img);
      loadSecuringPreviewImages.appendChild(link);
    });
    loadSecuringPreviewImages.hidden = loadSecuringPreviewImages.children.length === 0;
    loadSecuringPreview.classList.toggle("is-visible", !!text || loadSecuringPreviewImages.children.length > 0);
  }
  function openCustomerInternalNote(name, note, force){
    note = (note || "").trim();
    if(!note) { setInlineNote(""); return; }
    setInlineNote(note);
    const cid = customer ? customer.value : "";
    const key = cid + ":" + note;
    if(!force && shownNotes.has(key)) return;
    shownNotes.add(key);
    if(noteCustomer) noteCustomer.textContent = name || "Kunde";
    if(noteText) noteText.textContent = note;
    if(noteModal && typeof UIkit !== "undefined") {
      UIkit.modal(noteModal).show();
    }
  }
  function showCustomerInternalNote(force){
    if(!customer) return;
    const opt = customer.options[customer.selectedIndex];
    if(!opt || !opt.value) { setInlineNote(""); setLoadSecuringPreview(null); return; }
    setLoadSecuringPreview(null);
    const fallbackName = opt.getAttribute("data-customer-name") || opt.textContent || "Kunde";
    const fallbackNote = (opt.getAttribute("data-internal-note") || "").trim();
    if(fallbackNote){
      openCustomerInternalNote(fallbackName, fallbackNote, force);
    } else {
      setInlineNote("");
    }
    fetch("/admin/offers/customer-internal-note?customer_id=" + encodeURIComponent(opt.value), {credentials:"same-origin", headers:{"Accept":"application/json"}})
      .then(function(r){ return r.ok ? r.json() : null; })
      .then(function(data){
        if(!data || !data.ok) return;
        const liveNote = (data.note || "").trim();
        const liveName = data.customer_name || fallbackName;
        const current = customer && customer.value ? String(customer.value) : "";
        if(current !== String(data.customer_id || opt.value)) return;
        setLoadSecuringPreview(data.load_securing || null);
        if(liveNote){ openCustomerInternalNote(liveName, liveNote, force); }
        else if(!fallbackNote){ setInlineNote(""); }
      })
      .catch(function(){ /* Fallback: data attribute above. */ });
  }
  function applyCustomerDefaultOfferContacts(force){
    if(!customer) return;
    const opt = customer.options[customer.selectedIndex];
    if(!opt || !opt.value) return;
    const processorId = opt.getAttribute("data-default-processor-contact-id") || "0";
    const salesId = opt.getAttribute("data-default-sales-contact-id") || "0";
    function setSelectValue(sel, value){
      if(!sel || !value || value === "0") return false;
      const exists = Array.from(sel.options).some(function(o){ return String(o.value) === String(value); });
      if(!exists) return false;
      if(force || !sel.value || sel.value === "0") { sel.value = String(value); return true; }
      return false;
    }
    const changedProcessor = setSelectValue(processorSelect, processorId);
    let changedSales = setSelectValue(salesSelect, salesId);
    const salesInputs = Array.from(document.querySelectorAll("[data-offer-contact-role=\"sales\"]"));
    if(force || (isCreateMode && salesId !== "0") || !salesInputs.some(input => input.checked)) {
      salesInputs.forEach(function(input){ const checked = String(input.value) === String(salesId); if(input.checked !== checked) changedSales = true; input.checked = checked; });
    }
    if((changedProcessor || changedSales) && window.UIkit && UIkit.notification){
      UIkit.notification({message:"Standard-Zuständigkeit des Kunden wurde übernommen.",status:"primary",pos:"bottom-right"});
    }
  }
  function filterContacts(){
    if(!customer || !contact) return;
    const cid = customer.value;
    if(modalCustomer) modalCustomer.value = cid || "";
    Array.from(contact.options).forEach(function(opt){
      if(!opt.value){ opt.hidden = false; return; }
      opt.hidden = cid && opt.getAttribute("data-customer-id") !== cid;
    });
    const selected = contact.options[contact.selectedIndex];
    if(selected && selected.hidden){ contact.value = ""; }
  }
  if(customer){
    customer.addEventListener("change", function(){ filterContacts(); applyCustomerDefaultOfferContacts(true); showCustomerInternalNote(true); });
    customer.addEventListener("input", function(){ filterContacts(); showCustomerInternalNote(true); });
    filterContacts();
    if(customer.value){ applyCustomerDefaultOfferContacts(false); }
    if(isCreateMode){
      if(document.readyState === "loading"){
        document.addEventListener("DOMContentLoaded", function(){ window.setTimeout(function(){ showCustomerInternalNote(true); }, 250); });
      } else {
        window.setTimeout(function(){ showCustomerInternalNote(true); }, 250);
      }
    }
  }
})();
</script>';

    echo '<script src="/assets/admin/offer-create-livesearch.js?v=1431" defer></script>';

    echo <<<'HTML'
<script id="w-contact-signature-parser-v1264">
(function(){
  if(window.wenzelContactSignatureParserLoaded){return;}
  window.wenzelContactSignatureParserLoaded=true;
  function normLine(v){return String(v||'').replace(/\u00a0/g,' ').replace(/^[\s\-–—•|]+/,'').replace(/[\s|]+$/,'').trim();}
  function setField(form,name,value){
    value=String(value||'').trim(); if(!value){return false;}
    var field=form.querySelector('[name="'+name+'"]'); if(!field){return false;}
    field.value=value; field.dispatchEvent(new Event('input',{bubbles:true})); field.dispatchEvent(new Event('change',{bubbles:true})); return true;
  }
  function cleanPhone(v){
    v=String(v||'').replace(/\s*(E-?Mail|Mail|Telefon|Tel\.?|Phone|Mobil|Mobile|Handy|GSM|Fax)\s*:?\s*/ig,' ');
    var m=v.match(/(?:\+|00)?\d[\d\s()\/\-.]{5,}\d/g); if(!m){return '';}
    return m.sort(function(a,b){return b.length-a.length;})[0].replace(/\s+/g,' ').trim();
  }
  function looksLikeCompanyOrAddress(line){
    return /(gmbh|gesmbh|kg\b|ag\b|e\.u\.|llc|ltd|inc\b|logistics|spedition|transport|straße|strasse|str\.|gasse|weg\b|platz\b|office|headquarters|www\.|http|uid|fn\b|firmenbuch|gericht|bank|iban|bic|disclaimer|confidential|vertraulich|austria|österreich|deutschland|tel\.|telefon|mobile|mobil|handy|fax|@)/i.test(line) || /\b\d{4,5}\b/.test(line);
  }
  function extractEmail(text){var m=String(text||'').match(/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i); return m ? m[0].trim().toLowerCase() : '';}
  function extractPhones(lines){
    var candidates=[]; lines.forEach(function(line){var p=cleanPhone(line); if(p){candidates.push({line:line,phone:p});}});
    var mobile='', phone='';
    candidates.forEach(function(c){
      if(!mobile && /(mobil|mobile|handy|cell|gsm|\bm\s*[:.])/i.test(c.line)){mobile=c.phone;}
      if(!phone && /(tel|telefon|phone|direct|durchwahl|\bt\s*[:.])/i.test(c.line) && !/(mobil|mobile|handy|cell|gsm)/i.test(c.line)){phone=c.phone;}
    });
    if(!mobile){var mob=candidates.find(function(c){return /(\+\s*43|0043|0)\s*[\/\-. ]?6\d{2}/.test(c.phone);}); if(mob){mobile=mob.phone;}}
    if(!phone){var tel=candidates.find(function(c){return c.phone && c.phone!==mobile;}); if(tel){phone=tel.phone;}}
    return {phone:phone,mobile:mobile};
  }
  function extractName(lines){
    var skip=/^(mit freundlichen grüßen|freundliche grüße|best regards|kind regards|beste grüße|viele grüße|lg|mfg)$/i;
    var titleTokens=['Dr.','Dr','Mag.','Mag','Ing.','Ing','DI','Dipl.-Ing.','Dipl.-Ing','Prof.','Prof','MBA','MSc','BSc','BA','MA','LL.M.','LLM'];
    for(var i=0;i<lines.length;i++){
      var line=lines[i]; if(!line || skip.test(line) || looksLikeCompanyOrAddress(line)){continue;}
      if(/\d|@|www\.|http/i.test(line)){continue;}
      var compact=line.replace(/[,;|]+/g,' ').replace(/\s+/g,' ').trim();
      var tokens=compact.split(' ').filter(Boolean);
      if(tokens.length<2 || tokens.length>7){continue;}
      var letters=tokens.filter(function(t){return /[A-Za-zÄÖÜäöüß]/.test(t);});
      if(letters.length<2){continue;}
      var tks=tokens.slice(); var titles=[];
      while(tks.length && titleTokens.indexOf(tks[0].replace(/,$/,''))!==-1){titles.push(tks.shift().replace(/,$/,''));}
      if(tks.length<2){continue;}
      return {line:line,index:i,title:titles.join(' '),first:tks.shift(),last:tks.join(' ')};
    }
    return {line:'',index:-1,title:'',first:'',last:''};
  }
  function extractRole(lines,nameIndex){
    var roleWords=/(sales|manager|leitung|leiter|head|geschäftsführung|prokurist|einkauf|vertrieb|disposition|dispo|logistik|customer service|assistenz|innendienst|außendienst|aussendienst|key account|account|operations|export|import|warehouse|lager)/i;
    var position='', department='';
    lines.forEach(function(line,idx){
      if(idx===nameIndex || looksLikeCompanyOrAddress(line)){return;}
      if(!position && roleWords.test(line) && line.length<90){position=line;}
      if(!department && /(abteilung|department|team|bereich|vertrieb|einkauf|logistik|disposition|dispo|sales|operations|export|import|lager|warehouse)/i.test(line) && line.length<90){department=line.replace(/^(abteilung|department|team|bereich)\s*:?\s*/i,'').trim();}
    });
    if(!position && nameIndex>=0){
      for(var i=nameIndex+1;i<Math.min(lines.length,nameIndex+4);i++){
        var l=lines[i]; if(l && !looksLikeCompanyOrAddress(l) && !/\d|@|www\.|http/i.test(l) && l.length<90){position=l; break;}
      }
    }
    if(department && position && department.toLowerCase()===position.toLowerCase()){department='';}
    return {position:position,department:department};
  }
  function parseSignature(text){
    var raw=String(text||'');
    var lines=raw.replace(/\r/g,'\n').split('\n').map(normLine).filter(Boolean);
    var email=extractEmail(raw), phones=extractPhones(lines), name=extractName(lines), role=extractRole(lines,name.index);
    var salutation='';
    if(name.line){
      var before=raw.slice(0, raw.indexOf(name.line)+name.line.length);
      if(new RegExp('\\bFrau\\s+'+name.first.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'i').test(before)){salutation='frau';}
      if(new RegExp('\\bHerr\\s+'+name.first.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'),'i').test(before)){salutation='herr';}
    }
    return {salutation:salutation,title:name.title,first_name:name.first,last_name:name.last,position:role.position,department:role.department,email:email,phone:phones.phone,mobile:phones.mobile};
  }
  function stripHtml(html){
    var box=document.createElement('div'); box.innerHTML=String(html||'').replace(/<br\s*\/?>(?=.)/gi,'\n');
    return String(box.textContent||box.innerText||'').replace(/\u00a0/g,' ').trim();
  }
  function editorDataToText(data){
    if(!data || !Array.isArray(data.blocks)){return '';}
    return data.blocks.map(function(block){
      var d=block && block.data ? block.data : {};
      if(block.type==='list' && Array.isArray(d.items)){
        return d.items.map(function(item){return stripHtml(typeof item==='string'?item:(item&&item.content?item.content:''));}).filter(Boolean).join('\n');
      }
      return stripHtml(d.text || d.content || d.caption || '');
    }).filter(Boolean).join('\n');
  }
  function readSignatureText(source){
    if(!source){return Promise.resolve('');}
    var direct=String(source.value||'').trim();
    if(direct){return Promise.resolve(direct);}
    if(source._wenzelEditorJS && typeof source._wenzelEditorJS.save==='function'){
      return source._wenzelEditorJS.save().then(function(data){
        var text=editorDataToText(data);
        if(text){source.value=text;}
        return text;
      }).catch(function(){return direct;});
    }
    var holder=source.nextElementSibling;
    if(holder && holder.classList && holder.classList.contains('w-editorjs-holder')){
      var text=String(holder.innerText||'').trim();
      if(text){source.value=text; return Promise.resolve(text);}
    }
    return Promise.resolve(direct);
  }
  document.addEventListener('click',function(ev){
    var btn=ev.target.closest('[data-signature-parse]'); if(!btn){return;}
    var block=btn.closest('.js-contact-signature-parser'); var form=btn.closest('form'); if(!block||!form){return;}
    var source=block.querySelector('[data-signature-source]'); var status=block.querySelector('[data-signature-status]');
    if(status){status.textContent='Signatur wird ausgelesen …';status.className='w-small w-muted';}
    readSignatureText(source).then(function(text){
      if(!String(text||'').trim()){if(status){status.textContent='Bitte zuerst eine Signatur einfügen.';status.className='w-small w-signature-parser-warn';} return;}
      var data=parseSignature(text); var count=0;
      Object.keys(data).forEach(function(k){if(setField(form,k,data[k])){count++;}});
      if(status){status.textContent=count>0 ? (count+' Feld(er) automatisch befüllt. Bitte kurz prüfen.') : 'Es konnten keine eindeutigen Kontaktdaten erkannt werden.'; status.className='w-small '+(count>0?'w-signature-parser-hit':'w-signature-parser-warn');}
    });
  });
})();
</script>
HTML;
page_end();
