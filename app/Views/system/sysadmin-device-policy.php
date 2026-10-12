<?php
/** @var bool $sysadminDeviceRequired */
$sysadminDeviceRequired = $sysadminDeviceRequired ?? true;
$canManageSysadminDevicePolicy = $canManageSysadminDevicePolicy ?? false;
?>
<section id="sysadmin-device-policy" class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom" aria-labelledby="sysadmin-device-title">
    <h2 id="sysadmin-device-title" class="w-card-title">Sysadmin-Geräteauthentifizierung</h2>
    <?php foreach (['success','error'] as $noticeType): if (!empty($sysadminDevicePolicyNotice[$noticeType])): ?>
        <p role="status" class="<?= $noticeType === 'error' ? 'uk-text-danger' : 'uk-text-success' ?>"><?= e((string)$sysadminDevicePolicyNotice[$noticeType]) ?></p>
    <?php endif; endforeach; ?>
    <form method="post" class="uk-margin-top">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_sysadmin_device_policy">
        <input type="hidden" name="sysadmin_device_expected" value="<?= (int)$sysadminDeviceRequired ?>">
        <div class="wc-form-grid">
            <div class="wc-field">
                <label for="sysadmin-device-required">Sysadmin immer mit Geräteauthentifizierung</label>
                <select id="sysadmin-device-required" name="sysadmin_device_required" class="uk-select" aria-describedby="sysadmin-device-help"<?= $canManageSysadminDevicePolicy ? '' : ' disabled' ?>>
                    <option value="1"<?= $sysadminDeviceRequired ? ' selected' : '' ?>>Aktiviert</option>
                    <option value="0"<?= !$sysadminDeviceRequired ? ' selected' : '' ?>>Deaktiviert</option>
                </select>
            </div>
            <div class="wc-field">
                <label for="sysadmin-device-scope">Geltungsbereich</label>
                <output id="sysadmin-device-scope" class="wc-field__value">Alle Sysadmins in allen Mandanten</output>
            </div>
        </div>
        <p id="sysadmin-device-help" class="w-small uk-margin-small-top">Aktiviert: Ein registriertes Gerät ist auch im Firmennetzwerk erforderlich. Benutzer-Ausnahmen und Browser-Testzugänge ersetzen die Geräteprüfung nicht. Deaktiviert: Die bisherigen Benutzer- und Standortregeln gelten wieder.</p>
        <p class="w-small">Änderungen gelten ab dem nächsten geschützten Aufruf auch für laufende Sitzungen. Vor dem Einschalten muss ein registriertes Gerät für die erneute Anmeldung verfügbar sein.</p>
        <?php if ($canManageSysadminDevicePolicy): ?>
            <button class="uk-button w-primary" type="submit">Gerätepflicht speichern</button>
        <?php else: ?>
            <p class="w-small w-muted">Nur Sysadmins in ihrer eigenen Rollenansicht können diese globale Einstellung ändern.</p>
        <?php endif; ?>
    </form>
</section>
