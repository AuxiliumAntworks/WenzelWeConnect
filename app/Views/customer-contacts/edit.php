<?php

$isEdit = (int)$contactId > 0;
$pageTitle = $isEdit ? 'Ansprechpartner bearbeiten' : 'Ansprechpartner anlegen';
$customerNumber = trim((string)($customer['main_customer_number'] ?? ''));
$customerUrl = '/system/customers/show?id='.(int)$customerId.'#customer-tab-panel-contacts';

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
<?php if (isset($_GET['address_book_queued'])): ?>
    <div class="uk-alert-primary" uk-alert>Der Ansprechpartner wurde zur Adressbuch-Synchronisierung eingereiht.</div>
<?php endif; ?>
<?php if (isset($_GET['address_book_error'])): ?>
    <div class="uk-alert-danger" uk-alert>
        <strong>Adressbuch-Synchronisierung fehlgeschlagen.</strong>
        <?php if (!empty($_GET['ref'])): ?><br>Fehlerreferenz: <code><?= e((string)$_GET['ref']) ?></code><?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($isEdit): ?>
    <?php
    $addressBookConnection = is_array($addressBook['connection'] ?? null) ? $addressBook['connection'] : [];
    $addressBookEmail = trim((string)($addressBookConnection['microsoft_email'] ?? ''));
    $addressBookState = (string)($addressBook['sync_state'] ?? 'not_synced');
    $addressBookStateLabels = [
        'disconnected' => 'Nicht verbunden',
        'not_eligible' => 'Nur zugeordneter Kundenbetreuer',
        'permission_missing' => 'Freigabe erforderlich',
        'not_synced' => 'Noch nicht synchronisiert',
        'queued' => 'Synchronisierung vorgemerkt',
        'changed' => 'Änderungen ausstehend',
        'current' => 'Aktuell',
        'error' => 'Letzter Versuch fehlgeschlagen',
    ];
    $addressBookStateClasses = [
        'current' => 'uk-label-success',
        'queued' => 'uk-label-warning',
        'changed' => 'uk-label-warning',
        'error' => 'uk-label-danger',
    ];
    $addressBookReturn = '/system/customer-contact/edit?customer_id='.(int)$customerId.'&id='.(int)$contactId;
    $addressBookConnectUrl = '/system/leads/microsoft/connect?mode=contacts&return='.rawurlencode($addressBookReturn);
    if ($addressBookEmail !== '') {
        $addressBookConnectUrl .= '&login_hint='.rawurlencode($addressBookEmail);
    }
endif; ?>

<form method="post" class="w-contact-edit-form">
    <?= csrf_field() ?>
    <input type="hidden" name="customer_id" value="<?= (int)$customerId ?>">
    <input type="hidden" name="id" value="<?= (int)$contactId ?>">
    <?php if (!empty($sourceContactId)): ?><input type="hidden" name="source_contact" value="<?= (int)$sourceContactId ?>"><?php endif; ?>

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">
        <div class="w-signature-parser-box js-contact-signature-parser">
            <label for="customer-contact-signature">Signatur oder kopierten Text einfügen</label>
            <textarea class="uk-textarea" rows="6" id="customer-contact-signature" data-signature-source data-editorjs="off" data-plain-text="1" placeholder="Kundensignatur hier einfügen, z. B. aus einer E-Mail …"></textarea>
            <div class="w-signature-parser-actions">
                <button class="uk-button uk-button-default uk-button-small" type="button" data-signature-parse><span uk-icon="bolt"></span> Kontaktdaten aus Signatur auslesen</button>
                <span class="w-small w-muted" data-signature-status role="status" aria-live="polite">Die Felder darunter können danach manuell korrigiert werden.</span>
            </div>
            <?php
            $signatureEndpoint = '/system/customer-contact/signature-extract';
            require __DIR__.'/signature-ai-controls.php';
            ?>
        </div>
    </section>

    <?php
    // Abweichungen aus Translogica (Nutzerentscheidung 20.11.2026, Position oberhalb „Person“ freigegeben): nur bei offenen
    // Abweichungen. Die Buttons gehören zum separaten Formular contactTlDifferenceForm unterhalb des Hauptformulars.
    $tlDifferences = is_array($tlDifferences ?? null) ? $tlDifferences : [];
    $tlDifferenceStatus = (string)($_GET['tl_difference'] ?? '');
    $tlDifferenceError = '';
    if ($tlDifferenceStatus === 'error') { $tlDifferenceError = (string)($_SESSION['contact_tl_difference_error'] ?? ''); unset($_SESSION['contact_tl_difference_error']); }
    $tlBranchLabels = [];
    foreach ((array)($branchOptions ?? []) as $tlBranchOption) $tlBranchLabels[(int)$tlBranchOption['id']] = (string)$tlBranchOption['label'];
    ?>
    <?php if ($isEdit && ($tlDifferences !== [] || $tlDifferenceStatus !== '')): ?>
    <section class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom w-contact-tl-differences" id="contactTlDifferences" aria-labelledby="contactTlDifferencesTitle">
        <div class="w-section-heading">
            <div><h3 class="uk-margin-remove" id="contactTlDifferencesTitle">Abweichungen aus Translogica</h3><div class="w-small w-muted">Werte aus Translogica, die von WeConnect abweichen. „Übernehmen“ setzt den Translogica-Wert, „Ablehnen“ behält den WeConnect-Wert.</div></div>
        </div>
        <?php if ($tlDifferenceStatus === 'accepted'): ?><div class="uk-alert-success uk-margin-small-top" role="status">Der Translogica-Wert wurde übernommen.</div><?php endif; ?>
        <?php if ($tlDifferenceStatus === 'rejected'): ?><div class="uk-alert-primary uk-margin-small-top" role="status">Die Abweichung wurde abgelehnt; der WeConnect-Wert bleibt.</div><?php endif; ?>
        <?php if ($tlDifferenceStatus === 'error'): ?><div class="uk-alert-danger uk-margin-small-top" role="alert"><?= e($tlDifferenceError !== '' ? $tlDifferenceError : 'Die Aktion konnte nicht ausgeführt werden.') ?></div><?php endif; ?>
        <?php if ($tlDifferences === []): ?>
            <p class="w-small w-muted uk-margin-small-top uk-margin-remove-bottom">Keine offenen Abweichungen.</p>
        <?php else: ?>
        <div class="wc-table-wrap uk-margin-small-top">
            <table class="wc-table wc-table--responsive w-contact-tl-differences__table">
                <thead><tr><th scope="col">Feld</th><th scope="col">WeConnect</th><th scope="col">Translogica</th><th scope="col"><span class="uk-hidden">Aktion</span></th></tr></thead>
                <tbody>
                <?php foreach ($tlDifferences as $tlDifference):
                    $tlField = (string)$tlDifference['field'];
                    $tlLabel = \App\Services\TranslogicaContactFill::LABELS[$tlField] ?? $tlField;
                    $tlTenant = trim((string)($tlDifference['tenant_name'] ?? ''));
                    $tlShown = $tlField === 'customer_address_id'
                        ? \App\Services\TranslogicaContactDifferences::display($tlField, (string)$tlDifference['tl_value'], $tlBranchLabels)
                        : ((string)($tlDifference['tl_text'] ?? '') !== '' ? (string)$tlDifference['tl_text'] : \App\Services\TranslogicaContactDifferences::display($tlField, (string)$tlDifference['tl_value']));
                ?>
                    <tr>
                        <td data-label="Feld"><strong><?= e($tlLabel) ?></strong></td>
                        <td data-label="WeConnect" class="w-contact-tl-differences__value"><?= e(\App\Services\TranslogicaContactDifferences::display($tlField, trim((string)($contact[$tlField] ?? '')), $tlBranchLabels)) ?></td>
                        <td data-label="Translogica" class="w-contact-tl-differences__value"><?= e($tlShown) ?><?php if ($tlTenant !== ''): ?><div class="w-small w-muted"><?= e($tlTenant) ?><?= (string)($tlDifference['tl_customer_no'] ?? '') !== '' ? ' · TL-Nr. '.e((string)$tlDifference['tl_customer_no']) : '' ?></div><?php endif; ?></td>
                        <td data-label="Aktion">
                            <div class="w-contact-tl-differences__actions">
                                <button class="wc-button wc-button--secondary" type="submit" form="contactTlDifferenceForm" name="tl_difference" value="accept:<?= (int)$tlDifference['id'] ?>"><span uk-icon="check" aria-hidden="true"></span><span>Übernehmen</span></button>
                                <button class="wc-button wc-button--ghost" type="submit" form="contactTlDifferenceForm" name="tl_difference" value="reject:<?= (int)$tlDifference['id'] ?>"><span uk-icon="close" aria-hidden="true"></span><span>Ablehnen</span></button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="uk-card uk-card-default uk-card-body w-card">
        <div class="w-section-heading">
            <div><h3 class="uk-margin-remove">Person</h3><div class="w-small w-muted">Anrede und vollständiger Name des Ansprechpartners.</div></div>
            <span class="uk-label">Pflichtangaben</span>
        </div>
        <?php
        // Funktionspostfach (Nutzerauftrag 19.11.2026, Migration 522, Layout freigegeben): nur mit migrierter Spalte.
        $functionMailboxColumns = is_array($contactColumns ?? null) ? $contactColumns : [];
        $functionMailboxAvailable = isset($functionMailboxColumns[\App\Services\CustomerContactFunctionMailbox::FLAG], $functionMailboxColumns[\App\Services\CustomerContactFunctionMailbox::LABEL]);
        $isFunctionMailbox = $functionMailboxAvailable && \App\Services\CustomerContactFunctionMailbox::is($contact);
        $functionLabelInvalid = $isFunctionMailbox && in_array(\App\Services\CustomerContactFunctionMailbox::LABEL_ERROR, $errors, true);
        $personHidden = $isFunctionMailbox ? ' hidden' : '';
        ?>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <?php if ($functionMailboxAvailable): ?>
            <div class="uk-width-1-1"><label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_function_mailbox" value="1" data-function-mailbox-toggle<?= checked($isFunctionMailbox) ?>> <span>Funktionspostfach</span></label></div>
            <div class="uk-width-1-1" data-function-mailbox-field<?= $isFunctionMailbox ? '' : ' hidden' ?>><label class="uk-form-label" for="contactFunctionLabel">Bezeichnung *</label><input class="uk-input" id="contactFunctionLabel" name="function_label" maxlength="<?= \App\Services\CustomerContactFunctionMailbox::LABEL_MAX ?>" value="<?= e((string)($contact['function_label'] ?? '')) ?>" aria-describedby="contactFunctionLabelError"<?= $isFunctionMailbox ? ' required' : '' ?><?= $functionLabelInvalid ? ' aria-invalid="true"' : '' ?>><div class="w-small uk-text-danger" id="contactFunctionLabelError" data-function-mailbox-error<?= $functionLabelInvalid ? '' : ' hidden' ?>>Bitte eine Bezeichnung eintragen.</div></div>
            <?php endif; ?>
            <div class="uk-width-1-3@m" data-contact-person-field<?= $personHidden ?>>
                <label class="uk-form-label" for="contactSalutation">Anrede *</label>
                <select class="uk-select" id="contactSalutation" name="salutation"<?= $isFunctionMailbox ? '' : ' required' ?>>
                    <option value="">Bitte wählen</option>
                    <option value="frau"<?= selected((string)$contact['salutation'], 'frau') ?>>Frau</option>
                    <option value="herr"<?= selected((string)$contact['salutation'], 'herr') ?>>Herr</option>
                    <option value="divers"<?= selected((string)$contact['salutation'], 'divers') ?>>Divers</option>
                    <option value="firma"<?= selected((string)$contact['salutation'], 'firma') ?>>Firma</option>
                </select>
            </div>
            <div class="uk-width-1-3@m" data-contact-person-field<?= $personHidden ?>><label class="uk-form-label" for="contactTitle">Titel</label><input class="uk-input" id="contactTitle" name="title" value="<?= e((string)$contact['title']) ?>"></div>
            <div class="uk-width-1-2@m" data-contact-person-field<?= $personHidden ?>><label class="uk-form-label" for="contactFirstName">Vorname</label><input class="uk-input" id="contactFirstName" name="first_name" value="<?= e((string)$contact['first_name']) ?>"></div>
            <div class="uk-width-1-2@m" data-contact-person-field<?= $personHidden ?>><label class="uk-form-label" for="contactLastName">Nachname *</label><input class="uk-input" id="contactLastName" name="last_name" value="<?= e((string)$contact['last_name']) ?>"<?= $isFunctionMailbox ? '' : ' required' ?>></div>
        </div>
    </section>

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin">
        <div class="w-section-heading"><div><h3 class="uk-margin-remove">Funktion und Kontakt</h3><div class="w-small w-muted">Rolle im Unternehmen und direkte Kontaktwege.</div></div></div>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactPosition">Position</label><input class="uk-input" id="contactPosition" name="position" value="<?= e((string)$contact['position']) ?>"></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactDepartment">Abteilung</label><input class="uk-input" id="contactDepartment" name="department" value="<?= e((string)$contact['department']) ?>"></div>
            <?php
            // Zusatzfelder (Nutzerauftrag 19.11.2026, Migration 521); nur anzeigen, wenn die Spalte vorhanden ist.
            $contactColumns = is_array($contactColumns ?? null) ? $contactColumns : [];
            $hasContactColumn = static fn(string $column): bool => isset($contactColumns[$column]);
            $selectedBranch = (int)($contact['customer_address_id'] ?? 0);
            $selectedLanguage = \App\Services\ContactLanguageCatalog::normalize($contact['language_code'] ?? '');
            $phoneField = static function (string $id, string $name, string $label, mixed $value): string {
                $hint = \App\Services\ContactPhoneNumber::needsHint($value) ? '<div class="w-small w-muted w-contact-phone-hint" id="'.e($id).'Hint">nicht international</div>' : '';
                return '<div class="uk-width-1-2@m"><label class="uk-form-label" for="'.e($id).'">'.e($label).'</label><input class="uk-input" id="'.e($id).'" type="tel" name="'.e($name).'" value="'.e((string)$value).'"'.($hint !== '' ? ' aria-describedby="'.e($id).'Hint"' : '').'>'.$hint.'</div>';
            };
            ?>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactBranch">Niederlassung</label><select class="uk-select" id="contactBranch" name="customer_address_id"><option value="">Hauptadresse</option><?php foreach (($branchOptions ?? []) as $branchOption): ?><option value="<?= (int)$branchOption['id'] ?>"<?= selected((string)$selectedBranch, (string)(int)$branchOption['id']) ?>><?= e((string)$branchOption['label']) ?></option><?php endforeach; ?></select></div>
            <?php if ($hasContactColumn('language_code')): ?>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactLanguage">Sprache</label><select class="uk-select" id="contactLanguage" name="language_code" data-country-select="1" data-search-placeholder="Sprache suchen ..." data-empty-text="Keine Sprache gefunden" data-invalid-text="Bitte eine Sprache aus der Liste auswählen."><option value="">Keine Angabe</option><?php foreach (\App\Services\ContactLanguageCatalog::all() as $languageCode => $languageName): ?><option value="<?= e($languageCode) ?>"<?= selected($selectedLanguage, $languageCode) ?>><?= e($languageName) ?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <div class="uk-width-1-1"><label class="uk-form-label" for="contactEmail">E-Mail *</label><input class="uk-input" id="contactEmail" type="email" name="email" value="<?= e((string)$contact['email']) ?>" required></div>
            <?php if ($hasContactColumn('email_2')): ?>
            <div class="uk-width-1-1"><label class="uk-form-label" for="contactEmail2">E-Mail 2</label><input class="uk-input" id="contactEmail2" type="email" name="email_2" value="<?= e((string)($contact['email_2'] ?? '')) ?>"></div>
            <?php endif; ?>
            <?= $phoneField('contactPhone', 'phone', 'Telefon', $contact['phone'] ?? '') ?>
            <?= $phoneField('contactMobile', 'mobile', 'Mobil', $contact['mobile'] ?? '') ?>
            <?php if ($hasContactColumn('phone_private')): ?><?= $phoneField('contactPhonePrivate', 'phone_private', 'Privattelefon', $contact['phone_private'] ?? '') ?><?php endif; ?>
            <?php if ($hasContactColumn('phone_2')): ?><?= $phoneField('contactPhone2', 'phone_2', 'Telefon 2', $contact['phone_2'] ?? '') ?><?php endif; ?>
        </div>
    </section>

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin">
        <div class="w-section-heading"><div><h3 class="uk-margin-remove">Zuständigkeiten</h3><div class="w-small w-muted">Legt fest, in welchen Abläufen dieser Kontakt vorgeschlagen wird.</div></div></div>
        <div class="w-form-check-grid uk-margin-small-top" role="group" aria-label="Kontaktrollen">
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_primary"<?= checked((bool)$contact['is_primary']) ?>> <span>Hauptkontakt</span></label>
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_offer_contact"<?= checked((bool)$contact['is_offer_contact']) ?>> <span>Angebote</span></label>
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="is_invoice_contact"<?= checked((bool)$contact['is_invoice_contact']) ?>> <span>Rechnungen</span></label>
            <?php foreach (\App\Services\CustomerContactAdditionalFields::FLAGS as $flagColumn => $flagLabel): if (!$hasContactColumn($flagColumn)) continue; ?>
            <label class="w-form-check"><input class="uk-checkbox" type="checkbox" name="<?= e($flagColumn) ?>"<?= checked((bool)($contact[$flagColumn] ?? 0)) ?>> <span><?= e($flagLabel) ?></span></label>
            <?php endforeach; ?>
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

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin" data-contact-person-only<?= $personHidden ?>>
        <div class="w-section-heading"><div><h3 class="uk-margin-remove">Details</h3><div class="w-small w-muted">Ergänzende persönliche Angaben zum Ansprechpartner.</div></div></div>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <div class="uk-width-1-3@m">
                <label class="uk-form-label" for="contactBirthday">Geburtstag</label>
                <input class="uk-input" id="contactBirthday" type="date" name="birthday" value="<?= e((string)($contact['birthday'] ?? '')) ?>">
            </div>
        </div>
    </section>

    <section class="uk-card uk-card-default uk-card-body w-card uk-margin">
        <div class="w-section-heading"><div><h3 class="uk-margin-remove">Notizen</h3><div class="w-small w-muted">Interne Informationen und aus CAS übernommene Hinweise.</div></div></div>
        <div class="uk-grid-small uk-margin-small-top" uk-grid>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactNote">Interne Notiz</label><textarea class="uk-textarea" id="contactNote" name="note" rows="6"><?= e((string)$contact['note']) ?></textarea></div>
            <div class="uk-width-1-2@m"><label class="uk-form-label" for="contactCasNotes">Notizen CAS</label><textarea class="uk-textarea" id="contactCasNotes" name="cas_notes" rows="6"><?= e(\App\Services\CustomerProfileService::casNotes($contact['cas_notes'] ?? '')) ?></textarea></div>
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

<?php if ($isEdit && $tlDifferences !== []): ?>
<form id="contactTlDifferenceForm" method="post" action="/system/customer-contact/tl-difference" hidden data-contact-tl-difference-form>
    <?= csrf_field() ?>
    <input type="hidden" name="customer_id" value="<?= (int)$customerId ?>">
    <input type="hidden" name="id" value="<?= (int)$contactId ?>">
</form>
<?php endif; ?>

<?php if ($isEdit): ?>
    <form id="customerContactDeleteForm" method="post" action="/system/customer-contact/delete" onsubmit="return confirm('Ansprechpartner wirklich löschen? Der Kontakt wird archiviert und aus der aktiven Kundenansicht entfernt. Historische Verknüpfungen bleiben erhalten.');">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int)$contactId ?>">
        <input type="hidden" name="customer_id" value="<?= (int)$customerId ?>">
        <input type="hidden" name="return_to" value="customer">
    </form>
<?php endif; ?>

<?php if ($isEdit): ?>
    <section class="uk-card uk-card-default uk-card-body w-card uk-margin">
        <div class="w-section-heading">
            <div>
                <h3 class="uk-margin-remove">Microsoft-Adressbuch</h3>
                <div class="w-small w-muted">Wird beim Speichern mit Outlook synchronisiert. Bei belegter Synchronisierung oder Übertragungsfehlern wird der Abgleich im Hintergrund wiederholt.</div>
            </div>
            <span class="uk-label <?= e((string)($addressBookStateClasses[$addressBookState] ?? '')) ?>"><?= e((string)($addressBookStateLabels[$addressBookState] ?? 'Unbekannt')) ?></span>
        </div>
        <dl class="uk-description-list uk-description-list-divider w-address-book-definitions uk-margin-small-top">
            <div><dt>Telefon Arbeit</dt><dd>Telefon und Telefon 2 des Ansprechpartners</dd></div>
            <div><dt>Mobiltelefon</dt><dd>Mobilnummer des Ansprechpartners</dd></div>
            <div><dt>Telefon privat</dt><dd>Privattelefon des Ansprechpartners</dd></div>
            <div><dt>E-Mail</dt><dd>E-Mail und E-Mail 2 des Ansprechpartners</dd></div>
            <div><dt>Adresse</dt><dd>Hauptadresse einschließlich Bundesland des zugeordneten Unternehmens, soweit gepflegt</dd></div>
            <div><dt>Webseite</dt><dd>Webseite des zugeordneten Unternehmens, soweit gepflegt</dd></div>
            <div><dt>Geburtstag</dt><dd>Geburtstag des Ansprechpartners, sobald das Feld in WeConnect verfügbar und gepflegt ist</dd></div>
            <div><dt>Interne Notiz</dt><dd>Interne Notiz des Ansprechpartners und direkter Link zum Unternehmen in WeConnect</dd></div>
            <div><dt>Herkunft</dt><dd>Microsoft-Kategorie „WeConnect Kontakt“</dd></div>
        </dl>
        <?php if (($addressBook['synced_at'] ?? '') !== ''): ?>
            <div class="w-small w-muted uk-margin-small-top">Zuletzt synchronisiert: <?= e(date('d.m.Y H:i', strtotime((string)$addressBook['synced_at']))) ?> Uhr</div>
        <?php endif; ?>
        <div class="uk-margin-small-top">
            <?php if (empty($addressBook['eligible'])): ?>
                <div class="uk-alert-primary" uk-alert>Die Kontaktsynchronisierung wird ausschließlich für den Kundenbetreuer ausgeführt, dem dieses Unternehmen als „Kundenbetreuer Standard“ zugeordnet ist.</div>
            <?php elseif (!empty($addressBook['available'])): ?>
                <form method="post" action="/system/customer-contact/address-book-sync">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$contactId ?>">
                    <input type="hidden" name="customer_id" value="<?= (int)$customerId ?>">
                    <button class="uk-button uk-button-default" type="submit"><span uk-icon="refresh"></span> Synchronisierung einreihen</button>
                    <?php if ($addressBookEmail !== ''): ?><span class="w-small w-muted uk-margin-small-left">Konto: <?= e($addressBookEmail) ?></span><?php endif; ?>
                </form>
            <?php else: ?>
                <a class="uk-button uk-button-default" href="<?= e($addressBookConnectUrl) ?>"><span uk-icon="microsoft"></span> <?= !empty($addressBook['connected']) ? 'Adressbuch-Zugriff freigeben' : 'Microsoft-Konto verbinden' ?></a>
                <div class="w-small w-muted uk-margin-small-top">Microsoft fragt gezielt nach der Berechtigung zum Lesen und Schreiben Ihrer persönlichen Kontakte.</div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<style>
.w-page-context{margin-bottom:18px;padding:16px 18px;border:1px solid var(--w-border,#dfe5ea);border-radius:12px;background:var(--w-surface,#fff)}
.w-section-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
.w-sticky-form-actions{position:sticky;bottom:12px;z-index:10;display:flex;justify-content:flex-end;gap:10px;margin-top:18px;padding:12px;border:1px solid var(--w-border,#dfe5ea);border-radius:12px;background:rgba(255,255,255,.96);box-shadow:0 8px 24px rgba(20,35,50,.12);backdrop-filter:blur(8px)}
.w-contact-delete-action{margin-right:auto}
.w-address-book-definitions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 24px}
.w-address-book-definitions>div{margin:0!important;padding:8px 0!important}
.w-address-book-definitions dt{font-weight:700}
.w-address-book-definitions dd{margin:2px 0 0;color:var(--w-muted,#667085)}
@media(max-width:640px){.w-sticky-form-actions{position:static;flex-direction:column-reverse}.w-sticky-form-actions .uk-button,.w-sticky-form-actions .wc-button{width:100%}.w-contact-delete-action{margin-right:0}}
@media(max-width:640px){.w-address-book-definitions{grid-template-columns:1fr}}
</style>

<script src="/assets/admin/offer-contact-signature-parser.js?v=a4d6098c1a73" defer></script>
<?php if ($functionMailboxAvailable): ?><script src="/assets/admin/customer-contact-function-mailbox.js?v=<?= e(substr((string)@hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/customer-contact-function-mailbox.js'), 0, 16)) ?>" defer></script><?php endif; ?>
<?php if ($isEdit && ($tlDifferences !== [] || $tlDifferenceStatus !== '')): $tlAssetBase = dirname(__DIR__, 3).'/public/assets/admin/customer-contact-tl-differences'; ?>
<link rel="stylesheet" href="/assets/admin/customer-contact-tl-differences.css?v=<?= e(substr((string)@hash_file('sha256', $tlAssetBase.'.css'), 0, 16)) ?>">
<script src="/assets/admin/customer-contact-tl-differences.js?v=<?= e(substr((string)@hash_file('sha256', $tlAssetBase.'.js'), 0, 16)) ?>" defer></script>
<?php endif; ?>
<?php \page_end(); ?>
