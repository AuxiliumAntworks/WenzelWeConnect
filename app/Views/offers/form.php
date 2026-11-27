<?php declare(strict_types=1);
    page_back_action($offerReturnTo, 'Zurück zur Übersicht');
    page_start($id?'Angebot bearbeiten':'Angebot anlegen','Angebotsdaten, Kunde und Ansprechpartner sauber erfassen.');
    alert_saved();
    if (!empty($offerFormMessage)) echo '<div class="uk-alert-danger" role="alert">'.e($offerFormMessage).'</div>';
    if ($offerMailImportNotice !== '') {
        echo '<div class="uk-alert-success" uk-alert><strong>Kundenmail übernommen.</strong><br>'.e($offerMailImportNotice).' Unternehmen, Ansprechpartner, Titel, KI-Auswertung und interne Notiz können vor dem Speichern geändert werden.</div>';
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
    if ($offerFormError === 'valid_from_invalid') {
        echo '<div class="uk-alert-danger" role="alert">Bitte ein gültiges Gültig-von-Datum eingeben.</div>';
    } elseif ($offerFormError === 'valid_from_schema') {
        echo '<div class="uk-alert-danger" role="alert">Das Feld „Gültig von“ ist noch nicht verfügbar. Bitte die Administration informieren. Es wurde nichts gespeichert.</div>';
    } elseif ($offerFormError === 'valid_from_conflict') {
        echo '<div class="uk-alert-danger" role="alert">Das Gültig-von-Datum wurde inzwischen geändert. Bitte den aktuellen Stand neu laden.</div>';
    } elseif ($offerFormError === 'ai_note_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Die KI-Auswertung muss gültiger Text mit höchstens 100.000 Zeichen sein.</div>';
    } elseif ($offerFormError === 'ai_note_schema') {
        echo '<div class="uk-alert-danger" uk-alert>Das separate Feld für die KI-Auswertung fehlt. Bitte Migration 359 bereitstellen; es wurde nichts gespeichert.</div>';
    } elseif ($offerFormError === 'sales_potential_forbidden') {
        echo '<div class="uk-alert-danger" uk-alert>Keine Berechtigung für die Angebots-Umsatzplanung. Die Änderungen wurden nicht gespeichert.</div>';
    } elseif ($offerFormError === 'sales_potential_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Bitte einen gültigen erwarteten Umsatz mit höchstens zwei Nachkommastellen, einen Zeitraum und eine Abschlusswahrscheinlichkeit von 10, 25, 50, 75 oder 100 % (oder keine Angabe) wählen.</div>';
    } elseif ($offerFormError === 'sales_potential_unavailable') {
        echo '<div class="uk-alert-danger" uk-alert>Die Umsatzplanung ist noch nicht verfügbar. Bitte die Administration informieren.</div>';
    } elseif ($offerFormError === 'customer_required') {
        echo '<div class="uk-alert-danger" uk-alert>Bitte ein Unternehmen über die Livesuche auswählen.</div>';
    } elseif ($offerFormError === 'customer_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Das ausgewählte Unternehmen wurde nicht gefunden. Bitte erneut suchen.</div>';
    } elseif ($offerFormError === 'contact_required') {
        echo '<div class="uk-alert-danger" uk-alert>Bitte mindestens einen Ansprechpartner über die Livesuche auswählen.</div>';
    } elseif ($offerFormError === 'contact_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Der ausgewählte Ansprechpartner gehört nicht zum Unternehmen. Bitte erneut auswählen.</div>';
    } elseif ($offerFormError === 'address_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Die ausgewählte Niederlassung gehört nicht zum Unternehmen. Bitte erneut auswählen.</div>';
    } elseif ($offerFormError === 'owner_invalid') {
        echo '<div class="uk-alert-danger" uk-alert>Der ausgewählte Besitzer ist nicht verfügbar. Bitte einen aktiven Benutzer des Mandanten auswählen.</div>';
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
    $tenantFormHtml='';foreach(($tenantFormFields??[]) as $field=>$value)$tenantFormHtml.='<input type="hidden" name="'.e($field).'" value="'.e($value).'">';
    echo '<form method="post" class="wc-stack wc-stack--vertical" id="offer-form" data-offer-id="'.(int)$id.'" data-customer-search-url="/system/offers/customer-search" data-contact-search-url="/system/offers/contact-search" data-address-search-url="/system/offers/address-search">'.csrf_field().$tenantFormHtml.'<input type="hidden" name="return_to" value="'.e($offerReturnTo).'"><input type="hidden" name="customer_contacts_present" value="1">'.($offerMailMessageId!==''?'<input type="hidden" name="mail_message_id" value="'.e($offerMailMessageId).'"><input type="hidden" name="mail_connection_id" value="'.$offerMailConnectionId.'"><input type="hidden" name="mail_mailbox_id" value="'.$offerMailMailboxId.'"><input type="hidden" name="mail_folder_id" value="'.e($offerMailFolderId).'"><input type="hidden" name="mail_subject" value="'.e($offerMailSubject).'">':'');
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Angebot</h2><p class="w-card-subtitle">Kunde, Ansprechpartner, Gültigkeit und Notizen sind die Basis des Angebotsdokuments.</p></div><div class="w-actions"><button class="uk-button uk-button-default" type="submit" name="save_action" value="save"><span uk-icon="check"></span> Speichern</button><button class="uk-button w-primary" type="submit" name="save_action" value="save_close"><span uk-icon="check"></span> Speichern &amp; schließen</button><a class="uk-button uk-button-default" href="'.e($offerReturnTo).'">Abbrechen</a></div></div>';

    // Nutzerauftrag 26.11.2026: Abschnitte Angebotsdaten → Umsatzplanung → Unternehmen → Interne Ansprechpartner → Notizen →
    // PDF-Darstellungen → KI-Auswertung (alle Mandanten), einheitlich als globale Section.
    // Globale Section (_docs/grafik-und-designregeln.md „Sections“): wc-section / __header / __heading / __body, Icon und kurze Erklärung.
    $offerSectionOpen=static fn(string $title,string $icon,string $subtitle='',string $asideHtml='',string $attributes=''):string=>'<section class="wc-section"'.$attributes.'><header class="wc-section__header uk-flex-wrap"><span class="wc-section__icon" uk-icon="'.e($icon).'" aria-hidden="true"></span><div class="wc-section__heading uk-flex-1"><h3 class="wc-section__title">'.e($title).'</h3>'.($subtitle!==''?'<p class="wc-section__subtitle">'.e($subtitle).'</p>':'').'</div>'.($asideHtml!==''?'<div class="uk-width-1-1 uk-width-auto@s">'.$asideHtml.'</div>':'').'</header><div class="wc-section__body">';
    $offerSectionClose='</div></section>';
    echo $offerSectionOpen('Angebotsdaten','file-text');
    // Fixed tenant assignment (09.11.2026): with exactly one permitted company (already set on the offer) the choice is omitted.
    $fixedOfferCompany=count($offerCompanies)===1&&(int)($offer['offer_company_id']??0)===(int)$offerCompanies[0]['id']?$offerCompanies[0]:null;
    if($fixedOfferCompany){
        if(!$id&&empty($tenantId))$offer['offer_number']=(string)($fixedOfferCompany['number_preview']??$offer['offer_number']);
        echo '<input type="hidden" name="offer_company_id" value="'.(int)$fixedOfferCompany['id'].'">';
    } else {
    echo '<div class="wc-field w-offer-company-field uk-margin-bottom">';
    echo '<label for="offer-company-select">Anbietendes Unternehmen <span aria-hidden="true">*</span></label><select class="uk-select uk-form-large" name="offer_company_id" id="offer-company-select" required><option value="">Bitte wählen</option>';
    foreach($offerCompanies as $company) {
        $scopeLabel=(string)($company['service_scope']??'all')==='intermodal'?' · Intermodal':' · Standardbereiche';
        echo '<option value="'.(int)$company['id'].'" data-prefix="'.e((string)$company['number_prefix']).'" data-preview="'.e((string)$company['number_preview']).'"'.(!empty($validityRevocationEnabled)?' data-validity-revocable="'.(!empty($company['validity_revocable_enabled'])?'1':'0').'" data-validity-revocable-default="'.(!empty($company['validity_revocable_default'])?'1':'0').'"':'').selected((int)($offer['offer_company_id']??0),(int)$company['id']).'>'.e((string)$company['name'].$scopeLabel).'</option>';
    }
    echo '</select><div class="w-small w-muted uk-margin-small-top">Steuert Angebotsnummer, Briefpapier, Absenderdaten und die zulässigen Leistungen. '.($id>0?'Die Gesellschaft kann korrigiert werden. Vorhandene Leistungen werden vor dem Speichern auf Kompatibilität geprüft.':(!empty($tenantFormFields) ? 'Wählen Sie das anbietende Unternehmen Ihres Mandanten.' : 'Die Vorauswahl folgt Ihrer hinterlegten Abteilung: Intermodal verwendet WeCombi, alle anderen Abteilungen Wenzel Logistics.')).'</div></div>';
    }
    echo '<div class="wc-stack wc-stack--vertical"><div class="wc-form-grid uk-flex-top"><div class="wc-form-grid">';
    // Nutzerauftrag 26.11.2026: Angebotsnummer nicht bearbeitbar → Wertanzeige wc-field__value (Designregeln „Formulare“), alle Mandanten.
    echo '<div class="wc-field'.(($id > 0 && current_user_is_superadmin() && !empty($ownerUsers)) ? '' : ' wc-form-grid__full').'"><label for="offer-number-preview">Angebotsnummer</label><div><output class="wc-field__value" id="offer-number-preview" aria-live="polite">'.e($offer['offer_number']).'</output><input type="hidden" name="offer_number_display" value="'.e($offer['offer_number']).'"></div><div class="w-small w-muted uk-margin-small-top">'.(!empty($tenantId)?'Nummernkreis des gewählten Mandanten.':'Gemeinsame laufende Nummer; nur das Firmenpräfix unterscheidet sich.').'</div></div>';
    if(empty($tenantId))echo '<script>(function(){var company=document.getElementById("offer-company-select"),preview=document.getElementById("offer-number-preview");if(!company||!preview)return;var originalNumber='.json_encode((string)$offer['offer_number']).',initial=company.options[company.selectedIndex],originalPrefix=initial?String(initial.dataset.prefix||""):"",editing='.($id?'true':'false').';function sync(){var option=company.options[company.selectedIndex];if(!option)return;if(!editing){if(option.dataset.preview)preview.value=option.dataset.preview;return;}var prefix=String(option.dataset.prefix||"");if(originalPrefix&&originalNumber.toUpperCase().indexOf(originalPrefix.toUpperCase())===0)preview.value=prefix+originalNumber.slice(originalPrefix.length);else preview.value=originalNumber.replace(/^[A-Za-z]+/,prefix);}company.addEventListener("change",sync);sync();})();</script>';
    if ($id > 0 && current_user_is_superadmin() && !empty($ownerUsers)) {
        echo '<div class="wc-field"><label>Besitzer</label><select class="uk-select" name="owner_user_id" required><option value=""'.selected((int)($offer['created_by'] ?? 0),0).'>Bitte wählen</option>';
        foreach (\App\Services\PersonNameService::forList($ownerUsers) as $ownerUser) {
            $ownerName = trim((string)($ownerUser['name'] ?? ''));
            $ownerEmail = trim((string)($ownerUser['email'] ?? ''));
            $ownerStatus = trim((string)($ownerUser['status'] ?? ''));
            $ownerLabel = $ownerName !== '' ? $ownerName : ($ownerEmail !== '' ? $ownerEmail : 'Benutzer #'.(int)$ownerUser['id']);
            if ($ownerStatus !== '' && $ownerStatus !== 'active') $ownerLabel .= ' · inaktiv';
            echo '<option value="'.(int)$ownerUser['id'].'"'.selected((int)($offer['created_by'] ?? 0),(int)$ownerUser['id']).'>'.e($ownerLabel).'</option>';
        }
        echo '</select><div class="w-small w-muted uk-margin-small-top">Nur Superadmins können den Datensatzinhaber ändern.'.(!empty($ownerTenantName)?' Auswählbar sind aktive Benutzer des Mandanten '.e((string)$ownerTenantName).'.':'').'</div></div>';
    }
    // Nutzerauftrag 26.11.2026: Statusauswahl im Formular ausgeblendet (Neuanlage = Entwurf, Bearbeiten = aktueller Status bleibt; alle Mandanten).
    // Statuswechsel erfolgt über die Angebotsseite. Der Wert wird weiter gesendet, damit das Speichern den Status nicht zurücksetzt.
    echo '<input type="hidden" name="status" value="'.e((string)$offerFormStatusKey).'">';
    // Nutzerauftrag 26.11.2026: Feld „Währung“ ausgeblendet (alle Mandanten). Preise in Bausteinen/PDF/Portal/Mails verwenden fest €/EUR;
    // der gespeicherte Wert wird unverändert mitgesendet, neue Angebote erhalten weiter die Standardwährung aus den Einstellungen.
    echo '<input type="hidden" name="currency" value="'.e((string)$offer['currency']).'">';
    // Nutzerauftrag 26.11.2026: Angebotsdatum rechts auf Höhe der Angebotsnummer (eigener innerer Rasterblock wie die Nummer).
    echo '</div><div class="wc-form-grid"><div class="wc-field wc-form-grid__full"><label for="offer-date">Angebotsdatum</label><input class="uk-input" type="date" id="offer-date" name="offer_date" value="'.e($offer['offer_date']).'"></div></div></div><div class="wc-form-grid"><div class="wc-field"><label>Titel</label><input class="uk-input" name="title" value="'.e(\App\Views\TextDisplay::decode((string)$offer['title'])).'" required></div>';
    echo '<div class="wc-field"><label>Projektname</label><input class="uk-input" name="project_name" value="'.e(\App\Views\TextDisplay::decode((string)$offer['project_name'])).'"></div>';
    if (!empty($validFromEnabled)) {
        echo '</div><div class="wc-form-grid"><div class="wc-field"><label>Gültig von</label><input class="uk-input" type="date" name="valid_from" value="'.e((string)($offer['valid_from']??'')).'"><input type="hidden" name="valid_from_previous" value="'.e((string)($offer['valid_from_previous']??$offer['valid_from']??'')).'"></div>';
    }
    $validityRevocationHtml='';
    if (!empty($validityRevocationEnabled)) {
        // Widerrufsvorbehalt innerhalb der Gültigkeit; sichtbar nur bei freigeschaltetem anbietendem Unternehmen oder bereits gesetztem Vorbehalt.
        $revocationCompany=null;foreach($offerCompanies as $company)if((int)$company['id']===(int)($offer['offer_company_id']??0))$revocationCompany=$company;
        $revocationSettings=\App\Services\OfferValidityRevocation::companySettings($revocationCompany);
        $revocationStored=!empty($offer['valid_until_revocable']);
        $revocationChecked=array_key_exists('valid_until_revocable',$offer)?$revocationStored:(!$id&&$revocationSettings['enabled']&&$revocationSettings['default']);
        $revocationVisible=$revocationSettings['enabled']||$revocationStored;
        $validityRevocationHtml='<div id="offer-validity-revocable"'.($revocationVisible?'':' hidden').' data-stored="'.($revocationStored?'1':'0').'"><input type="hidden" name="valid_until_revocable_present" value="1"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="valid_until_revocable" id="offer-validity-revocable-check" value="1"'.($revocationChecked&&$revocationVisible?' checked':'').'><span class="wc-check__text">bis auf Widerruf<small>Widerrufsvorbehalt innerhalb der Gültigkeit; Ausgabe im PDF der Jahresofferte.</small></span></label></div>';
    }
    echo '<div class="wc-field"><label>Gültig bis</label><input class="uk-input" type="date" name="valid_until" value="'.e($offer['valid_until']).'">'.$validityRevocationHtml.'</div>';
    if(!empty($validityRevocationEnabled))echo '<script>(function(){var company=document.getElementById("offer-company-select"),box=document.getElementById("offer-validity-revocable"),check=document.getElementById("offer-validity-revocable-check");if(!company||!box||!check)return;var stored=box.getAttribute("data-stored")==="1",isNew='.($id?'false':'true').';company.addEventListener("change",function(){var option=company.options[company.selectedIndex],enabled=!!option&&option.getAttribute("data-validity-revocable")==="1";box.hidden=!(enabled||stored);if(box.hidden){check.checked=false;return;}if(isNew)check.checked=enabled&&option.getAttribute("data-validity-revocable-default")==="1";});})();</script>';
    echo '</div><div class="wc-form-grid">';
    if (isset($mailOfferTemplateName)) {
        echo '<div class="wc-field wc-form-grid__third"><label>Angebotsvorlage</label><div class="uk-input" style="height:auto;padding:8px">'.e($mailOfferTemplateName).'</div><p class="w-small w-muted">Vollständiger Bausteinsatz. Zum Ändern zurück zur Mailprüfung.</p></div>';
    } elseif (isset($creationTemplateChoices)) {
        require __DIR__.'/creation-template-field.php';
    } else {
        echo '<div class="wc-field wc-form-grid__third"><label>Vorlage</label><select class="uk-select" name="template_id"><option value="">Keine Vorlage</option>';
        foreach($templates as $t) echo '<option value="'.(int)$t['id'].'"'.selected($offer['template_id'],$t['id']).'>'.e($t['name']).'</option>';
        echo '</select></div>';
    }
    // Nutzerauftrag 26.11.2026: „Reminder Kunde nach Tagen“ ausgeblendet; gespeicherter Wert bzw. Standard aus den Maileinstellungen bleibt unverändert wirksam.
    echo '<input type="hidden" name="customer_reminder_days" value="'.e((string)($offer['customer_reminder_days'] ?? $customerReminderDefaultDays)).'">';
    echo '<div class="wc-field wc-form-grid__wide"><label>Reminder Kundenbetreuer nach Tagen</label><input class="uk-input" type="number" min="0" max="365" name="sales_reminder_days" value="'.e((string)($offer['sales_reminder_days'] ?? $salesReminderDefaultDays)).'"><div class="w-small w-muted">0 deaktiviert. Standard kommt aus Maileinstellungen und kann je Angebot überschrieben werden.</div></div>';
    echo '</div></div></div></section>';

    require __DIR__.'/sales-potential-fields.php';

    echo $offerSectionOpen('Unternehmen','users','Unternehmen über die Livesuche auswählen. Danach werden ausschließlich die zugehörigen Ansprechpartner angeboten.',\App\Admin\Ui::badge('Live verbunden','success')).'<div class="w-offer-live-grid">';
    echo '<div class="w-offer-live-field" id="offerCustomerPicker"><div class="w-offer-live-label"><label for="offer-customer-search">Unternehmen <span aria-hidden="true">*</span></label><span><span uk-icon="search"></span> Livesuche</span></div><div class="w-offer-search-control"><span class="w-offer-search-control__icon" uk-icon="search"></span><input class="uk-input" type="search" id="offer-customer-search" autocomplete="off" placeholder="Firmenname, Kundennummer oder Ort …" aria-autocomplete="list" aria-controls="offer-customer-results" aria-required="true"><button class="w-offer-search-clear" type="button" id="offer-customer-clear" aria-label="Unternehmen entfernen"><span uk-icon="close"></span></button></div><div class="w-offer-live-results" id="offer-customer-results" role="listbox"></div><div class="w-offer-selected-value" id="offer-customer-selected" aria-live="polite"></div><select class="w-offer-hidden-select" name="customer_id" id="offer-customer-select" aria-hidden="true" tabindex="-1"><option value="">Bitte wählen</option>';
    // Adresspool Paket 4a (P4-2): Kennzeichen „Prüfung erforderlich“ im vorhandenen Warnfeld der Auswahlkarte; Feldfehler beim Speichern.
    $offerCustomerReview = !$id ? (new \App\Services\CustomerSourceReview(\App\Core\Database::pdo()))->blocked(array_map(static fn(array $row): int => (int)$row['id'], $customers)) : [];
    foreach($customers as $c) {
        $customerInternalNote = trim(editorjs_plain_text((string)($c['internal_note'] ?? '')));
        $customerLocation = trim((string)($c['zip'] ?? '').' '.(string)($c['city'] ?? ''));
        echo '<option value="'.(int)$c['id'].'" data-customer-name="'.e((string)$c['name']).'" data-customer-number="'.e((string)($c['main_customer_number'] ?? '')).'" data-customer-city="'.e((string)($c['city'] ?? '')).'" data-customer-location="'.e($customerLocation).'" data-internal-note="'.e($customerInternalNote).'" data-default-processor-contact-id="'.(int)($c['default_processor_contact_id'] ?? 0).'" data-default-sales-contact-id="'.(int)($c['default_sales_contact_id'] ?? 0).'"'.(isset($offerCustomerReview[(int)$c['id']]) ? ' data-address-quality-warning="'.e(\App\Services\CustomerSourceReview::searchWarning($offerCustomerReview[(int)$c['id']])).'"' : '').selected($offer['customer_id'],$c['id']).'>'.e($c['name'].((string)($c['main_customer_number'] ?? '') !== '' ? ' · '.$c['main_customer_number'] : '')).'</option>';
    }
    $offerCustomerError = !empty($offerFormMessage) && str_starts_with((string)$offerFormMessage, \App\Services\CustomerSourceReview::OFFER_MESSAGE_PREFIX);
    echo '</select>'.($offerCustomerError ? '<div class="wc-field__error uk-margin-small-top" role="alert" id="offerCustomerError">'.e((string)$offerFormMessage).((int)($offer['customer_id'] ?? 0) > 0 ? ' <a href="/system/customers/show?id='.(int)$offer['customer_id'].'">Unternehmensseite öffnen</a>' : '').'</div>' : '').'<div id="customer-internal-note-inline" class="w-customer-note-inline"><strong>Interne Kundennotiz</strong><span id="customer-internal-note-inline-text"></span></div>'.(!$id?'<div id="offer-load-securing-preview" class="w-offer-load-securing-preview" aria-live="polite"><div class="w-offer-load-securing-preview__head"><span uk-icon="image"></span><span>Ladungssicherungsanforderungen des Unternehmens</span></div><div id="offer-load-securing-preview-text" class="w-offer-load-securing-preview__text"></div><div id="offer-load-securing-preview-images" class="w-offer-load-securing-preview__images"></div></div>':'').'</div>';
    $offerContactOptional = !empty($offerContactOptional);
    // Nutzerauftrag 09.11.2026: "Kein Ansprechpartner" nur bei aktiver Mandanteneinstellung; Postback behält die Auswahl.
    $offerContactNone = $offerContactOptional && ((($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') ? (($_POST['customer_contact_none'] ?? '') === '1') : ((int)$id > 0 && (int)($offer['customer_contact_id'] ?? 0) <= 0));
    echo '<div class="w-offer-live-field" id="offerContactPicker"><div class="w-offer-live-label"><label for="offer-contact-search">Ansprechpartner<span id="offer-contact-required-mark"> *</span></label><span><span uk-icon="user"></span> Livesuche</span></div><div class="w-offer-search-control"><span class="w-offer-search-control__icon" uk-icon="user"></span><input class="uk-input" type="search" id="offer-contact-search" aria-required="true" autocomplete="off" placeholder="Name, Funktion, E-Mail oder Telefon …" aria-autocomplete="list" aria-controls="offer-contact-results"><button class="w-offer-search-clear" type="button" id="offer-contact-clear" aria-label="Ansprechpartner entfernen"><span uk-icon="close"></span></button></div><div class="w-offer-live-results" id="offer-contact-results" role="listbox"></div><div class="w-offer-selected-value" id="offer-contact-selected" aria-live="polite"></div><select class="w-offer-hidden-select" name="customer_contact_id" id="offer-contact-select" aria-hidden="true" tabindex="-1"><option value="">Kein Ansprechpartner ausgewählt</option>';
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
    echo '</select><div class="w-offer-contact-help" id="offer-contact-help"><span uk-icon="info"></span><span>Mindestens einen Kontakt auswählen. Der erste Kontakt ist der Hauptansprechpartner; weitere werden persönlich angesprochen und beim Versand als CC vorgeschlagen.</span></div>'.($offerContactOptional ? '<div class="uk-margin-small-top"><label><input class="uk-checkbox" type="checkbox" id="offer-contact-none" name="customer_contact_none" value="1"'.checked($offerContactNone).'> Kein Ansprechpartner</label></div>' : '').'</div>';
    if ($hasCustomerAddress) {
        echo '<div class="w-offer-live-field" id="offerAddressPicker"><div class="w-offer-live-label"><label for="offer-address-select">Empfängeradresse</label><span><span uk-icon="location"></span> Niederlassung</span></div><select class="uk-select" name="customer_address_id" id="offer-address-select"><option value="0" data-loading-schedule="'.e((string)($addressScheduleHints[0] ?? '')).'">Hauptadresse des Unternehmens</option>';
        foreach ($branchAddresses as $branch) {
            $label = trim((string)($branch['label'] ?: $branch['name'] ?: ('Niederlassung #'.(int)$branch['id'])));
            $place = trim((string)($branch['street'] ?? '').', '.trim((string)($branch['zip'] ?? '').' '.(string)($branch['city'] ?? '')), ' ,');
            echo '<option data-loading-schedule="'.e((string)($addressScheduleHints[(int)$branch['id']] ?? '')).'" value="'.(int)$branch['id'].'"'.selected((int)($offer['customer_address_id'] ?? 0),(int)$branch['id']).'>'.e($label.($place!==''?' · '.$place:'')).'</option>';
        }
        echo '</select><div class="w-offer-contact-help"><span uk-icon="info"></span><span>Die gewählte Adresse erscheint als Empfängeranschrift im Angebot und PDF.</span></div><div id="offer-address-schedule-hint" class="uk-alert-primary uk-margin-small-top" role="status" aria-live="polite" hidden><strong>Lade- &amp; Entladezeiten der gewählten Adresse</strong><div data-loading-schedule-text style="white-space:pre-line"></div></div></div>';
    }
    echo '</div><div class="w-offer-party-actions">'.(!$id ? '<a class="uk-button w-primary uk-button-small" href="/system/leads/mail-inbox?target=offer"><span uk-icon="mail"></span> Kundenmail aus Posteingang</a>' : '').''.(\App\Http\TenantAreaBoundary::opens('/system/offers/customer-contact/create') && \App\Tenancy\LegacyOfferTenantGate::customerContactAllowed() ? '<a class="uk-button uk-button-default uk-button-small" id="offer-new-contact-button" href="/system/offers/customer-contact/create?customer_id='.(int)($offer['customer_id'] ?? 0).'" target="_blank" rel="noopener"><span uk-icon="plus"></span> Neuen Ansprechpartner anlegen</a>' : '<button class="uk-button uk-button-default uk-button-small" type="button" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> Neuen Ansprechpartner anlegen</button>').'<a class="uk-button uk-button-text uk-button-small" id="offer-open-customer-button" href="/system/customers" target="_blank" rel="noopener"><span uk-icon="database"></span> Kundenstamm öffnen</a></div></div></section>';

    require __DIR__.'/contact/internal-choices.php';

    echo $offerSectionOpen('Notizen','comment').'<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label for="offer-customer-note">Kundennotiz</label><textarea class="uk-textarea" rows="5" id="offer-customer-note" name="customer_note" aria-describedby="offer-customer-note-hint">'.e($offer['customer_note']).'</textarea><div class="w-small w-muted uk-margin-small-top" id="offer-customer-note-hint">Kunde kann im Portal diese Info sehen.</div></div>';
    echo '<div class="uk-width-1-2@m"><label for="offer-internal-note">Interne Notiz</label><textarea class="uk-textarea" rows="5" id="offer-internal-note" name="internal_note" aria-describedby="offer-internal-note-hint">'.e(\App\Services\MailOfferNoteService::normalize((string)$offer['internal_note'])).'</textarea><div class="w-small w-muted uk-margin-small-top" id="offer-internal-note-hint">Kann Kunde nicht sehen.</div></div>';
    $loadSecuringMode = (string)($offer['load_securing_mode'] ?? 'customer');
    echo '<div class="uk-width-1-1"><hr><h3 class="w-section-title">Ladungssicherung</h3><div class="w-small w-muted uk-margin-small-bottom">Unternehmensstandard übernehmen, für dieses Angebot abweichend definieren oder deaktivieren.</div></div>';
    echo '<div class="uk-width-1-2@m"><label>Vorgabe</label><select class="uk-select" name="load_securing_mode" id="offerLoadSecuringMode"><option value="customer"'.selected($loadSecuringMode,'customer').'>Unternehmensstandard übernehmen</option><option value="custom"'.selected($loadSecuringMode,'custom').'>Abweichend für dieses Angebot</option><option value="none"'.selected($loadSecuringMode,'none').'>Keine Ladungssicherungsanforderung</option></select></div>';
    echo '<div class="uk-width-1-2@m"><label>Darstellung</label><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="show_load_securing" value="1"'.checked(!empty($offer['show_load_securing'])).'> Im Angebots-PDF darstellen</label><div class="w-small w-muted uk-margin-small-top">Die Unternehmensbilder werden als Galerie ergänzt.</div></div>';
    echo '<div class="uk-width-1-1" id="offerLoadSecuringCustom"><label>Abweichende Anforderungen</label><textarea class="uk-textarea" data-editorjs="off" rows="6" name="load_securing_requirements" placeholder="Nur ausfüllen, wenn „Abweichend“ gewählt ist">'.e((string)($offer['load_securing_requirements'] ?? '')).'</textarea></div>';
    echo '<script>(function(){var mode=document.getElementById("offerLoadSecuringMode"),box=document.getElementById("offerLoadSecuringCustom");function sync(){if(box){box.hidden=!mode||mode.value!=="custom";}}if(mode){mode.addEventListener("change",sync);}sync();})();</script>';
    // Nutzerauftrag 10.11.2026: Zahlungsbedingungen je Angebot übersteuern (Platzierung wie Ladungssicherung, freigegeben).
    if (!empty($offerPaymentOverrideEnabled)) require __DIR__.'/payment-terms-field.php';
    echo '</div>'.$offerSectionClose;

    echo (new \App\Views\ViewRenderer())->render('offers/contact/pdf-controls', ['contactPdfRoles'=>$contactPdfRoles ?? [],'contactPdfWarehouse'=>isset($wenzelOfferContactRoles['warehouse']),'sectionOpenHtml'=>$offerSectionOpen('PDF-Darstellungen','print'),'sectionCloseHtml'=>$offerSectionClose,'contactFunctionPdf'=>$contactFunctionPdf ?? \App\Services\OfferContactFunctionPdfService::DEFAULTS]);

    require __DIR__.'/ai-note-field.php';

    echo '<div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Angebot speichern</button></div></form>';

    echo '<div id="customer-internal-note-modal" uk-modal><div class="uk-modal-dialog uk-modal-body uk-border-rounded w-customer-note-modal"><button class="uk-modal-close-default" type="button" uk-close></button><div class="w-note-modal-head"><span class="w-note-modal-icon" uk-icon="warning"></span><div><h2 class="uk-modal-title">Interne Kundennotiz</h2></div></div><div class="w-note-modal-customer" id="customer-note-modal-customer"></div><div class="w-note-modal-text" id="customer-note-modal-text"></div><div class="uk-margin-top uk-text-right"><button class="uk-button w-primary uk-modal-close" type="button" data-ack-offer-internal-note>Verstanden</button></div></div></div>';

    echo '<script>
(function(){
  const customer = document.getElementById("offer-customer-select");
  const contact = document.getElementById("offer-contact-select");
  const processorSelect = document.getElementById("wenzel-processor-contact-select");
  const salesSelect = document.getElementById("wenzel-sales-contact-select");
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
    fetch("/system/offers/customer-internal-note?customer_id=" + encodeURIComponent(opt.value), {credentials:"same-origin", headers:{"Accept":"application/json"}})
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

    echo '<script src="/assets/admin/offer-create-livesearch.js?v='.substr((string)hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/offer-create-livesearch.js'), 0, 12).'" defer></script>';


page_end();
