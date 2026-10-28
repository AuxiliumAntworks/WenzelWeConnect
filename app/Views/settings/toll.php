<?php
page_back_action('/system/settings/offers','Zurück zu den Einstellungen');
page_start('Mautrechner','Offizielle Mautgebühren und interne Kalkulationskorrekturen je Mandant.');
if (!$ready): ?>
<div class="uk-alert-warning" role="status">Bitte zuerst Migration 472_tenant_toll_settings.sql ausführen.</div>
<?php page_end(); return; endif;
alert_saved(); ?>
<nav class="wc-tabs wc-tenant-switcher uk-margin-bottom" aria-label="Mandant auswählen">
<?php foreach ($tenants as $row): ?>
<a class="wc-tabs__item" href="/system/settings/toll?tenant=<?= (int)$row['id'] ?>"<?= (int)$row['id'] === $tenant ? ' aria-current="page"' : '' ?>><?= e($row['name']) ?></a>
<?php endforeach ?>
</nav>
<?php if ($error !== ''): ?><div class="uk-alert-danger" role="alert"><?= e($error) ?></div><?php endif ?>
<form method="post" action="/system/settings/toll?tenant=<?= (int)$tenant ?>" data-toll-settings-form novalidate>
<?= csrf_field() ?>
<?php foreach ($fields as $name=>$value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach ?>
<section class="wc-section">
<div class="wc-section__header"><div class="wc-section__heading"><h2 class="wc-section__title">Niederlande · <?= e($tenantName) ?></h2></div></div>
<div class="wc-section__body">
<div class="wc-form-grid"><div class="wc-field">
<label for="nl-correction">Interner Abzug je Berechnung (€)</label>
<input class="uk-input" id="nl-correction" name="nl_correction" type="text" inputmode="decimal" maxlength="12" required value="<?= e($amount) ?>" aria-describedby="nl-correction-error nl-correction-help"<?= $fieldError !== '' ? ' aria-invalid="true"' : '' ?><?= !$canEdit ? ' disabled' : '' ?>>
<div class="wc-field__help"><p class="wc-field__error uk-margin-remove" id="nl-correction-error" data-toll-field-error<?= $fieldError === '' ? ' hidden' : '' ?>><?= e($fieldError) ?></p>
<p class="uk-margin-small-top uk-margin-remove-bottom" id="nl-correction-help">Separate interne Korrektur nach Ermittlung der amtlichen NL-Maut. Höchstens bis zur Höhe der NL-Maut; 0,00 € deaktiviert den Abzug.</p></div>
</div></div>
<p class="w-small w-muted">Der Betrag gilt nur für <?= e($tenantName) ?>. Amtliche Tarifsätze und gespeicherte Berechnungen bleiben unverändert.</p>
</div></section>
<?php if ($canEdit): ?><div class="w-actions uk-margin-top"><button data-tenant-save class="uk-button w-primary" type="submit">Speichern</button></div><?php endif ?>
</form>
<script src="/assets/admin/toll-settings.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/toll-settings.js'),0,16)) ?>" defer></script>
<?php if (isset($tariffs)) require __DIR__.'/toll-tariffs.php'; ?>
<?php page_end(); ?>
