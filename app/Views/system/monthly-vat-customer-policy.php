<?php declare(strict_types=1); ?>
<div class="w-form-section">
    <h3 class="w-section-title">Unternehmensauswahl</h3>
    <input type="hidden" name="vat_customer_policy_present" value="1">
    <label>
        <input class="uk-checkbox" type="checkbox" name="vat_active_only" value="1"<?= !empty($vatActiveOnly) ? ' checked' : '' ?>>
        <strong>Nur aktive Unternehmen prüfen</strong>
    </label>
    <p class="w-small w-muted">Prüft nur Unternehmen mit Status „aktiv“. Inaktive, gesperrte und archivierte Unternehmen werden übersprungen. Gilt für alle automatischen Prüfpläne und manuellen Sammelprüfungen; Länderfilter gelten zusätzlich.</p>
    <p class="w-small w-muted">Änderungen gelten nach dem Speichern auch für weitere Prüfungen in laufenden Prüfläufen. Eine bereits gestartete Registeranfrage kann noch abgeschlossen werden. Vorhandene Prüfergebnisse bleiben erhalten.</p>
</div>
