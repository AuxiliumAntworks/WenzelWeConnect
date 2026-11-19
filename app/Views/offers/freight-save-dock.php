<?php
declare(strict_types=1);

    echo '<div class="w-block-save-dock" role="group" aria-label="Baustein bearbeiten">';
    // Nutzerauftrag 12.11.2026: PDF-Icon ganz links vor dem Status (mobil neben der Auswahl) – speichert wie „Baustein speichern“ und öffnet danach das PDF.
    $freightPdfAllowed = !empty($offerPdfOpenAllowed);
    $freightPdfSubmit = 'form="customerMatrixForm" name="matrix_submit_action" value="save_offer_matrix"';
    $freightPdfSaved = isset($_GET['customer_matrix_saved']);
    if ($blockInstanceId > 0) { echo '<div class="w-block-save-dock__info'.($freightPdfAllowed ? ' w-block-save-dock__info--pdf' : '').'">'.($freightPdfAllowed ? \App\Views\OfferSaveDockPdfAction::html((int)$offerId, $freightPdfSaved, $freightPdfSubmit) : '').'<label for="blockEditStatus">Bearbeitungsstatus</label><select class="uk-select" id="blockEditStatus" name="edit_status" form="customerMatrixForm"><option value="open"'.selected(($freightEditStatus ?? 'open'),'open').'>offen</option><option value="complete"'.selected(($freightEditStatus ?? 'open'),'complete').'>fertig</option><option value="skipped"'.selected(($freightEditStatus ?? 'open'),'skipped').'>übersprungen</option></select></div>'; }
    echo '<div class="w-block-save-dock__actions">';
    // Ohne Statusfeld (Frachtleiste ohne Baustein) steht das PDF-Icon vorne in der Iconleiste.
    if ($freightPdfAllowed && $blockInstanceId <= 0) { echo \App\Views\OfferSaveDockPdfAction::html((int)$offerId, $freightPdfSaved, $freightPdfSubmit, \App\Views\OfferSaveDockPdfAction::IN_ACTIONS); }
    // Save icon: Lucide Save (ISC), matching the shared tenant toolbar.
    echo '<a class="uk-button wc-button--icon w-block-action w-block-action--close" href="/system/offers/show?id='.(int)$offerId.'" title="Schließt die Bearbeitung; nicht gespeicherte Änderungen werden verworfen"><span aria-hidden="true" uk-icon="close"></span><span class="uk-hidden-visually">Schließen</span></a>';
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--save" type="submit" form="customerMatrixForm" name="matrix_submit_action" value="save_offer_matrix" title="Speichert und bleibt in diesem Baustein"><svg aria-hidden="true" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15.2 3a2 2 0 0 1 1.4.6l3.8 3.8a2 2 0 0 1 .6 1.4V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/><path d="M17 21v-7a1 1 0 0 0-1-1H8a1 1 0 0 0-1 1v7"/><path d="M7 3v4a1 1 0 0 0 1 1h7"/></svg><span class="uk-hidden-visually">Baustein speichern</span></button>';
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--overview" type="submit" form="customerMatrixForm" name="matrix_submit_action" value="save_offer_matrix_and_close" title="Speichert und öffnet die Angebotsübersicht"><span aria-hidden="true" uk-icon="list"></span><span class="uk-hidden-visually">Speichern und zur Übersicht</span></button>';
    if ($blockInstanceId > 0) {
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--next" type="submit" form="customerMatrixForm" name="matrix_submit_action" value="save_offer_matrix_and_previous" title="Speichert mit aktuellem Status und öffnet den vorigen Baustein"><span aria-hidden="true" uk-icon="arrow-left"></span><span class="uk-hidden-visually">Speichern und zurück</span></button>';
    }
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--next" type="submit" form="customerMatrixForm" name="matrix_submit_action" value="save_offer_matrix_and_next" title="Speichert mit aktuellem Status und öffnet den nächsten Baustein"><span aria-hidden="true" uk-icon="arrow-right"></span><span class="uk-hidden-visually">Speichern und weiter</span></button>';
    if ($blockInstanceId > 0) {
    echo '<button class="uk-button wc-button--icon w-block-action w-block-action--finish" type="submit" form="customerMatrixForm" name="matrix_submit_action" value="finish_offer_matrix_and_next" title="Setzt den Status auf fertig, speichert und öffnet den nächsten Baustein"><span aria-hidden="true" uk-icon="check"></span><span class="uk-hidden-visually">Fertig, Speichern und weiter</span></button>';
    }
    echo '</div></div>';
