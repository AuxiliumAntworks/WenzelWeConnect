<?php
declare(strict_types=1);
$companyRegisterNumber = \App\Services\CustomerProfileService::registerNumber($customer['company_register_number'] ?? '');
$zvrNumber = \App\Services\CustomerProfileService::zvrNumber($customer['zvr_number'] ?? '');
$zvrSearchUrl = 'https://citizen.bmi.gv.at/at.gv.bmi.fnsweb-p/zvn/public/Registerauszug';
$openFirmenbuchUrl = $companyRegisterNumber !== '' ? 'https://openfirmenbuch.at/company/?fnr='.rawurlencode($companyRegisterNumber) : '';
?>
<div class="w-customer-edit-section-marker" data-section-key="register" data-section-title="Finanzen" data-section-description="Register, Profil, Finanzdaten und Zahlungsbedingungen." data-section-icon="credit-card" data-section-layout="sections"><h2>Finanzen</h2></div>
<section class="wc-section<?= $registerVisibility['company'] ? '' : ' uk-hidden' ?>" data-register-kind="company" aria-labelledby="customer-company-register-title"<?= $registerVisibility['company'] ? '' : ' hidden' ?>>
    <header class="wc-section__header"><span class="wc-section__icon" uk-icon="file-text" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="customer-company-register-title">Register &amp; Steuerdaten</h2></div></header>
    <div class="wc-section__body">
        <fieldset class="uk-fieldset wc-form-grid"<?= $registerVisibility['company'] ? '' : ' disabled' ?>>
            <?php if ($id) require __DIR__.'/uid-fields.php'; ?>
            <div class="wc-field"><label for="customerCompanyRegisterNumber">Firmenbuchnummer</label><input class="uk-input" id="customerCompanyRegisterNumber" name="company_register_number" value="<?= e($companyRegisterNumber) ?>" placeholder="z. B. 123456a"></div>
            <div class="wc-field"><span aria-hidden="true"></span><div>
                <?php if ($openFirmenbuchUrl !== ''): ?><a class="uk-button uk-button-default" href="<?= e($openFirmenbuchUrl) ?>" target="_blank" rel="noopener"><span uk-icon="search" aria-hidden="true"></span> OpenFirmenbuch öffnen</a>
                <?php else: ?><button class="uk-button uk-button-default" type="button" disabled><span uk-icon="search" aria-hidden="true"></span> OpenFirmenbuch öffnen</button><?php endif; ?>
            </div><div class="wc-field__help">Verknüpft mit der gespeicherten Firmenbuchnummer.</div></div>
        </fieldset>
    </div>
</section>
<section class="wc-section<?= $registerVisibility['association'] ? '' : ' uk-hidden' ?>" data-register-kind="association" aria-labelledby="customer-association-register-title"<?= $registerVisibility['association'] ? '' : ' hidden' ?>>
    <header class="wc-section__header"><span class="wc-section__icon" uk-icon="users" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="customer-association-register-title">Vereinsregister</h2></div></header>
    <div class="wc-section__body"><fieldset class="uk-fieldset wc-form-grid"<?= $registerVisibility['association'] ? '' : ' disabled' ?>>
        <div class="wc-field"><label for="customerZvrNumber">ZVR-Zahl / Vereinsregisternummer</label><input class="uk-input" id="customerZvrNumber" name="zvr_number" value="<?= e($zvrNumber) ?>" placeholder="z. B. 123456789"></div>
        <div class="wc-field"><span aria-hidden="true"></span><div><button class="uk-button uk-button-default" type="button" id="customerZvrSearchBtn" data-zvr-url="<?= e($zvrSearchUrl) ?>"><span uk-icon="search" aria-hidden="true"></span> Verein suchen</button></div></div>
    </fieldset></div>
</section>
<section class="wc-section" aria-labelledby="customer-profile-title">
    <header class="wc-section__header"><span class="wc-section__icon" uk-icon="info" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="customer-profile-title">Profil</h2></div></header>
    <div class="wc-section__body wc-form-grid">
        <div class="wc-field"><label for="customerIndustrySelect">Branche</label><input class="uk-input" name="industry" id="customerIndustrySelect" list="customerIndustryOptions" value="<?= e((string)($customer['industry'] ?? '')) ?>" placeholder="Branche auswählen oder eintragen"><datalist id="customerIndustryOptions"><?php foreach (\App\Services\CustomerProfileService::industries() as $value=>$label): if ($value !== ''): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endif; endforeach; ?></datalist></div>
        <div class="wc-field wc-form-grid__full"><label for="customerGeneralInfo">Allgemeine Infos</label><textarea class="uk-textarea" id="customerGeneralInfo" name="general_info" rows="4" placeholder="Geschäftsmodell, Standorte, Besonderheiten, Ansprechpartner-Hinweise"><?= e(\App\Services\CustomerProfileService::plainText($customer['general_info'] ?? '')) ?></textarea></div>
    </div>
</section>
<section class="wc-section" aria-labelledby="customer-financial-data-title">
    <header class="wc-section__header"><span class="wc-section__icon" uk-icon="file-text" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="customer-financial-data-title">Finanzdaten</h2></div></header>
    <div class="wc-section__body wc-form-grid">
        <div class="wc-field wc-form-grid__full"><label for="customerFinancialDataSource">Quelle</label><input class="uk-input" id="customerFinancialDataSource" name="financial_data_source" value="<?= e((string)($customer['financial_data_source'] ?? '')) ?>" placeholder="z. B. Jahresabschluss, manuell"><div class="wc-field__help">Letzte Aktualisierung: <?= !empty($customer['financial_data_updated_at']) ? e(date('d.m.Y H:i', strtotime((string)$customer['financial_data_updated_at']))) : 'noch nicht dokumentiert' ?></div></div>
        <div class="wc-field wc-form-grid__full"><label for="customerFinancialData">Finanzdaten</label><textarea class="uk-textarea" id="customerFinancialData" name="financial_data" rows="5" placeholder="Umsatz, Bilanzsumme, Mitarbeiter, Eigenkapital, Bonitätshinweise, Quelle und Jahr"><?= e(\App\Services\CustomerProfileService::plainText($customer['financial_data'] ?? '')) ?></textarea></div>
    </div>
</section>
<section class="wc-section" aria-labelledby="customer-payment-terms-title">
    <header class="wc-section__header"><span class="wc-section__icon" uk-icon="credit-card" aria-hidden="true"></span><div class="wc-section__heading"><h2 class="wc-section__title" id="customer-payment-terms-title">Zahlungsbedingungen</h2></div></header>
    <?php require __DIR__.'/payment-tenant-tabs.php'; ?>
    <?php
    // Translogica-Sperre (Nutzerentscheidung 20.11.2026): Zahlungsziel/Skonto nur in Mandanten mit aktiver TL-Nummer gesperrt;
    // der Mandantenwechsel im Reiter schaltet die Sperre per customer-payment-terms.js um.
    $tlPaymentLockedTenants = $id ? (array)($tlLock['tenants'] ?? []) : [];
    $tlPaymentLockedNow = $id && !empty($tlPaymentLocked);
    $tlPaymentDisabled = $tlPaymentLockedNow ? ' disabled' : '';
    ?>
    <div class="wc-section__body wc-form-grid" data-tl-payment-locked-tenants="<?= e(implode(',', array_map('intval', $tlPaymentLockedTenants))) ?>" data-tl-payment-locked="<?= $tlPaymentLockedNow ? '1' : '0' ?>">
        <div class="wc-field wc-form-grid__full"><label for="customerBmdDebitorNumber">BMD-Debitorennummer</label><input class="uk-input" id="customerBmdDebitorNumber" name="bmd_debitor_number" value="<?= e((string)($customer['bmd_debitor_number'] ?? '')) ?>" placeholder="BMD Kto-Nr."><?php if (!empty($paymentContext)): ?><div class="wc-field__help">Mandantenübergreifende Kundennummer.</div><?php endif; ?></div>
<?php
echo '<div class="wc-field"><label>Netto-Zahlungsziel</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" name="payment_terms_days" value="'.e((string)($customer['payment_terms_days'] ?? '')).'" placeholder="z. B. 30"'.$tlPaymentDisabled.'></div><div class="w-small w-muted uk-margin-small-top">Fälligkeit ohne Abzug.<span data-tl-payment-hint'.($tlPaymentLockedNow ? '' : ' hidden').'> · '.e(\App\Services\TranslogicaFieldLock::HINT).'</span></div></div>';
$invoiceCycle = (string)($customer['invoice_cycle'] ?? '');
$invoicePerOrder = trim($invoiceCycle) === 'pro Auftrag';
echo '<div class="wc-field"><label for="customerInvoiceCycleMode">Fakturenlauf</label><select class="uk-select" id="customerInvoiceCycleMode" name="invoice_cycle_mode"><option value="order"'.($invoicePerOrder ? ' selected' : '').'>pro Auftrag</option><option value="period"'.(!$invoicePerOrder ? ' selected' : '').'>pro Zeitraum</option></select><div id="customerInvoiceCyclePeriod" class="uk-margin-small-top"><label for="customerInvoiceCycle">Zeitraum</label><input class="uk-input" type="text" id="customerInvoiceCycle" name="invoice_cycle" maxlength="120" value="'.e($invoicePerOrder ? '' : $invoiceCycle).'" placeholder="z. B. wöchentlich oder jeweils zum Monatsende"></div></div>';
echo '<div class="wc-form-grid__full"><div class="wc-stack wc-stack--vertical"><div class="wc-stack uk-flex-between"><div><label class="uk-margin-remove">Skontostaffel</label><div class="w-small w-muted">Optional mehrere Stufen, z. B. 2 % in 10 Tagen und 1 % in 20 Tagen.<span data-tl-payment-hint'.($tlPaymentLockedNow ? '' : ' hidden').'> · '.e(\App\Services\TranslogicaFieldLock::HINT).'</span></div></div><button class="uk-button uk-button-default uk-button-small" type="button" id="customerPaymentDiscountAdd"'.$tlPaymentDisabled.'><span uk-icon="plus"></span> Skontostufe</button></div><div id="customerPaymentDiscountTiers" class="uk-margin-small-top">';
foreach ($paymentDiscountTiers as $paymentDiscountTier) {
    $paymentDiscountPercentValue = $paymentDiscountTier['discount_percent'] ?? '';
    if (is_float($paymentDiscountPercentValue) || is_int($paymentDiscountPercentValue)) { $paymentDiscountPercentValue = number_format((float)$paymentDiscountPercentValue, 2, '.', ''); }
    echo '<div class="wc-form-grid w-payment-discount-row uk-margin-small-top"><div class="wc-field wc-form-grid__third"><label class="w-small">Skonto</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">%</span><input class="uk-input" type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" name="payment_discount_percent[]" value="'.e((string)$paymentDiscountPercentValue).'" placeholder="z. B. 2"'.$tlPaymentDisabled.'></div></div><div class="wc-field wc-form-grid__third"><label class="w-small">bei Zahlung innerhalb</label><div class="uk-inline uk-width-1-1"><span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span><input class="uk-input" type="number" min="0" max="3650" step="1" name="payment_discount_days[]" value="'.e((string)($paymentDiscountTier['days'] ?? '')).'" placeholder="z. B. 10"'.$tlPaymentDisabled.'></div></div><div class="wc-field wc-form-grid__third"><span aria-hidden="true"></span><div><button class="uk-button uk-button-default w-payment-discount-remove" type="button" aria-label="Skontostufe entfernen" title="Skontostufe entfernen"'.$tlPaymentDisabled.'><span uk-icon="trash"></span></button></div></div></div>';
}
echo '</div></div></div>';
echo '</div></section>';
