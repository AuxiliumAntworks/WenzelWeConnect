<?php declare(strict_types=1);
$values=\App\Services\OfferPdfIntroLayout::values($pdfTemplate['pdf_intro_layout_json']??null);
$values=array_replace($values,is_array($pdfTemplate['intro_input']??null)?$pdfTemplate['intro_input']:[]);
echo '<div class="wc-form-grid uk-margin-top"><div class="wc-field"><label for="intro-layout-'.$pdfId.'">Einleitungsanordnung</label><select class="uk-select" id="intro-layout-'.$pdfId.'" name="intro[layout]">';
foreach(\App\Services\OfferPdfIntroLayout::MODES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['layout'])?$values['layout']:'',$key).'>'.e($label).'</option>';
echo '</select><p class="wc-field__help">Angebot und Nummer übernehmen die gespeicherte linke und obere Deckblattposition. '.(($pdfTemplate['pdf_layout_key']??null)==='annual'?'Darunter stehen die gemäß Vorlage eingeblendeten Angebotsdaten.':'Darunter stehen Titel, Gültigkeit und die gewählte Kontaktanordnung.').' Gilt für die getrennte Einleitungsseite.</p></div>';
echo '<div class="wc-field"><label for="intro-gap-'.$pdfId.'">Freiraum vor Einleitungstext (mm)</label><input class="uk-input" id="intro-gap-'.$pdfId.'" type="number" step="0.01" min="0" max="80" required name="intro[text_gap_mm]" value="'.e(is_scalar($values['text_gap_mm'])?(string)$values['text_gap_mm']:'').'"><p class="wc-field__help">Abstand unter der letzten Zeile der Angebotsdaten.</p></div></div>';
echo '<div class="wc-form-grid uk-margin-top">';
foreach(['title_date_gap_mm'=>['intro-title-date-gap-',($pdfTemplate['pdf_layout_key']??null)==='annual'?'Abstand vor Gültigkeit (mm)':'Abstand zwischen Titel und Gültigkeit (mm)'],'date_contact_gap_mm'=>['intro-date-contact-gap-','Abstand vor Kontaktperson (mm)']] as $field=>[$idPrefix,$label]){
    echo '<div class="wc-field"><label for="'.$idPrefix.$pdfId.'">'.$label.'</label><input class="uk-input" id="'.$idPrefix.$pdfId.'" type="number" step="0.01" min="0" max="80" required name="intro['.$field.']" value="'.e(is_scalar($values[$field])?(string)$values[$field]:'').'"></div>';
}
echo '</div>';
if (($pdfTemplate['pdf_layout_key']??null)==='annual') {
    echo '<div class="wc-form-grid uk-margin-top"><div class="wc-field"><label for="intro-contacts-'.$pdfId.'">Kontaktanordnung</label><select class="uk-select" id="intro-contacts-'.$pdfId.'" name="intro[contact_layout]">';
    foreach(\App\Services\OfferPdfIntroLayout::CONTACT_LAYOUTS as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['contact_layout'])?$values['contact_layout']:'',$key).'>'.e($label).'</option>';
    echo '</select></div><div class="wc-field"><label for="intro-link-color-'.$pdfId.'">E-Mail-Linkfarbe</label><input class="uk-input" type="color" id="intro-link-color-'.$pdfId.'" name="intro[contact_link_color]" value="'.e(is_string($values['contact_link_color'])?$values['contact_link_color']:'').'"></div></div>';
    echo '<div class="wc-form-grid uk-margin-top">';
    foreach (['title_display'=>['Angebotstitel in der Einleitung',\App\Services\OfferPdfIntroLayout::TITLE_DISPLAYS], 'sales_contact_display'=>['Kundenbetreuer in der Einleitung',\App\Services\OfferPdfIntroLayout::TITLE_DISPLAYS], 'text_divider'=>['Trennlinie vor Einleitungstext',\App\Services\OfferPdfIntroLayout::TEXT_DIVIDERS], 'payment_terms_position'=>['Zahlungsbedingungen in der Einleitung',\App\Services\OfferPdfIntroLayout::PAYMENT_POSITIONS]] as $key=>[$label,$choices]) {
        echo '<div class="wc-field"><label for="intro-'.$key.'-'.$pdfId.'">'.$label.'</label><select class="uk-select" id="intro-'.$key.'-'.$pdfId.'" name="intro['.$key.']">';
        foreach ($choices as $value=>$text) echo '<option value="'.e($value).'"'.selected(is_string($values[$key])?$values[$key]:'',$value).'>'.e($text).'</option>';
        echo '</select></div>';
    }
    echo '</div><p class="wc-field__help">Die Trennlinie steht mittig im eingestellten Freiraum vor dem Einleitungstext. Die Titelanzeige betrifft den Angebotstitel; Angebot und Nummer bleiben erhalten. Zahlungsbedingungen verwenden die Kundenwerte, ersatzweise die Standard-Zahlungsbedingungen des Mandanten.</p>';

}
