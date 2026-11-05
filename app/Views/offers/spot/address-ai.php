<?php $addressAiTenantClosed = !\App\Http\TenantAreaBoundary::opens('/system/offers/address-ai/extract'); $addressAiConfigured = !$addressAiTenantClosed && \App\Services\OfferAddressAiService::configured(); ?>
<dialog hidden id="spotAddressAiDialog" class="w-loading-import uk-card uk-card-default uk-card-body" aria-labelledby="spotAddressAiTitle" data-configured="<?= $addressAiConfigured ? '1' : '0' ?>">
    <h3 id="spotAddressAiTitle">Adresse mit KI erkennen</h3>
    <p class="w-small">Eine Firmenadresse aus einer E-Mail oder einem anderen Text einfügen. Die KI erhält ausschließlich diesen Text. Vorschläge prüfen und bei Bedarf korrigieren.</p>
    <label class="uk-form-label" for="spotAddressAiText">Adresstext</label>
    <textarea id="spotAddressAiText" class="uk-textarea" rows="5" maxlength="12000" data-editorjs="on" data-editor-preserve-lines<?= \App\Services\EditorVariableCatalogService::attributes('offer-text') ?> placeholder="Musterfirma GmbH&#10;Musterstraße 12&#10;01234 Musterstadt&#10;Deutschland"></textarea>
    <p class="w-small w-muted">Variablen werden als Platzhalter eingefügt. Für die Erkennung bitte die tatsächlichen Adressangaben verwenden.</p>
    <div class="w-actions uk-margin-small-top"><button type="button" class="uk-button w-primary" data-address-ai-extract<?= $addressAiConfigured ? '' : ' disabled' ?>>Mit KI erkennen</button></div>
    <?php if ($addressAiTenantClosed): ?><p class="w-small w-muted"><span uk-icon="icon: lock; ratio: 0.8"></span> Adresserkennung mit KI: Im aktuellen Mandanten noch nicht freigegeben.</p><?php elseif (!$addressAiConfigured): ?><p class="w-small w-muted">Die Adresserkennung ist deaktiviert oder noch nicht eingerichtet. Bitte unter KI-Einstellungen prüfen.</p><?php endif; ?>
    <p data-address-ai-feedback role="status" aria-live="polite"></p>
    <div data-address-ai-preview hidden>
        <div class="wc-form-grid">
            <?php foreach (['name'=>'Firma', 'street'=>'Straße', 'country'=>'Land', 'zip'=>'PLZ', 'city'=>'Ort'] as $field=>$label): ?>
                <div class="wc-field"><label for="spotAddressAi-<?= e($field) ?>"><?= e($label) ?></label>
                <?php if ($field === 'country'): ?>
                    <select id="spotAddressAi-country" class="uk-select" data-country-select="1" data-address-ai-field="country"><option value="">Nicht erkannt / bitte wählen</option></select>
                <?php else: ?>
                    <input id="spotAddressAi-<?= e($field) ?>" class="uk-input" data-address-ai-field="<?= e($field) ?>" maxlength="255">
                <?php endif; ?></div>
            <?php endforeach; ?>
        </div>
        <p class="w-small w-muted">Leere Vorschlagsfelder lassen vorhandene Werte unverändert. Übernommen wird ausschließlich die ausgewählte Adresse. Gespeichert wird mit den vorhandenen Bausteinaktionen.</p>
    </div>
    <div class="w-actions uk-margin-top">
        <button type="button" class="uk-button uk-button-default" data-address-ai-cancel>Abbrechen</button>
        <button type="button" class="uk-button w-primary" data-address-ai-apply disabled>Adresse übernehmen</button>
    </div>
</dialog>
