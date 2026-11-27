<?php if (isset($sectionOpenHtml)): ?><div id="offer-contact-pdf"><?= $sectionOpenHtml ?><?php else: ?><div class="w-form-section" id="offer-contact-pdf"><?php endif; ?>
    <h3 class="w-section-title">Ansprechpartner im PDF</h3>
    <p class="w-small w-muted">Die Auswahl gilt für das gesamte Angebot. Deaktivierte Funktionen werden nicht angedruckt. Bestehende individuelle PDF-Vorgaben bleiben bei unveränderter Auswahl erhalten.</p>
    <input type="hidden" name="offer_contact_pdf_present" value="1">
    <div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-4@m" uk-grid>
        <?php foreach (array_merge(['processor', 'sales', 'dispatcher', 'area_lead'], !empty($contactPdfWarehouse) ? ['warehouse'] : []) as $role):
            $label = \App\Services\OfferContactPdfService::LABELS[$role]; ?>
        <div><label class="w-offer-contact-choice"><input class="uk-checkbox" type="checkbox" name="offer_contact_pdf[<?= e($role) ?>]" value="1"<?= !empty($contactPdfRoles[$role] ?? 1) ? ' checked' : '' ?>><strong><?= e($label) ?></strong></label></div>
        <?php endforeach; ?>
    </div>
    <p class="w-small w-muted">Mehrfach zugeordnete Personen erscheinen nur unter ihrer höchsten sichtbaren Funktion. Die Bereichsleitung wird weiterhin automatisch aus den Disponenten ermittelt; bei reinen Tagespreisangeboten entfällt sie.</p>
    <input type="hidden" name="offer_contact_function_present" value="1">
    <div class="uk-grid-small uk-child-width-1-2@s uk-child-width-1-4@m" uk-grid>
        <?php foreach (\App\Services\OfferContactFunctionPdfService::AREAS as $area => $label): ?>
        <div><label class="w-offer-contact-choice"><input class="uk-checkbox" type="checkbox" name="offer_contact_function[<?= e($area) ?>]" value="1"<?= !empty($contactFunctionPdf[$area] ?? true) ? ' checked' : '' ?>><strong><?= e($label) ?></strong></label></div>
        <?php endforeach; ?>
    </div>
    <p class="w-small w-muted">Steuert, ob die hinterlegte Funktion der Personen (z. B. „Leitung Vertrieb“) in der Einleitung, in der Signatur bzw. im Kontaktbaustein (Abschnitt „Ansprechpartner“) des PDFs angedruckt wird. In gepflegten Signaturtexten entfällt nur eine Zeile, die genau der hinterlegten Funktion entspricht.</p>
<?= $sectionCloseHtml ?? '' ?></div>
