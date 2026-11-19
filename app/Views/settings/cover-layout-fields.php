<?php declare(strict_types=1);
$values=\App\Services\OfferPdfCoverLayout::values($pdfTemplate['pdf_cover_layout_json']??null);
$values=array_replace($values,is_array($pdfTemplate['cover_input']??null)?$pdfTemplate['cover_input']:[]);
echo '<div class="wc-form-grid uk-margin-top"><div class="wc-field wc-form-grid__full"><label for="cover-layout-'.$pdfId.'">Deckblattanordnung</label><select class="uk-select" id="cover-layout-'.$pdfId.'" name="cover[layout]">';
foreach(\App\Services\OfferPdfCoverLayout::MODES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['layout'])?$values['layout']:'',$key).'>'.e($label).'</option>';
echo '</select><p class="wc-field__help">Angebot und Nummer oben: Diese beiden Angaben werden positioniert; die Titeldarstellung ist für Tagespreisofferten separat wählbar. Untereinander: Angebot, Nummer, Titel, optionaler Projekttitel'.(($pdfTemplate['pdf_layout_key']??null)==='annual'?' und Kundenbereich mit optionalem Logo und Empfängeranschrift.':', optionales Kundenlogo und Empfängeranschrift.').' Die Abstände sind freie Räume unter dem vorherigen Bereich. Werte gelten ab der linken oberen Seitenecke.</p></div>';
if(($pdfTemplate['pdf_layout_key']??null)==='annual') {
    echo '<div class="wc-field"><label for="cover-section-style-'.$pdfId.'">Deckblattgliederung</label><select class="uk-select" id="cover-section-style-'.$pdfId.'" name="cover[section_style]">';
    foreach(\App\Services\OfferPdfCoverLayout::SECTION_STYLES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['section_style']??null)?$values['section_style']:'legacy',$key).'>'.e($label).'</option>';
    echo '</select><p class="wc-field__help">Bei „Titel und Empfänger untereinander“: kleine Beschriftungen „Angebotstitel“ und „Kunde“, jeweils mit Trennlinie. Ein vorhandener Projekttitel folgt mit „Projekttitel:“. Das Kundenlogo steht unter der Anschrift. Die gespeicherten Freiräume bleiben erhalten.</p></div>';
    foreach(\App\Services\OfferPdfCoverLayout::OPTIONAL_FIELDS as $key=>[$label,$default,$min,$max]) {
        $value=$values[$key]??$default;
        echo '<div class="wc-field"><label for="cover-'.$key.'-'.$pdfId.'">'.e($label).'</label><input class="uk-input" id="cover-'.$key.'-'.$pdfId.'" type="number" step="0.01" min="'.$min.'" max="'.$max.'" required name="cover['.$key.']" value="'.e(is_scalar($value)?(string)$value:'').'"><p class="wc-field__help">Freiraum zwischen vollständiger Anschrift und Kundenlogo bei „Beschriftungen und Linien“. 15 mm entsprechen 1,5 cm. Ohne Logo entfällt der Abstand.</p></div>';
    }
    // Optional cover arrangement (09.11.2026): affects only the cover page with „Titel und Empfänger untereinander“.
    $arrangement=\App\Services\OfferPdfCoverArrangement::class;
    $arrangementSelect=static function(string $key,string $label,array $options,string $help)use($values,$pdfId):void {
        echo '<div class="wc-field"><label for="cover-'.$key.'-'.$pdfId.'">'.e($label).'</label><select class="uk-select" id="cover-'.$key.'-'.$pdfId.'" name="cover['.$key.']">';
        foreach($options as $option=>$optionLabel)echo '<option value="'.e($option).'"'.selected(is_string($values[$key]??null)?$values[$key]:array_key_first($options),$option).'>'.e($optionLabel).'</option>';
        echo '</select><p class="wc-field__help">'.e($help).'</p></div>';
    };
    $arrangementNumber=static function(string $key)use($values,$pdfId,$arrangement):void {
        [$label,$default,$min,$max]=$arrangement::NUMBERS[$key];$value=$values[$key]??$default;
        echo '<div class="wc-field"><label for="cover-'.$key.'-'.$pdfId.'">'.e($label).'</label><input class="uk-input" id="cover-'.$key.'-'.$pdfId.'" type="number" step="0.01" min="'.$min.'" max="'.$max.'" required name="cover['.$key.']" value="'.e(is_scalar($value)?(string)$value:'').'"></div>';
    };
    $arrangementText=static function(string $key)use($values,$pdfId,$arrangement):void {
        [$label,$default]=$arrangement::LABELS[$key];$value=$values[$key]??$default;
        echo '<div class="wc-field"><label for="cover-'.$key.'-'.$pdfId.'">'.e($label).'</label><input class="uk-input" id="cover-'.$key.'-'.$pdfId.'" type="text" maxlength="40" required name="cover['.$key.']" value="'.e(is_scalar($value)?(string)$value:'').'"></div>';
    };
    $arrangementSelect('heading_position','Position Angebot und Nummer auf dem Deckblatt',$arrangement::HEADING_POSITIONS,'Eigene Position, z. B. rechts unter dem Adressblock des Briefpapiers. Nur bei „Titel und Empfänger untereinander“ und nur auf dem Deckblatt; eine wiederholte Überschrift erscheint dann erst ab Seite 2. Einzeilig wie im Dokumentensystem, z. B. „Angebot: WEC26-00001“.');
    $arrangementSelect('customer_logo_position','Position Kundenlogo',$arrangement::LOGO_POSITIONS,'„Links oben“ setzt das Kundenlogo an die Stelle von Angebot und Nummer. Gilt nur zusammen mit einer eigenen Position für Angebot und Nummer.');
    $arrangementNumber('heading_custom_left_mm');
    $arrangementNumber('heading_custom_top_mm');
    $arrangementText('heading_custom_label');
    $arrangementNumber('heading_custom_font_size_pt');
    $arrangementSelect('parties_layout','Kundenbereich',$arrangement::PARTIES_LAYOUTS,'Nur bei „Beschriftungen und Linien“. „Kunde und Unternehmen“ stellt das anbietende Unternehmen mit Name und Firmenanschrift (Unternehmenskontakt, Format „Straße | PLZ Ort | Land“) neben den Kunden. „Kunde und Ansprechpartner“ stellt die Ansprechpartner des Kunden unter der Beschriftung der rechten Spalte neben den Kunden (Namen fett); links bleiben Firma und Anschrift.');
    $arrangementNumber('parties_company_left_mm');
    $arrangementText('parties_customer_label');
    $arrangementText('parties_company_label');
    $arrangementText('parties_contacts_customer_label');
    $arrangementText('parties_contacts_label');
}
foreach(\App\Services\OfferPdfCoverLayout::FIELDS as $key=>[$label,$default,$min,$max]) {
    echo '<div class="wc-field"><label for="cover-'.$key.'-'.$pdfId.'">'.e($label).'</label><input class="uk-input" id="cover-'.$key.'-'.$pdfId.'" type="number" step="0.01" min="'.$min.'" max="'.$max.'" required name="cover['.$key.']" value="'.e(is_scalar($values[$key])?(string)$values[$key]:'').'"></div>';
}
echo '<div class="wc-field"><label for="cover-heading-case-'.$pdfId.'">Schreibweise Überschrift / Nummer</label><select class="uk-select" id="cover-heading-case-'.$pdfId.'" name="cover[heading_case]">';
foreach(\App\Services\OfferPdfCoverLayout::HEADING_CASES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['heading_case']??null)?$values['heading_case']:'original',$key).'>'.e($label).'</option>';
echo '</select></div><div class="wc-field"><label for="cover-number-size-'.$pdfId.'">Schriftgröße Angebotsnummer (pt)</label><input class="uk-input" id="cover-number-size-'.$pdfId.'" type="number" min="6" max="30" step="0.01" required name="cover[number_font_size_pt]" value="'.e(is_scalar($values['number_font_size_pt']??10)?(string)($values['number_font_size_pt']??10):'').'"></div>';
if(($pdfTemplate['pdf_layout_key']??null)==='daily') {
echo '<div class="wc-field wc-form-grid__full"><label for="cover-title-presentation-'.$pdfId.'">Angebotstitel</label><select class="uk-select" id="cover-title-presentation-'.$pdfId.'" name="cover[title_presentation]">';
foreach(\App\Services\OfferPdfCoverLayout::TITLE_PRESENTATIONS as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['title_presentation']??null)?$values['title_presentation']:'legacy',$key).'>'.e($label).'</option>';
echo '</select><p class="wc-field__help">Bei „Angebot und Nummer oben“: gleiche Schriftgröße wie die Hauptüberschriften und Beginn am oberen Inhaltsrand der Folgeseiten. Nachfolgende Deckblattangaben schließen mit den bestehenden Abständen an.</p></div>';

echo '<div class="wc-field"><label for="cover-heading-top-case-'.$pdfId.'">Schreibweise bei „Angebot und Nummer oben“</label><select class="uk-select" id="cover-heading-top-case-'.$pdfId.'" name="cover[heading_top_case]">';
foreach(\App\Services\OfferPdfCoverLayout::HEADING_CASES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['heading_top_case']??null)?$values['heading_top_case']:'upper',$key).'>'.e($label).'</option>';
echo '</select></div>';
echo '<div class="wc-field"><label for="cover-heading-top-number-size-'.$pdfId.'">Schriftgröße Nummer bei „Angebot und Nummer oben“ (pt)</label><input class="uk-input" id="cover-heading-top-number-size-'.$pdfId.'" type="number" min="6" max="30" step="0.01" required name="cover[heading_top_number_font_size_pt]" value="'.e(is_scalar($values['heading_top_number_font_size_pt']??12)?(string)($values['heading_top_number_font_size_pt']??12):'').'"></div>';
}
if(($pdfTemplate['pdf_layout_key']??null)==='daily') {
    echo '<div class="wc-field"><label for="cover-validity-display-'.$pdfId.'">Gültigkeitszeile</label><select class="uk-select" id="cover-validity-display-'.$pdfId.'" name="cover[validity_display]">';
    foreach(\App\Services\OfferPdfCoverLayout::VALIDITY_DISPLAYS as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['validity_display']??null)?$values['validity_display']:'legacy',$key).'>'.e($label).'</option>';
    echo '</select><p class="wc-field__help">Im Metadatenblock des Deckblatts. Datumsformat: JJJJ-MM-TT; fehlende Datumswerte erscheinen als „-“.</p></div>';
}
echo '<div class="wc-field"><label for="cover-customer-weight-'.$pdfId.'">Firmenname des Kunden</label><select class="uk-select" id="cover-customer-weight-'.$pdfId.'" name="cover[customer_name_weight]">';
foreach(\App\Services\OfferPdfCoverLayout::CUSTOMER_NAME_WEIGHTS as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['customer_name_weight']??null)?$values['customer_name_weight']:'regular',$key).'>'.e($label).'</option>';
echo '</select><p class="wc-field__help">Die Schriftstärke gilt nur für den Firmennamen im Adressblock des Deckblatts mit untereinanderstehenden Angaben dieser Vorlage. Namenszusatz, Ansprechpartner und Anschrift bleiben normal.</p></div>';
if(in_array($pdfTemplate['pdf_layout_key']??null,['annual','daily'],true)) {
    echo '<div class="wc-field"><label for="cover-repeat-heading-'.$pdfId.'">Angebotsüberschrift und Nummer</label><select class="uk-select" id="cover-repeat-heading-'.$pdfId.'" name="cover[repeat_heading_pages]">';
    foreach(\App\Services\OfferPdfCoverLayout::REPEAT_MODES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['repeat_heading_pages']??null)?$values['repeat_heading_pages']:'cover_only',$key).'>'.e($label).'</option>';
    echo '</select><p class="wc-field__help">Bei Wiederholung stehen Überschrift und Nummer an der gespeicherten Deckblattposition. Der obere Inhaltsrand wird entsprechend freigehalten.</p></div>';
}
$lineFields=['block_line_style'=>'Linie unter Baustein-Unterüberschriften'];
if (($pdfTemplate['pdf_layout_key']??null)==='daily') $lineFields=['metadata_line_style'=>'Linien oberhalb und unterhalb der Kundendaten']+$lineFields;
    foreach ($lineFields as $lineKey=>$lineLabel) {
        echo '<div class="wc-field"><label for="cover-'.$lineKey.'-'.$pdfId.'">'.e($lineLabel).'</label><select class="uk-select" id="cover-'.$lineKey.'-'.$pdfId.'" name="cover['.$lineKey.']">';
        foreach (\App\Services\PdfLineStyleService::SELECTIONS as $key=>$label) echo '<option value="'.e($key).'"'.selected(is_string($values[$lineKey]??null)?$values[$lineKey]:($lineKey==='block_line_style'?'02':'legacy'),$key).'>'.e($label).'</option>';
        echo '</select></div>';
    }
if (($pdfTemplate['pdf_layout_key'] ?? null) === 'daily') {
    echo '<div class="wc-field"><label for="cover-colli-layout-'.$pdfId.'">Colliaufstellung im Tagespreis-PDF</label><select class="uk-select" id="cover-colli-layout-'.$pdfId.'" name="cover[colli_layout]">';
    foreach (\App\Services\OfferPdfCoverLayout::COLLI_LAYOUTS as $key=>$label) echo '<option value="'.e($key).'"'.selected(is_string($values['colli_layout']??null)?$values['colli_layout']:'legacy',$key).'>'.e($label).'</option>';
    echo '</select><p class="wc-field__help">Die kompakte Darstellung fasst Gewicht, Höhe und Größe je Colli in einer Zeile zusammen und verkleinert den Zeilenabstand. Alle Angaben bleiben erhalten.</p></div>';
}
if(($pdfTemplate['pdf_layout_key']??null)==='daily') echo '<p class="wc-form-grid__full w-small w-muted">Die obere Schreibweise und Nummerngröße gelten nur für „Angebot und Nummer oben“; die bisherigen Schriftwerte der Einleitung bleiben eigenständig.</p>';
echo '</div>';

if (($pdfTemplate['pdf_layout_key'] ?? null) === 'daily') {
    echo (new \App\Views\ViewRenderer())->render('settings/cover-company-fields', compact('values', 'pdfId'));
}
