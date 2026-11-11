<?php declare(strict_types=1);
// Zwischenblatt je PDF-Vorlage (Nutzerauftrag 10.11.2026): Schriftgröße der großen Überschrift.
if (empty($pdfTemplatePanel['interleafReady'])) {
    echo '<p class="uk-alert-primary">Die Zwischenblatt-Einstellung benötigt die Migration 498_offer_pdf_interleaf_title_size.sql.</p>';
    return;
}
$interleafInput = $pdfTemplate['interleaf_input'] ?? null;
$interleafValue = is_string($interleafInput) ? $interleafInput : \App\Services\OfferPdfInterleafLayout::formatted(\App\Services\OfferPdfInterleafLayout::titleSize($pdfTemplate));
$interleafInvalid = is_string($interleafInput) && !empty($pdfTemplate['error']);
$interleafFieldId = 'pdf-interleaf-title-size-'.(int)$pdfId;
echo '<div class="wc-form-grid"><div class="wc-field">';
echo '<label for="'.e($interleafFieldId).'">Schriftgröße der Überschrift (pt)</label>';
echo '<input class="uk-input" id="'.e($interleafFieldId).'" name="interleaf_title_size" inputmode="decimal" autocomplete="off" aria-required="true" value="'.e($interleafValue).'" data-pdf-interleaf-size aria-describedby="'.e($interleafFieldId).'-hint '.e($interleafFieldId).'-error"'.($interleafInvalid ? ' aria-invalid="true"' : '').'>';
echo '<div><div class="wc-field__help" id="'.e($interleafFieldId).'-hint">12 bis 72 pt, Startwert 28 pt. Gilt für alle Zwischenblätter in neu erzeugten PDFs dieser Vorlage; bereits erzeugte PDF-Dateien bleiben erhalten.</div>';
echo '<div class="wc-field__error" id="'.e($interleafFieldId).'-error" data-pdf-interleaf-error'.($interleafInvalid ? '' : ' hidden').'>'.($interleafInvalid ? e((string)$pdfTemplate['error']) : '').'</div></div>';
echo '</div></div>';
