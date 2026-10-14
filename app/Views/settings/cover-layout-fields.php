<?php declare(strict_types=1);
$values=\App\Services\OfferPdfCoverLayout::values($pdfTemplate['pdf_cover_layout_json']??null);
$values=array_replace($values,is_array($pdfTemplate['cover_input']??null)?$pdfTemplate['cover_input']:[]);
echo '<div class="wc-form-grid uk-margin-top"><div class="wc-field wc-form-grid__full"><label for="cover-layout-'.$pdfId.'">Deckblattanordnung</label><select class="uk-select" id="cover-layout-'.$pdfId.'" name="cover[layout]">';
foreach(\App\Services\OfferPdfCoverLayout::MODES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['layout'])?$values['layout']:'',$key).'>'.e($label).'</option>';
echo '</select><p class="wc-field__help">Angebot und Nummer oben: Diese beiden Angaben werden positioniert; die Titeldarstellung ist für Tagespreisofferten separat wählbar. Untereinander: Angebot, Nummer, Titel, optionaler Projekttitel, optionales Kundenlogo und Empfängeranschrift. Die Abstände sind freie Räume unter dem vorherigen Bereich. Werte gelten ab der linken oberen Seitenecke.</p></div>';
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
echo '<div class="wc-field"><label for="cover-customer-weight-'.$pdfId.'">Firmenname des Kunden</label><select class="uk-select" id="cover-customer-weight-'.$pdfId.'" name="cover[customer_name_weight]">';
foreach(\App\Services\OfferPdfCoverLayout::CUSTOMER_NAME_WEIGHTS as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['customer_name_weight']??null)?$values['customer_name_weight']:'regular',$key).'>'.e($label).'</option>';
echo '</select><p class="wc-field__help">Die Schriftstärke gilt nur für den Firmennamen im Adressblock des Deckblatts mit untereinanderstehenden Angaben dieser Vorlage. Namenszusatz, Ansprechpartner und Anschrift bleiben normal.</p></div>';
if(($pdfTemplate['pdf_layout_key']??null)==='annual') {
    echo '<div class="wc-field"><label for="cover-repeat-heading-'.$pdfId.'">Angebotsüberschrift und Nummer</label><select class="uk-select" id="cover-repeat-heading-'.$pdfId.'" name="cover[repeat_heading_pages]">';
    foreach(\App\Services\OfferPdfCoverLayout::REPEAT_MODES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['repeat_heading_pages']??null)?$values['repeat_heading_pages']:'cover_only',$key).'>'.e($label).'</option>';
    echo '</select><p class="wc-field__help">Bei Wiederholung stehen Überschrift und Nummer an der gespeicherten Deckblattposition. Der obere Inhaltsrand wird entsprechend freigehalten.</p></div>';
}
if(($pdfTemplate['pdf_layout_key']??null)==='daily') echo '<p class="wc-form-grid__full w-small w-muted">Die obere Schreibweise und Nummerngröße gelten nur für „Angebot und Nummer oben“; die bisherigen Schriftwerte der Einleitung bleiben eigenständig.</p>';
echo '</div>';

if (($pdfTemplate['pdf_layout_key'] ?? null) === 'daily') {
    echo (new \App\Views\ViewRenderer())->render('settings/cover-company-fields', compact('values', 'pdfId'));
}
