<?php $stop = $stop ?? []; ?>
<div class="w-tour-stop uk-card uk-card-default uk-card-body uk-padding-small" data-tour-stop>
    <label class="w-tour-stop-kind">Art<select class="uk-select" name="<?= e($base) ?>[kind]" data-stop-kind><option value="address"<?= selected($stop['kind'] ?? 'address', 'address') ?>>Definierte Adresse</option><option value="area"<?= selected($stop['kind'] ?? '', 'area') ?>>Bereich</option></select></label>
    <div class="w-tour-address-row">
        <label data-address-field>Bezeichnung / Firma<input class="uk-input" name="<?= e($base) ?>[name]" value="<?= e($stop['name'] ?? '') ?>" placeholder="optional"></label>
        <label data-address-field>Straße<input class="uk-input" name="<?= e($base) ?>[street]" value="<?= e($stop['street'] ?? '') ?>" placeholder="Straße und Hausnummer"></label>
        <label>Land<select class="uk-select" data-country-select="1" name="<?= e($base) ?>[country]">
            <?php foreach ($countryOptions as $code => $label): ?><option value="<?= e((string)$code) ?>"<?= selected($stop['country'] ?? 'AT', (string)$code) ?>><?= e((string)$label) ?></option><?php endforeach; ?>
        </select></label>
        <label data-address-field>PLZ<input class="uk-input" name="<?= e($base) ?>[zip]" value="<?= e($stop['zip'] ?? '') ?>" placeholder="PLZ"></label>
        <label data-address-field>Ort<input class="uk-input" name="<?= e($base) ?>[city]" value="<?= e($stop['city'] ?? '') ?>" placeholder="Ort"></label>
        <label data-area-field>Bereich<input class="uk-input" name="<?= e($base) ?>[area]" value="<?= e($stop['area'] ?? '') ?>" placeholder="z. B. PLZ 80–89 oder Großraum Graz"></label>
        <div class="w-tour-stop-actions"><?php if (\App\Http\TenantAreaBoundary::opens('/system/offers/price-requests/customer-master-address') && \App\Tenancy\TenantPriceRequestAccess::display('view')): ?><button type="button" class="uk-button uk-button-default" data-tour-customer-address title="Kundenadresse auswählen" aria-label="Kundenadresse auswählen"><span uk-icon="database"></span></button><?php else: ?><button type="button" class="uk-button uk-button-default" disabled title="Kundenadresse auswählen: Im aktuellen Mandanten noch nicht freigegeben" aria-label="Kundenadresse auswählen: Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span></button><?php endif; ?><button type="button" class="uk-button uk-button-default" data-remove-stop title="Stelle entfernen" aria-label="Stelle entfernen">×</button></div>
    </div>
    <?php if (trim((string)($stop['address'] ?? '')) !== ''): ?>
    <label data-legacy-address>Bisherige Adresse<textarea class="uk-textarea" data-editorjs="off" data-plain-text="1" name="<?= e($base) ?>[address]" rows="2"><?= e($stop['address']) ?></textarea><span class="w-small w-muted">Bleibt erhalten, bis die einzelnen Adressfelder ausgefüllt oder eine Kundenadresse ausgewählt wird.</span></label>
    <?php endif; ?>
    <div class="w-tour-address-choices" data-tour-address-choices hidden></div>
    <div class="w-small w-muted w-tour-address-status" data-tour-address-status role="status" aria-live="polite"></div>
</div>
