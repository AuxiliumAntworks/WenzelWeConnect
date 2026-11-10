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
    echo '<form method="post" action="/system/settings/tenant-company-contact?tenant='.$tenant.'" class="w-form-panel">'.csrf_field();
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
    echo '</div><div class="uk-margin-top"><button data-tenant-save class="uk-button w-primary"><span uk-icon="check"></span> Firmendaten speichern</button></div></form>';
    page_end();
