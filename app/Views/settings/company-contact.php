<?php

page_start('Firmendaten', 'Pflicht-Systembaustein für jedes Angebots-PDF: Zentrale, Rechtliches und Niederlassungen.');
    alert_saved();
    echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.csrf_field();
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Firmenkontaktdaten von Wenzel</h2><p class="w-card-subtitle">Diese Daten werden automatisch in jedem Angebot ausgegeben und sind nur zentral administrierbar.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/settings/offers">Einstellungen</a></div></div>';
    echo '<div class="uk-alert-primary" uk-alert><strong>Pflichtbaustein:</strong> Der Block wird im PDF automatisch ergänzt. Benutzer können ihn im Angebot nicht entfernen oder überschreiben.</div>';
    echo '<div class="w-form-section"><h3 class="w-section-title">PDF-Ausgabe</h3><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Bausteinname im PDF</label><input class="uk-input" name="pdf_title" value="'.e((string)($pdfSettings['title'] ?? 'Firmenkontaktdaten Wenzel')).'" placeholder="z.B. Firmenkontakt"></div>';
    echo '<div class="uk-width-1-2@m"><label>Seitenumbruch im PDF</label><select class="uk-select" name="page_break_mode">';
    foreach (offer_page_break_mode_options() as $modeKey=>$modeLabel) { echo '<option value="'.e($modeKey).'"'.selected((string)($pdfSettings['page_break_mode'] ?? 'none'),$modeKey).'>'.e($modeLabel).'</option>'; }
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
        echo '<div class="uk-width-1-3@m"><label>Land</label><input class="uk-input" name="branches['.$i.'][country]" value="'.e((string)($branch['country'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-3@m"><label>Telefon</label><input class="uk-input" name="branches['.$i.'][phone]" value="'.e((string)($branch['phone'] ?? '')).'"></div>';
        echo '<div class="uk-width-1-3@m"><label>E-Mail</label><input class="uk-input" name="branches['.$i.'][email]" value="'.e((string)($branch['email'] ?? '')).'"></div>';
        echo '</div></div>';
    }
    echo '</div><div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="check"></span> Firmendaten speichern</button></div></form>';
    page_end();
