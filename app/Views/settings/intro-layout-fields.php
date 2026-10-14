<?php declare(strict_types=1);
$values=\App\Services\OfferPdfIntroLayout::values($pdfTemplate['pdf_intro_layout_json']??null);
$values=array_replace($values,is_array($pdfTemplate['intro_input']??null)?$pdfTemplate['intro_input']:[]);
echo '<div class="wc-form-grid uk-margin-top"><div class="wc-field"><label for="intro-layout-'.$pdfId.'">Einleitungsanordnung</label><select class="uk-select" id="intro-layout-'.$pdfId.'" name="intro[layout]">';
foreach(\App\Services\OfferPdfIntroLayout::MODES as $key=>$label)echo '<option value="'.e($key).'"'.selected(is_string($values['layout'])?$values['layout']:'',$key).'>'.e($label).'</option>';
echo '</select><p class="wc-field__help">Angebot und Nummer übernehmen die gespeicherte linke und obere Deckblattposition. Darunter stehen Titel, Gültigkeit und nur die fürs Offert zuständige Kontaktperson. Gilt für die getrennte Einleitungsseite.</p></div>';
echo '<div class="wc-field"><label for="intro-gap-'.$pdfId.'">Freiraum vor Einleitungstext (mm)</label><input class="uk-input" id="intro-gap-'.$pdfId.'" type="number" step="0.01" min="0" max="80" required name="intro[text_gap_mm]" value="'.e(is_scalar($values['text_gap_mm'])?(string)$values['text_gap_mm']:'').'"><p class="wc-field__help">Abstand unter der letzten Zeile der Angebotsdaten.</p></div></div>';
echo '<div class="wc-form-grid uk-margin-top">';
foreach(['title_date_gap_mm'=>['intro-title-date-gap-','Abstand zwischen Titel und Gültigkeit (mm)'],'date_contact_gap_mm'=>['intro-date-contact-gap-','Abstand vor Kontaktperson (mm)']] as $field=>[$idPrefix,$label]){
    echo '<div class="wc-field"><label for="'.$idPrefix.$pdfId.'">'.$label.'</label><input class="uk-input" id="'.$idPrefix.$pdfId.'" type="number" step="0.01" min="0" max="80" required name="intro['.$field.']" value="'.e(is_scalar($values[$field])?(string)$values[$field]:'').'"></div>';
}
echo '</div>';
