<?php

$isEdit = (int)$contactId > 0;
$pageTitle = $isEdit ? 'Ansprechpartner bearbeiten' : 'Ansprechpartner anlegen';
$customerNumber = trim((string)($customer['main_customer_number'] ?? ''));
$customerUrl = '/admin/customers/show?id='.(int)$customerId.'#customer-tab-panel-contacts';

\page_start($pageTitle, 'Kontaktdaten, Zuständigkeiten und interne Notizen übersichtlich pflegen');
?>

<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap w-page-context" style="gap:12px">
    <div>
        <div class="w-small w-muted">Zugeordnetes Unternehmen</div>
        <h2 class="uk-margin-remove"><?= e((string)($customer['name'] ?? '')) ?></h2>
        <?php if ($customerNumber !== ''): ?>
            <div class="w-small w-muted">Kundennummer <?= e($customerNumber) ?></div>
        <?php endif; ?>
    </div>
    <a class="uk-button uk-button-default" href="<?= e($customerUrl) ?>"><span uk-icon="arrow-left"></span> Zum Unternehmen</a>
</div>

<?php if ($errors): ?>
    <div class="uk-alert-danger" uk-alert>
        <strong>Bitte Eingaben prüfen.</strong>
        <ul class="uk-margin-small-top uk-margin-remove-bottom">
            <?php foreach ($errors as $error): ?><li><?= e((string)$error) ?></li><?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
<?php if ($saveErrorReference !== ''): ?>
    <div class="uk-alert-danger" uk-alert>
        <strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>
        Fehlerreferenz: <code><?= e($saveErrorReference) ?></code>
    </div>
<?php endif; ?>

<form method="post" class="w-contact-edit-form">
    <?= csrf_field() ?>
    <input type="hidden" name="customer_id" value="<?= (int)$customerId ?>">
    <input type="hidden" name="id" value="<?= (int)$contactId ?>">

    <section class="uk-card uk-card-default uk-card-body w-card">
        <div class="w-section-heading">
            <div><h3 class="uk-margin-remove">Person</h3><div class="w-small w-muted">Anrede und vollständiger Name des Ansprechpartners.</div></div>
            <span class="uk-label">Pflichtangaben</span>
        </div>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <div class="uk-width-1-3@m">
                <label class="uk-form-label" for="contactSalutation">Anrede *</label>
                <select class="uk-select" id="contactSalutation" name="salutation" required>
                    <option value="">Bitte wählen</option>
                    <option value="frau"<?= selected((string)$contact['salutation'], 'frau') ?>>Frau</option>
                    <option value="herr"<?= selected((string)$contact['salutation'], 'herr') ?>>Herr</option>
                    <option value="divers"<?= selected((string)$contact['salutation'], 'divers') ?>>Divers</option>
                    <option value="firma"<?= selected((string)$contact['salutation'], 'firma') ?>>Firma</option>
                </select>
            </div>
            <div class="uk-width-1-3@m"><label class="uk-form-label" for="contactTitle">Titel</label><input class="uk-input" id="contactTitle" name="title" value="<?= e((string)$contact['title']) ?>"></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactFirstName">Vorname *</label><input class="uk-input" id="contactFirstName" name="first_name" value="<?= e((string)$contact['first_name']) ?>" required></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactLastName">Nachname *</label><input class="uk-input" id="contactLastName" name="last_name" value="<?= e((string)$contact['last_name']) ?>" required></div>
        </div>
    </section>

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin">
        <div class="w-section-heading"><div><h3 class="uk-margin-remove">Funktion und Kontakt</h3><div class="w-small w-muted">Rolle im Unternehmen und direkte Kontaktwege.</div></div></div>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactPosition">Position</label><input class="uk-input" id="contactPosition" name="position" value="<?= e((string)$contact['position']) ?>"></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactDepartment">Abteilung</label><input class="uk-input" id="contactDepartment" name="department" value="<?= e((string)$contact['department']) ?>"></div>
            <div class="uk-width-1-1"><label class="uk-form-label" for="contactEmail">E-Mail *</label><input class="uk-input" id="contactEmail" type="email" name="email" value="<?= e((string)$contact['email']) ?>" required></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactPhone">Telefon</label><input class="uk-input" id="contactPhone" type="tel" name="phone" value="<?= e((string)$contact['phone']) ?>"></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactMobile">Mobil</label><input class="uk-input" id="contactMobile" type="tel" name="mobile" value="<?= e((string)$contact['mobile']) ?>"></div>
        </div>
    </section>

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin">
        <div class="w-section-heading"><div><h3 class="uk-margin-remove">Zuständigkeiten</h3><div class="w-small w-muted">Legt fest, in welchen Abläufen dieser Kontakt vorgeschlagen wird.</div></div></div>
        <div class="w-form-check-grid uk-margin-small-top" role="group" aria-label="Kontaktrollen">
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_primary"<?= checked((bool)$contact['is_primary']) ?>> <span>Hauptkontakt</span></label>
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_offer_contact"<?= checked((bool)$contact['is_offer_contact']) ?>> <span>Angebote</span></label>
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_invoice_contact"<?= checked((bool)$contact['is_invoice_contact']) ?>> <span>Rechnungen</span></label>
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_operations_contact"<?= checked((bool)$contact['is_operations_contact']) ?>> <span>Dispo / Operativ</span></label>
        </div>
        <div class="uk-margin-top uk-width-1-3@m">
            <label class="uk-form-label" for="contactStatus">Status</label>
            <select class="uk-select" id="contactStatus" name="status">
                <option value="active"<?= selected((string)$contact['status'], 'active') ?>>Aktiv</option>
                <option value="inactive"<?= selected((string)$contact['status'], 'inactive') ?>>Inaktiv</option>
                <option value="archived"<?= selected((string)$contact['status'], 'archived') ?>>Archiviert</option>
            </select>
        </div>
    </section>

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin">
        <div class="w-section-heading"><div><h3 class="uk-margin-remove">Notizen</h3><div class="w-small w-muted">Interne Informationen und aus CAS übernommene Hinweise.</div></div></div>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactNote">Interne Notiz</label><textarea class="uk-textarea" id="contactNote" name="note" rows="6"><?= e((string)$contact['note']) ?></textarea></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactCasNotes">Notizen CAS</label><textarea class="uk-textarea" id="contactCasNotes" name="cas_notes" rows="6"><?= e(wenzel_cas_notes_plain($contact['cas_notes'] ?? '')) ?></textarea></div>
        </div>
    </section>

    <div class="w-sticky-form-actions">
        <?php if ($isEdit): ?>
            <button class="wc-button wc-button--danger w-contact-delete-action" type="submit" form="customerContactDeleteForm"><span uk-icon="trash" aria-hidden="true"></span><span>Ansprechpartner löschen</span></button>
        <?php endif; ?>
        <a class="uk-button uk-button-default" href="<?= e($customerUrl) ?>">Abbrechen</a>
        <button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> <?= $isEdit ? 'Änderungen speichern' : 'Ansprechpartner anlegen' ?></button>
    </div>
</form>

<?php if ($isEdit): ?>
    <form id="customerContactDeleteForm" method="post" action="/admin/customer-contact/delete" onsubmit="return confirm('Ansprechpartner wirklich löschen? Der Kontakt wird archiviert und aus der aktiven Kundenansicht entfernt. Historische Verknüpfungen bleiben erhalten.');">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$contactId ?>">
        <input type="hidden" name="customer_id" value="<?= (int)$customerId ?>">
        <input type="hidden" name="return_to" value="customer">
    </form>
<?php endif; ?>

<style>
.w-page-context{margin-bottom:18px;padding:16px 18px;border:1px solid var(--w-border,#dfe5ea);border-radius:12px;background:var(--w-surface,#fff)}
.w-section-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.w-sticky-form-actions{position:sticky;bottom:12px;z-index:10;display:flex;justify-content:flex-end;gap:10px;margin-top:18px;padding:12px;border:1px solid var(--w-border,#dfe5ea);border-radius:12px;background:rgba(255,255,255,.96);box-shadow:0 8px 24px rgba(20,35,50,.12);backdrop-filter:blur(8px)}
.w-contact-delete-action{margin-right:auto}
@media(max-width:640px){.w-sticky-form-actions{position:static;flex-direction:column-reverse}.w-sticky-form-actions .uk-button,.w-sticky-form-actions .wc-button{width:100%}.w-contact-delete-action{margin-right:0}}
</style>

<?php \page_end(); ?>
