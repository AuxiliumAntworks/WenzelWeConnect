<?php
$uidVisible = $registerVisibility['company'];
?>
<fieldset class="uk-fieldset wc-form-grid wc-form-grid__full<?= $uidVisible ? '' : ' uk-hidden' ?>" data-register-kind="company"<?= $uidVisible ? '' : ' hidden disabled' ?>>
    <div class="wc-field">
        <label for="customerUidNumber">UID-Nummer</label>
        <div class="wc-stack"><input class="uk-input" id="customerUidNumber" name="uid_number" value="<?= e((string)($customer['uid_number'] ?? '')) ?>" placeholder="z. B. ATU12345678"<?= !$id && $uidVisible && empty($customer['uid_absence_reason']) ? ' required autofocus' : '' ?>><button class="uk-button uk-button-default" type="button" id="customerVatCheckBtn"><span uk-icon="search"></span> Prüfen</button></div>
        <div id="customerUidSyntaxHint" class="wc-field__help"></div>
    </div>
    <?php require __DIR__.'/uid-absence.php'; ?>
    <div class="wc-form-grid__full"><div id="customerVatCheckResult" class="wc-field__help">UID eingeben und prüfen, um VIES-Daten mit den Stammdaten abzugleichen.</div></div>
</fieldset>
