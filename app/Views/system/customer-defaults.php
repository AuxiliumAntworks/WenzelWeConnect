<?php
page_start('Unternehmen · Standardwerte', '', true);
alert_saved();
?>
<nav class="wc-tabs wc-tenant-switcher uk-margin-bottom" aria-label="Mandant auswählen">
    <?php foreach ($tenants as $row): ?>
        <a class="wc-tabs__item" href="/system/settings/customer-defaults?tenant=<?= (int)$row['id'] ?>"<?= (int)$row['id'] === $tenant ? ' aria-current="page"' : '' ?>><?= e($row['name']) ?></a>
    <?php endforeach; ?>
</nav>
<form method="post" action="/system/settings/customer-defaults?tenant=<?= (int)$tenant ?>" class="w-form-panel">
    <?= csrf_field() ?>
    <?php foreach ($fields as $name => $value): ?>
        <input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>">
    <?php endforeach; ?>
    <?php if ($tenant > 0): ?>
        <fieldset class="uk-fieldset uk-margin-bottom">
            <legend class="uk-form-label">Vorgabe</legend>
            <label class="uk-display-inline-block uk-text-nowrap uk-margin-right"><input class="uk-radio" type="radio" name="value_source" value="base" <?= !empty($inherited) ? 'checked' : '' ?>> Grundwert verwenden</label>
            <label class="uk-display-inline-block uk-text-nowrap"><input class="uk-radio" type="radio" name="value_source" value="own" <?= empty($inherited) ? 'checked' : '' ?>> Eigene Werte</label>
        </fieldset>
    <?php endif; ?>
    <div class="uk-grid-small uk-child-width-1-1 uk-child-width-1-2@m" uk-grid>
        <div>
            <label for="customer-payment-terms">Zahlungsziel (netto)</label>
            <div class="uk-inline uk-width-1-1">
                <span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span>
                <input class="uk-input" type="number" min="0" max="3650" step="1" required id="customer-payment-terms" data-base-value="<?= (int)($baseValues[\App\Tenancy\TenantCustomerDefaults::KEYS[0]] ?? 30) ?>" name="customer_default_payment_terms_days" value="<?= (int)$paymentTermsDays ?>">
            </div>
        </div>
        <div>
            <label for="customer-invoice-cycle">Fakturenlauf</label>
            <div class="uk-inline uk-width-1-1">
                <span class="uk-form-icon uk-form-icon-flip w-muted">Tage</span>
                <input class="uk-input" type="number" min="0" max="3650" step="1" required id="customer-invoice-cycle" data-base-value="<?= (int)($baseValues[\App\Tenancy\TenantCustomerDefaults::KEYS[1]] ?? 30) ?>" name="customer_default_invoice_cycle_days" value="<?= (int)$invoiceCycleDays ?>">
            </div>
        </div>
        <?php if ($tenant > 0 && !empty($noteReady)): ?>
        <div>
            <label for="customer-intro-payment-note">Zusatztext Zahlungsbedingungen</label>
            <input class="uk-input" type="text" maxlength="<?= \App\Tenancy\TenantCustomerDefaults::NOTE_MAX ?>" id="customer-intro-payment-note" name="<?= \App\Tenancy\TenantCustomerDefaults::NOTE_KEY ?>" value="<?= e($introPaymentNote ?? '') ?>" aria-describedby="customer-intro-payment-note-help">
            <p class="w-small w-muted uk-margin-remove-bottom" id="customer-intro-payment-note-help">Erscheint in der Jahresofferte unter „Fakturenlauf“ bei den Zahlungsbedingungen. Gilt immer für diesen Mandanten, auch bei „Grundwert verwenden“. Leer = keine Zusatzzeile.</p>
        </div>
        <?php endif; ?>
    </div>
    <?php if ($tenant === 0): ?>
    <p class="w-small w-muted uk-margin-top">Gemeinsame Vorbelegung für Mandanten ohne eigene Werte. Bestehende Kundenbedingungen bleiben unverändert.</p>
    <?php else: ?>
    <p class="w-small w-muted uk-margin-top">Vorbelegung für neue Kundenbeziehungen bei <?= e($tenantName) ?>. Bestehende Zahlungsbedingungen bleiben unverändert.</p>
    <?php endif; ?>
    <div class="uk-text-right"><button data-tenant-save class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Standardwerte speichern</button></div>
</form>
<script src="/assets/admin/customer-defaults.js" defer></script>
<?php page_end(); ?>
