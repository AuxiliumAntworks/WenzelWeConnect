<?php declare(strict_types=1);
    if (!$canManageSales) {
        echo '<p class="w-small w-muted">Der Kunden-Kundenbetreuer wird automatisch übernommen. Änderungen dürfen nur berechtigte Benutzer durchführen.</p>';
    }
    echo '<input type="hidden" name="wenzel_contacts_present" value="1"><section class="wc-section w-offer-internal-contacts"><header class="wc-section__header uk-flex-wrap"><span class="wc-section__icon" uk-icon="user" aria-hidden="true"></span><div class="wc-section__heading uk-flex-1"><h3 class="wc-section__title">Interne Ansprechpartner</h3><p class="wc-section__subtitle">Die Zuordnung und der PDF-Andruck werden hier für das gesamte Angebot festgelegt.</p></div><div class="uk-width-1-1 uk-width-auto@s"><a class="uk-button uk-button-default uk-button-small" href="/system/settings/contacts" target="_blank" rel="noopener"><span uk-icon="settings"></span> Ansprechpartner-Einstellungen</a></div></header><div class="wc-section__body">';
    $contactAssetRoot = dirname(__DIR__, 4).'/public/assets/admin/';
    $contactStyleVersion = is_file($contactAssetRoot.'offer-contact-selection.css') ? substr(hash_file('sha256', $contactAssetRoot.'offer-contact-selection.css'), 0, 12) : '1';
    $contactScriptVersion = is_file($contactAssetRoot.'offer-contact-departments.js') ? substr(hash_file('sha256', $contactAssetRoot.'offer-contact-departments.js'), 0, 12) : '1';
    echo '<link rel="stylesheet" href="/assets/admin/offer-contact-selection.css?v='.e($contactStyleVersion).'">';
    echo '<style>.w-offer-contact-choice{display:flex;gap:8px;align-items:flex-start;border:1px solid #edf0f4;border-radius:8px;padding:8px;background:#fafbfc}.w-offer-contact-choice input{margin-top:3px}.w-offer-contact-choice strong,.w-offer-contact-choice small{display:block}.w-offer-contact-choice small{color:#64748b}.w-offer-derived-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-top:12px}.w-offer-derived-card{border:1px solid #cfe5aa;border-radius:10px;background:#f7fbef;padding:12px}.w-offer-derived-card h4{margin:0 0 7px}.w-offer-derived-list{display:grid;gap:5px}.w-offer-derived-item{border:1px solid #dceac6;border-radius:7px;background:#fff;padding:7px 9px}.w-offer-derived-empty{color:#64748b;font-size:.85rem}@media(max-width:900px){.w-offer-derived-grid{grid-template-columns:1fr}}</style><div class="wc-form-grid uk-margin-top" data-offer-contact-grid>';
    foreach ($wenzelOfferContactRoles as $roleKey => $roleConfig) {
        $selectedIds = array_map('intval', (array)($assignedWenzelContacts[$roleKey] ?? []));
        $roleLabel = (string)$roleConfig['label'].(!empty($roleConfig['required']) ? ' *' : '');
        $roleLocked = $roleKey === 'sales' && !$canManageSales;
        // Nutzerauftrag 26.11.2026: alle Rollen zweispaltig (Disponenten | Lagerverwaltung), alle Mandanten.
        echo '<section class="wc-field" data-offer-contact-group aria-labelledby="offer-role-'.e($roleKey).'">';
        echo '<h4 class="wc-field__label uk-margin-remove" id="offer-role-'.e($roleKey).'">'.e($roleLabel).'</h4>';
        echo '<div data-offer-contact-picker hidden><input class="uk-input" type="search" data-offer-contact-search aria-label="'.e((string)$roleConfig['label'].' suchen').'"'.($roleLocked ? ' disabled' : '').'><input type="hidden" data-offer-contact-value data-company-picker-hint=""'.($roleLocked ? ' disabled' : '').'></div>';
        echo '<div class="wc-stack wc-stack--vertical" data-offer-contact-choices>';
        foreach (\App\Services\PersonNameService::sorted((array)($roleConfig['contacts'] ?? [])) as $internalContact) {
            $contactId = (int)($internalContact['id'] ?? 0);
            if ($contactId <= 0) { continue; }
            $contactName = \App\Services\PersonNameService::admin($internalContact) ?: (string)($internalContact['name'] ?? 'Kontakt');
            $meta = array_values(array_filter([trim((string)($internalContact['department_name'] ?? '')), trim((string)($internalContact['area_name'] ?? '')), trim((string)($internalContact['email'] ?? ''))], static fn(string $value): bool => $value !== ''));
            if (!empty($offerContactDepartments['options'][$roleKey][$contactId]) && $meta) $meta[0] = 'Hauptabteilung: '.$meta[0];
            $hasContactDepartment = !empty($offerContactDepartments['options'][$roleKey][$contactId]);
            echo '<div class="'.($hasContactDepartment ? 'wc-form-grid' : 'wc-field').'" data-offer-contact-choice data-search="'.e(mb_strtolower(implode(' ',array_map(static fn($value): string => is_scalar($value)?(string)$value:'',array_intersect_key($internalContact,array_flip(['name','first_name','last_name','email','email_secondary','phone','mobile','department_name'])))))).'">';
            echo '<div><div class="wc-company-picker__selected"><input class="uk-checkbox" type="checkbox" aria-label="'.e($contactName).'" name="wenzel_contacts['.e($roleKey).'][]" value="'.$contactId.'" data-offer-contact-role="'.e($roleKey).'"'.(in_array($contactId,$selectedIds,true)?' checked':'').($roleKey==='dispatcher'?' data-offer-dispatcher':'').($roleLocked?' disabled':'').'><span class="wc-company-picker__mark" data-offer-contact-mark aria-hidden="true" hidden></span><span class="wc-company-picker__copy"><strong data-offer-contact-name>'.e($contactName).'</strong><span data-offer-contact-meta>'.e(implode(' · ',$meta)).'</span></span><button class="wc-button wc-button--neutral wc-button--icon" type="button" data-offer-contact-remove aria-label="'.e($contactName.' entfernen').'" title="'.e($contactName.' entfernen').'" hidden'.($roleLocked?' disabled':'').'><span uk-icon="close" aria-hidden="true"></span></button></div></div>';
            if ($hasContactDepartment) {
                echo '<div><div class="wc-field" data-offer-contact-department>';
                require __DIR__.'/department-choice.php';
                echo '</div></div>';
            }
            echo '</div>';
        }
        echo '<p class="w-small w-muted uk-margin-remove" data-offer-contact-empty hidden>Keine Ansprechpartner ausgewählt.</p>';
        if (empty($roleConfig['contacts'])) { echo '<div class="w-offer-derived-empty">Keine aktiven Kontakte für diese Rolle gepflegt.</div>'; }
        if (!empty($roleConfig['multiple'])) { echo '<div class="w-small w-muted">Mehrfachauswahl möglich</div>'; }
        // Nutzerauftrag 26.11.2026: Button „Änderung anfordern“ im Angebot entfernt (alle Mandanten).
        echo '</div></section>';
    }
    echo '</div><div class="w-offer-derived-grid"><section class="w-offer-derived-card"><h4>Bereichsleitung <span class="uk-label">automatisch</span></h4><div class="w-offer-derived-list" data-derived-area-leads>';
    foreach ($derivedAreaLeadContexts as $leadContext) { $areas=array_values(array_filter(array_map(static fn(array $area): string=>trim((string)($area['name']??'')),(array)($leadContext['areas']??[])))); echo '<div class="w-offer-derived-item">'.e(trim((string)($leadContext['name']??'Bereichsleitung')).($areas?' · '.implode(', ',$areas):'')).'</div>'; }
    if (!$derivedAreaLeadContexts) { echo '<div class="w-offer-derived-empty">Wird aus den gewählten Disponenten und deren Bereichen ermittelt.</div>'; }
    echo '</div></section><section class="w-offer-derived-card"><h4>Auftragsmail <span class="uk-label" data-order-mail-automatic'.(!empty($dailyOrderMail['visible']) && !empty($dailyOrderMail['checked'])?' hidden':'').'>automatisch</span></h4>';
    require __DIR__.'/daily-order-mail.php';
    echo (($orderMailPdfEnabled ?? true) ? '<input type="hidden" name="offer_order_mail_pdf_present" value="1">' : '').'<div class="w-offer-derived-list" data-derived-order-mails'.(!empty($dailyOrderMail['visible']) && !empty($dailyOrderMail['checked'])?' hidden':'').'>';
    foreach ($derivedOrderMailContexts as $mailContext) {
        $mailEmail = strtolower(trim((string)($mailContext['email'] ?? '')));
        $mailLabel = trim((string)($mailContext['department_name'] ?? 'Abteilung')).' · '.trim((string)($mailContext['email'] ?? ''));
        echo '<input type="hidden" name="offer_order_mail_pdf_seen[]" value="'.e($mailEmail).'"><label class="w-offer-derived-item wc-check"><input class="uk-checkbox" type="checkbox" name="offer_order_mail_pdf[]" value="'.e($mailEmail).'" aria-label="'.e($mailLabel.' im PDF anzeigen').'"'.(!in_array($mailEmail,$hiddenOrderMails??[],true)?' checked':'').'><span class="uk-width-expand uk-text-break uk-text-normal">'.e($mailLabel).'</span><span class="w-small uk-flex-none uk-text-nowrap">PDF</span></label>';
    }
    if (!$derivedOrderMailContexts) { echo '<div class="w-offer-derived-empty">Wird aus den Abteilungen der gewählten Disponenten ermittelt.</div>'; }
    echo '</div>';
    if (($orderMailPdfEnabled ?? true) && !empty($salesOrderMailChoices)) {
        echo '<input type="hidden" name="offer_sales_order_mail_present" value="1"><div class="w-offer-derived-list" data-sales-order-mails'.(!empty($dailyOrderMail['visible'])?' hidden':'').'>';
        foreach ($salesOrderMailChoices as $salesMail) {
            $mailId=(int)$salesMail['id']; $mailEmail=(string)$salesMail['email'];
            $mailLabel=(string)$salesMail['department_name'].' · '.$mailEmail;
            echo '<input type="hidden" name="offer_sales_order_mail_seen['.$mailId.']" value="'.e($mailEmail).'"><label class="w-offer-derived-item wc-check"><input class="uk-checkbox" type="checkbox" name="offer_sales_order_mail['.$mailId.']" value="'.e($mailEmail).'" data-sales-order-mail data-explicit="'.(!empty($salesMail['explicit'])?'1':'0').'" aria-label="'.e($mailLabel.' im PDF anzeigen').'"'.(!empty($salesMail['selected'])?' checked':'').'><span class="uk-width-expand uk-text-break uk-text-normal">'.e($mailLabel).'</span><span class="w-small uk-flex-none uk-text-nowrap">PDF</span></label>';
        }
        echo '</div>';
    }
    echo (new \App\Views\ViewRenderer())->render('offers/contact/booking-fallback', ['bookingFallbackText'=>$bookingFallbackText ?? \App\Services\OfferBookingFallbackService::DEFAULT_TEXT]);
    echo '</section></div><script type="application/json" id="offer-contact-derivations">'.json_encode(['dailyOrderMail'=>$dailyOrderMail??[], 'contactTemplateDefaults'=>$contactTemplateDefaults??[], 'contactPdfBaseRoles'=>$contactPdfBaseRoles??[], 'contactDefaultsExplicit'=>$contactDefaultsExplicit??true, 'salesOrderMailDefaults'=>$salesOrderMailDefaults??[], 'hiddenOrderMails'=>$hiddenOrderMails??[], 'legacy'=>$dispatcherDerivations??[], 'departments'=>$offerContactDepartments['derivations']??[]],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script><script src="/assets/admin/offer-contact-departments.js?v='.e($contactScriptVersion).'" defer></script></div></section>';

