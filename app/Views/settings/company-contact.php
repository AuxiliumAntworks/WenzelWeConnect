<?php

page_start('Mandanten · Firmendaten', 'Firmenkontakt, Niederlassungen und Signaturdaten für '.(string)$profile['name']);
    echo '<nav class="wc-tabs wc-tenant-switcher uk-margin-bottom" aria-label="Mandant auswählen">';
    foreach($tenants as $item) echo '<a class="wc-tabs__item" href="/system/settings/tenant-company-contact?tenant='.(int)$item['id'].'"'.((int)$item['id']===$tenant?' aria-current="page"':'').'>'.e($item['name']).'</a>';
    echo '</nav>';
    $countrySelect=static function(string $name,string $value)use($countryOptions):string {
        $options=array_combine(array_values($countryOptions),array_values($countryOptions));
        if($value!==''&&!isset($options[$value]))$options[$value]=$value;
        $html='<select class="uk-select" data-country-select="1" name="'.e($name).'"><option value="">Land wählen</option>';
        foreach($options as $key=>$label)$html.='<option value="'.e($key).'"'.($key===$value?' selected':'').'>'.e($label).'</option>';
        return $html.'</select>';
    };
    alert_saved();
    echo '<form method="post" action="/system/settings/tenant-company-contact?tenant='.$tenant.'" class="w-form-panel"'.(!empty($graphicsReady)?' enctype="multipart/form-data"':'').'>'.csrf_field();
    foreach($fields as $key=>$value)echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Unternehmens- und Signaturdaten</h2><p class="w-card-subtitle">Firmenabhängige Signaturwerte und die zentralen Kontaktdaten für Angebots-PDFs administrieren.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/tenants?id='.$tenant.'">Mandantenpflege</a></div></div>';
    echo '<div class="w-form-section"><h3 class="w-section-title">Signaturdaten je anbietendem Unternehmen</h3><div class="w-small w-muted uk-margin-small-bottom">Bei angebotsbezogenen Mails wird die Firma über das Angebot bestimmt. Leere Felder verwenden die Firmendaten dieses Mandanten.</div>';
    foreach ($offerCompanies as $company) {
        $companyId = (int)($company['id'] ?? 0);
        if ($companyId <= 0) { continue; }
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-small-bottom"><div class="uk-flex uk-flex-between uk-flex-middle uk-margin-small-bottom"><div><strong>'.e((string)($company['name'] ?? '')).'</strong><div class="w-small w-muted">Präfix '.e((string)($company['number_prefix'] ?? '')).'</div></div><span class="uk-label '.(!empty($company['is_active'])?'w-badge-active':'w-badge-inactive').'">'.(!empty($company['is_active'])?'Aktiv':'Inaktiv').'</span></div><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-2@m"><label>Website-URL</label><input class="uk-input" name="company_signature['.$companyId.'][website_url]" value="'.e((string)($company['signature_website_url']??'')).'" placeholder="https://beispiel.at"></div>';
        echo '<div class="uk-width-1-2@m"><label>Öffentliche Logo-URL</label><input class="uk-input" name="company_signature['.$companyId.'][logo_url]" value="'.e((string)($company['signature_logo_url']??'')).'" placeholder="https://…/logo.png"><div class="w-small w-muted uk-margin-small-top">Für externe Mailprogramme eine öffentlich erreichbare HTTPS-Adresse verwenden.</div></div>';
        echo '<div class="uk-width-1-2@m"><label>Firmenanschrift</label><input class="uk-input" name="company_signature['.$companyId.'][address]" value="'.e((string)($company['signature_address']??'')).'" placeholder="Straße | PLZ Ort | Land"></div>';
        echo '<div class="uk-width-1-2@m"><label>Rechtlicher Zusatz</label><input class="uk-input" name="company_signature['.$companyId.'][extra]" value="'.e((string)($company['signature_extra']??'')).'" placeholder="optional"></div>';
        echo '<div class="uk-width-1-2@m"><label>Allgemeine Telefonnummer</label><input class="uk-input" name="company_signature['.$companyId.'][phone]" value="'.e((string)($company['signature_phone']??'')).'"></div>';
        echo '<div class="uk-width-1-2@m"><label>UID</label><input class="uk-input" name="company_signature['.$companyId.'][uid]" value="'.e((string)($company['signature_uid']??'')).'"></div>';
        echo '<div class="uk-width-1-2@m"><label>Firmenbuchnummer</label><input class="uk-input" name="company_signature['.$companyId.'][company_register]" value="'.e((string)($company['signature_company_register']??'')).'"></div>';
        echo '<div class="uk-width-1-2@m"><label>Firmenbuchgericht</label><input class="uk-input" name="company_signature['.$companyId.'][court]" value="'.e((string)($company['signature_court']??'')).'"></div>';
        echo '<div class="uk-width-1-1"><label>Weitere rechtliche Angaben</label><textarea class="uk-textarea" rows="3" name="company_signature['.$companyId.'][legal_notes]" data-editorjs="off" data-plain-text="1">'.e((string)($company['signature_legal_notes']??'')).'</textarea></div>';
        echo '<div class="uk-width-1-1"><label>Zertifizierungen</label><textarea class="uk-textarea" rows="3" name="company_signature['.$companyId.'][certifications]" data-editorjs="off" data-plain-text="1" placeholder="z. B. ISO 9001:2015">'.e((string)($company['signature_certifications']??'')).'</textarea></div>';
        if (!empty($validityRevocationReady)) {
            $revocation = \App\Services\OfferValidityRevocation::companySettings($company);
            $revocationName = 'company_validity['.$companyId.']';
            echo '<div class="uk-width-1-1"><h4 class="w-section-title uk-margin-small-top">Angebotsgültigkeit „bis auf Widerruf“</h4><div class="w-small w-muted">Widerrufsvorbehalt innerhalb der Gültigkeit; das Datum „Gültig bis“ bleibt maßgeblich. Ausgabe als eigene Zeile im PDF der Jahresofferte. Gilt für dieses anbietende Unternehmen in allen Mandanten.</div><input type="hidden" name="'.$revocationName.'[present]" value="1"></div>';
            echo '<div class="uk-width-1-2@m"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="'.$revocationName.'[enabled]" value="1"'.($revocation['enabled']?' checked':'').'><span class="wc-check__text">Checkbox im Angebot anbieten</span></label></div>';
            echo '<div class="uk-width-1-2@m"><label class="wc-check"><input class="wc-check__control" type="checkbox" name="'.$revocationName.'[default]" value="1"'.($revocation['default']?' checked':'').'><span class="wc-check__text">Bei neuen Angeboten vorbelegen</span></label></div>';
            echo '<div class="uk-width-1-2@m"><label>Bezeichnung im PDF</label><input class="uk-input" name="'.$revocationName.'[label]" maxlength="'.\App\Services\OfferValidityRevocation::LABEL_MAX.'" value="'.e($revocation['label_raw']).'" placeholder="'.e(\App\Services\OfferValidityRevocation::DEFAULT_LABEL).'"></div>';
            echo '<div class="uk-width-1-2@m"><label>Text im PDF</label><input class="uk-input" name="'.$revocationName.'[text]" maxlength="'.\App\Services\OfferValidityRevocation::TEXT_MAX.'" value="'.e($revocation['text_raw']).'" placeholder="'.e(\App\Services\OfferValidityRevocation::DEFAULT_TEXT).'"></div>';
        }
        echo '</div></div>';
    }
    // Nutzerauftrag 16.11.2026: neues anbietendes Unternehmen, das ausschließlich diesem Mandanten gehört.
    $newCompany = ($newCompany ?? []) + ['name'=>'','prefix'=>'','scope'=>'all'];
    $newCompanyError = $newCompanyError ?? null;
    $companyScopes = $companyScopes ?? \App\Tenancy\TenantCompanyContacts::COMPANY_SCOPES;
    if ($offerCompanies === []) echo '<p class="w-small w-muted">Diesem Mandanten ist noch kein anbietendes Unternehmen zugeordnet.</p>';
    $newCompanyField = static function (string $key, string $label, string $control, string $help = '') use ($newCompanyError): string {
        $error = is_array($newCompanyError) && ($newCompanyError['field'] ?? '') === $key ? (string)$newCompanyError['message'] : '';
        $control = str_replace('data-new-company-control', 'data-new-company-control'.($error !== '' ? ' aria-invalid="true"' : '').' aria-describedby="tenant-new-company-'.$key.'-error'.($help !== '' ? ' tenant-new-company-'.$key.'-help' : '').'"', $control);
        return '<div class="wc-field"><label for="tenant-new-company-'.$key.'">'.e($label).'</label>'.$control
            .'<div><div class="wc-field__help"'.($help !== '' ? ' id="tenant-new-company-'.$key.'-help"' : '').'>'.e($help).'</div>'
            .'<div class="wc-field__error" id="tenant-new-company-'.$key.'-error" role="alert" data-new-company-error="'.$key.'"'.($error === '' ? ' hidden' : '').'>'.e($error).'</div></div></div>';
    };
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-small-bottom" id="tenant-new-company" data-new-company data-company-prefixes="'.e(json_encode(array_values($companyPrefixes ?? []), JSON_UNESCAPED_UNICODE)).'">';
    echo '<div class="uk-margin-small-bottom"><strong>Neues anbietendes Unternehmen</strong><div class="w-small w-muted">Gehört ausschließlich diesem Mandanten. Name und Präfix sind danach nicht über diese Seite änderbar. Leer lassen, wenn kein Unternehmen angelegt werden soll.</div></div><div class="wc-form-grid">';
    echo $newCompanyField('name', 'Firmenname', '<input class="uk-input" type="text" id="tenant-new-company-name" name="new_company[name]" maxlength="190" autocomplete="organization" value="'.e((string)$newCompany['name']).'" data-new-company-control>');
    echo $newCompanyField('prefix', 'Präfix', '<input class="uk-input" type="text" id="tenant-new-company-prefix" name="new_company[prefix]" maxlength="20" autocapitalize="characters" spellcheck="false" value="'.e((string)$newCompany['prefix']).'" data-new-company-control>', 'Eindeutig; Buchstaben A–Z, Ziffern, „-“ und „_“, höchstens 20 Zeichen.');
    $scopeOptions = '';
    foreach ($companyScopes as $scopeKey => $scopeLabel) $scopeOptions .= '<option value="'.e((string)$scopeKey).'"'.selected((string)$newCompany['scope'], (string)$scopeKey).'>'.e((string)$scopeLabel).'</option>';
    echo $newCompanyField('scope', 'Leistungsumfang', '<select class="uk-select" id="tenant-new-company-scope" name="new_company[scope]" data-new-company-control>'.$scopeOptions.'</select>');
    echo '</div></div>';
    echo '<script src="/assets/admin/tenant-new-company.js?v='.substr((string)hash_file('sha256', __DIR__.'/../../../public/assets/admin/tenant-new-company.js'), 0, 16).'" defer></script>';
    echo '</div>';
    echo '<div class="uk-alert-primary" uk-alert><strong>Pflichtbaustein:</strong> Der Block wird im PDF automatisch ergänzt. Benutzer können ihn im Angebot nicht entfernen oder überschreiben.</div>';
    echo '<div class="w-form-section"><h3 class="w-section-title">PDF-Ausgabe</h3><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Bausteinname im PDF</label><input class="uk-input" name="pdf_title" value="'.e((string)($pdfSettings['title'] ?? 'Firmenkontaktdaten Wenzel')).'" placeholder="z.B. Firmenkontakt"></div>';
    echo '<div class="uk-width-1-2@m"><label>Seitenumbruch im PDF</label><select class="uk-select" name="page_break_mode">';
    foreach (\App\Services\OfferBlockPageFlowService::options() as $modeKey=>$modeLabel) { echo '<option value="'.e($modeKey).'"'.selected((string)($pdfSettings['page_break_mode'] ?? 'none'),$modeKey).'>'.e($modeLabel).'</option>'; }
    echo '</select><div class="w-small w-muted">Gilt nur für den Pflichtbaustein Firmenkontakt, nicht für normale Angebotsbausteine.</div></div>';
    echo '</div></div>';
    echo '<div class="w-form-section"><h3 class="w-section-title">Zentrale</h3><div class="uk-grid-small" uk-grid>';
    $fields = [
        'company_name'=>['Firmenname','1-1'], 'street'=>['Adresse / Straße','1-2@m'], 'zip'=>['PLZ','1-6@m'], 'city'=>['Ort','1-3@m'], 'country'=>['Land','1-3@m'],
        'phone'=>['Allgemeines Telefon','1-3@m'], 'email'=>['Allgemeine E-Mail','1-3@m'], 'website'=>['Website','1-3@m'],
        'uid'=>['UID','1-3@m'], 'company_register'=>['Firmenbuchnummer','1-3@m'], 'court'=>['Firmenbuchgericht','1-3@m']
    ];
    foreach ($fields as $key=>$meta) {
        [$label,$width] = $meta;
        if($key==='country'){echo '<div class="uk-width-'.$width.'"><label>Land</label>'.$countrySelect('central[country]',(string)($central[$key]??'')).'</div>';continue;}
        echo '<div class="uk-width-'.$width.'"><label>'.e($label).'</label><input class="uk-input" name="central['.e($key).']" value="'.e((string)($central[$key] ?? '')).'"></div>';
    }
    $legalNotesValue = editorjs_is_json((string)($central['legal_notes'] ?? '')) ? editorjs_plain_text((string)$central['legal_notes']) : (string)($central['legal_notes'] ?? '');
    $certificationsValue = editorjs_is_json((string)($central['certifications'] ?? '')) ? editorjs_plain_text((string)$central['certifications']) : (string)($central['certifications'] ?? '');
    echo '<div class="uk-width-1-1"><label>Weitere rechtliche Angaben</label><textarea class="uk-textarea" rows="3" name="central[legal_notes]" data-editorjs="off" data-plain-text="1">'.e($legalNotesValue).'</textarea></div>';
    echo '<div class="uk-width-1-1"><label>Zertifizierungen</label><textarea class="uk-textarea" rows="3" name="central[certifications]" data-editorjs="off" data-plain-text="1" placeholder="z. B. ISO 9001:2015">'.e($certificationsValue).'</textarea><div class="w-small w-muted">Mehrere Zertifizierungen können zeilenweise erfasst werden und werden im PDF-Unternehmenskontakt mit denselben Zeilenumbrüchen ausgegeben.</div></div>';
    echo '</div></div>';

    echo '<div class="w-form-section"><h3 class="w-section-title">Weitere Niederlassungen</h3><div class="w-small w-muted uk-margin-small-bottom">Leere Zeilen werden nicht gespeichert. Bei Bedarf später weitere Zeilen ergänzen.</div>';
    foreach ($branches as $i=>$branch) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-small-bottom"><div class="uk-grid-small" uk-grid>';
        echo '<div class="uk-width-1-1"><label>Niederlassung</label><input class="uk-input" name="branches['.$i.'][name]" value="'.e((string)($branch['name'] ?? '')).'" placeholder="z.B. Niederlassung Graz"></div>';
        echo '<div class="uk-width-1-2@m"><label>Adresse / Straße</label><input class="uk-input" name="branches['.$i.'][street]" value="'.e((string)($branch['street'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-6@m"><label>PLZ</label><input class="uk-input" name="branches['.$i.'][zip]" value="'.e((string)($branch['zip'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-3@m"><label>Ort</label><input class="uk-input" name="branches['.$i.'][city]" value="'.e((string)($branch['city'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-3@m"><label>Land</label>'.$countrySelect('branches['.$i.'][country]',(string)($branch['country']??'')).'</div>';
        echo '<div class="uk-width-1-3@m"><label>Telefon</label><input class="uk-input" name="branches['.$i.'][phone]" value="'.e((string)($branch['phone'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-3@m"><label>E-Mail</label><input class="uk-input" name="branches['.$i.'][email]" value="'.e((string)($branch['email'] ?? '')).'"></div>';
        echo '</div></div>';
    }
    echo '</div>';
    if (!empty($graphicsReady)) {
        // Grafiken am Ende des Bausteins „Unternehmen“ (Nutzerauftrag 12.11.2026).
        $graphicCount = count($graphics ?? []);
        echo '<div class="w-form-section" id="tenant-company-graphics"><h3 class="w-section-title">Grafiken am Bausteinende</h3><div class="w-small w-muted uk-margin-small-bottom">Erscheinen im Angebots-PDF am Ende des Bausteins „Unternehmen“, linksbündig untereinander. Erlaubt sind SVG-Dateien und einseitige PDF-Dateien bis 5 MB, höchstens '.\App\Services\OfferPdfCompanyGraphics::MAX_COUNT.' Grafiken.</div>';
        foreach (($graphics ?? []) as $graphic) {
            $graphicId = (int)$graphic['id'];
            $graphicType = $graphic['mime_type'] === \App\Services\OfferPdfCompanyGraphics::MIME_PDF ? 'PDF (Seite 1)' : 'SVG';
            $graphicSize = number_format(max(1, (int)ceil((int)$graphic['file_size'] / 1024)), 0, ',', '.').' KB';
            echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-small-bottom"><div class="uk-margin-small-bottom"><strong class="uk-text-break" title="'.e((string)$graphic['file_name']).'">'.e((string)$graphic['file_name']).'</strong><div class="w-small w-muted">'.e($graphicType.' · '.$graphicSize).'</div></div><div class="wc-form-grid">';
            echo '<div class="wc-field"><label for="tenant-company-graphic-width-'.$graphicId.'">Breite in % der Inhaltsbreite</label><input class="uk-input" type="number" inputmode="numeric" min="'.\App\Services\OfferPdfCompanyGraphics::MIN_WIDTH.'" max="'.\App\Services\OfferPdfCompanyGraphics::MAX_WIDTH.'" step="1" required id="tenant-company-graphic-width-'.$graphicId.'" name="graphics['.$graphicId.'][width]" value="'.(int)$graphic['width_percent'].'"><div class="wc-field__help">'.\App\Services\OfferPdfCompanyGraphics::MIN_WIDTH.' bis '.\App\Services\OfferPdfCompanyGraphics::MAX_WIDTH.' %</div></div>';
            echo '<div class="wc-field"><span class="wc-field__label">Grafik entfernen</span><label class="wc-check"><input class="wc-check__control" type="checkbox" name="graphics['.$graphicId.'][remove]" value="1"><span class="wc-check__text">Beim Speichern entfernen</span></label><div class="wc-field__help"></div></div>';
            echo '</div></div>';
        }
        if ($graphicCount === 0) echo '<p class="w-small w-muted">Noch keine Grafiken hinterlegt.</p>';
        echo '<div class="wc-form-grid"><div class="wc-field wc-form-grid__full"><label for="tenant-company-graphic-files">Grafiken hinzufügen</label><input class="uk-input" type="file" id="tenant-company-graphic-files" name="graphic_files[]" multiple accept=".svg,.pdf,image/svg+xml,application/pdf"><div class="wc-field__help">Neue Grafiken werden mit 100 % Breite am Ende angefügt.</div></div></div>';
        echo '</div>';
    }
    echo '<div class="uk-margin-top"><button data-tenant-save class="uk-button w-primary"><span uk-icon="check"></span> Firmendaten speichern</button></div></form>';
    page_end();
