<?php declare(strict_types=1);
$contactFormIsDeleted = !empty($contactForm['deleted_at']);
$contactFormLinkedUsers = $linkedUsersByContact[(int)($contactForm['id'] ?? 0)] ?? [];
$contactFormLinkedUser = $contactFormLinkedUsers[0] ?? null;
$contactFormLinkedUserSignature = $contactFormLinkedUser ? \App\Services\OfferSignatureService::userPlain($contactFormLinkedUser) : '';
$assignedArea=$responsibilityMatrix['hierarchy']['assignments'][(int)($contactForm['department_id']??0)]??null;
$hierarchyAreaNames=array_column($responsibilityMatrix['hierarchy']['areas'],'name','id');
$fieldValue = static fn(string $key): string => e((string)($contactForm[$key] ?? ''));
?>
<details id="contact-editor" class="wc-contact-editor wc-accordion"<?= $contactEditorOpen ? ' open' : '' ?>>
    <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="user" aria-hidden="true"></span><span class="wc-accordion__title"><?= !empty($contactForm['id']) ? 'Ansprechpartner: '.e(\App\Services\PersonNameService::admin($contactForm)) : 'Ansprechpartner anlegen' ?></span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
    <div class="wc-accordion__body">
    <form method="post" action="<?= e('/system/settings/contacts'.$contactTenantSuffix) ?>" enctype="multipart/form-data" class="wc-contact-editor-form">
        <?= csrf_field().$contactTenantFields ?><input type="hidden" name="revision" value="<?= (int)($contactForm['revision']??0) ?>">
        <input type="hidden" name="action" value="save_contact">
        <input type="hidden" name="id" value="<?= (int)$contactForm['id'] ?>">
        <input type="hidden" name="name" value="<?= e(\App\Services\PersonNameService::display((string)($contactForm['first_name'] ?? ''),(string)($contactForm['last_name'] ?? ''),(string)($contactForm['name'] ?? ''))) ?>">
        <input type="hidden" name="role_title" value="<?= $fieldValue('role_title') ?>">
        <?php if ($contactFormIsDeleted): ?><div class="uk-alert-warning" uk-alert>Dieser Ansprechpartner ist gelöscht. Korrekturen der Stammdaten aktivieren ihn nicht erneut.</div><?php endif; ?>
        <section class="wc-section">
            <div class="wc-section__header"><h3 class="wc-section__heading">Person &amp; Kontakt</h3></div>
            <div class="wc-section__body wc-form-grid">
                <div class="wc-field wc-form-grid__third"><label for="contactSalutation">Anrede</label><select id="contactSalutation" class="uk-select" name="salutation"><option value=""></option><?php foreach (['frau'=>'Frau','herr'=>'Herr','divers'=>'Divers'] as $value=>$label): ?><option value="<?= $value ?>"<?= selected((string)($contactForm['salutation'] ?? ''),$value) ?>><?= $label ?></option><?php endforeach; ?></select></div>
                <div class="wc-field wc-form-grid__third"><label for="contactFirstName">Vorname</label><input id="contactFirstName" class="uk-input" name="first_name" value="<?= $fieldValue('first_name') ?>" required></div>
                <div class="wc-field wc-form-grid__third"><label for="contactLastName">Nachname</label><input id="contactLastName" class="uk-input" name="last_name" value="<?= $fieldValue('last_name') ?>" required></div>
                <div class="wc-field wc-form-grid__third"><label for="contactEmail">E-Mail</label><input id="contactEmail" class="uk-input" type="email" name="email" value="<?= $fieldValue('email') ?>"></div>
                <div class="wc-field wc-form-grid__third">
                    <div class="uk-flex uk-flex-between uk-flex-middle">
                        <label for="contactEmailSecondary">Zweite E-Mail-Adresse</label>
                        <button type="button" class="uk-icon-link uk-flex-none" uk-icon="info" aria-label="Hinweis zur zweiten E-Mail-Adresse" title="Optional: persönliche Adresse für den eindeutigen Kontaktlink, wenn die erste Adresse gemeinsam genutzt wird." uk-tooltip="pos: top-right"></button>
                    </div>
                    <input id="contactEmailSecondary" class="uk-input" type="email" name="email_secondary" maxlength="180" value="<?= $fieldValue('email_secondary') ?>">
                </div>
                <div class="wc-field wc-form-grid__third wc-contact-phone"><label for="contactPhone">Telefon</label><input id="contactPhone" class="uk-input" type="tel" name="phone" value="<?= $fieldValue('phone') ?>"></div>
                <div class="wc-field wc-form-grid__third"><label for="contactMobile">Mobil</label><input id="contactMobile" class="uk-input" type="tel" name="mobile" value="<?= $fieldValue('mobile') ?>"></div>
            </div>
        </section>
        <section class="wc-section">
            <div class="wc-section__header"><h3 class="wc-section__heading">Zuordnung &amp; Funktion</h3></div>
            <div class="wc-section__body wc-form-grid">
                <?php if ($responsibilityMatrix['hierarchy']['ready']): ?>
                <div class="wc-field wc-form-grid__third">
                    <div class="uk-flex uk-flex-between uk-flex-middle">
                        <label for="contactAreaDerived">Bereich der Abteilung</label>
                        <button type="button" class="uk-icon-link uk-flex-none" uk-icon="info" aria-label="Hinweis zum Bereich der Abteilung" title="Wird über die Abteilung festgelegt." uk-tooltip="pos: top-right"></button>
                    </div>
                    <input id="contactAreaDerived" class="uk-input" value="<?= e((string)($hierarchyAreaNames[(int)($assignedArea['area_id']??0)]??'Noch nicht zugeordnet')) ?>" disabled>
                    <input type="hidden" name="area_id" value="<?= $fieldValue('area_id') ?>">
                </div>
                <?php else: ?>
                <div class="wc-field wc-form-grid__third"><label for="contactArea">Standardbereich (bisherige Zuordnung)</label><select id="contactArea" class="uk-select" name="area_id"><option value="">Kein Bereich</option><?php foreach ($contactAreas as $area): ?><option value="<?= (int)$area['id'] ?>"<?= selected($contactForm['area_id'] ?? 0,$area['id']) ?>><?= e($area['name']) ?></option><?php endforeach; ?></select></div>
                <?php endif; ?>
                <div class="wc-field wc-form-grid__third"><label for="contactDepartment">Hauptabteilung</label><select id="contactDepartment" class="uk-select" name="department_id"><option value="">Keine Abteilung</option><?php foreach ($activeDepartments as $department): ?><option data-department-area="<?= e((string)($hierarchyAreaNames[(int)($responsibilityMatrix['hierarchy']['assignments'][(int)$department['id']]['area_id']??0)]??'Noch nicht zugeordnet')) ?>" value="<?= (int)$department['id'] ?>"<?= selected($contactForm['department_id'] ?? 0,$department['id']) ?>><?= e($department['name']) ?></option><?php endforeach; ?></select></div>
                <div class="wc-field wc-form-grid__third"><label for="contactRole">Rolle</label><select id="contactRole" class="uk-select" name="role_id"><option value="">Keine Rolle</option><?php foreach ($contactRoles as $role): ?><option value="<?= (int)$role['id'] ?>"<?= selected($contactForm['role_id'] ?? 0,$role['id']) ?>><?= e($role['name']) ?></option><?php endforeach; ?></select></div>
                <div class="wc-field wc-form-grid__third"><label for="contactFunction">Funktion</label><input id="contactFunction" class="uk-input" name="function_title" value="<?= e((string)($contactForm['function_title'] ?? $contactForm['role_title'] ?? '')) ?>" placeholder="z. B. Produktspezialistin"></div>
                <div class="wc-field wc-form-grid__third"><label for="contactSort">Sortierung</label><input id="contactSort" class="uk-input" type="number" name="sort_order" value="<?= $fieldValue('sort_order') ?>"></div>
                <div class="wc-form-grid__full wc-contact-options">
                    <label><input class="uk-checkbox" type="checkbox" name="is_active"<?= checked((bool)$contactForm['is_active']) ?>> Aktiv</label>
                    <label><input class="uk-checkbox" type="checkbox" name="is_processor"<?= checked((bool)$contactForm['is_processor']) ?>> Innendienst</label>
                    <label><input class="uk-checkbox" type="checkbox" name="is_sales"<?= checked((bool)$contactForm['is_sales']) ?>> Kundenbetreuer</label>
                </div>
            </div>
        </section>
        <?php require __DIR__.'/contact-department-assignments.php'; ?>
        <details id="contact-pdf-settings" class="wc-contact-extra wc-accordion">
            <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="file-edit" aria-hidden="true"></span><span class="wc-accordion__title">PDF, Foto &amp; Signatur</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
            <div class="wc-accordion__body">
            <div class="wc-contact-options"><label><input class="uk-checkbox" type="checkbox" name="show_on_pdf_default"<?= checked((bool)($contactForm['show_on_pdf_default'] ?? 1)) ?>> Standardmäßig im PDF anzeigen</label></div>
            <div class="wc-form-grid">
                <div class="wc-field wc-form-grid__full">
                    <?php if ($contactFormLinkedUser && !isset($contactTenant)): ?>
                        <label for="contactUserSignature">Signatur des verknüpften Benutzers</label>
                        <textarea id="contactUserSignature" class="uk-textarea" rows="4" readonly><?= e($contactFormLinkedUserSignature !== '' ? $contactFormLinkedUserSignature : 'Keine Signatur im Benutzerprofil hinterlegt.') ?></textarea>
                        <input type="hidden" name="signature_text" value="<?= $fieldValue('signature_text') ?>">
                        <p class="wc-field__help">Für Angebote und Mailvariablen wird die Signatur von <?= e(\App\Services\PersonNameService::admin($contactFormLinkedUser) ?: (string)($contactFormLinkedUser['email'] ?? 'verknüpftem Benutzer')) ?> verwendet.</p>
                    <?php else: ?>
                        <label for="contactSignature">Signaturtext</label><textarea id="contactSignature" class="uk-textarea" name="signature_text" rows="4"<?= isset($contactTenant) ? ' data-editorjs="on"'.\App\Services\EditorVariableCatalogService::attributes([['token'=>'{company.name}','label'=>'Unternehmen','group'=>'Mandant'],['token'=>'{company.phone}','label'=>'Telefon des Unternehmens','group'=>'Mandant'],['token'=>'{company.email}','label'=>'E-Mail des Unternehmens','group'=>'Mandant']]) : '' ?>><?= $fieldValue('signature_text') ?></textarea>
                        <p class="wc-field__help"><?= isset($contactTenant)?'Eigene Signatur dieses Mandanten.':'Wird verwendet, solange kein Benutzer mit eigener Signatur verknüpft ist.' ?></p>
                    <?php endif; ?>
                </div>
                <div class="wc-field"><label for="contactPhoto">Foto</label><input id="contactPhoto" class="uk-input" type="file" name="photo_file" accept="image/png,image/jpeg,image/webp,image/svg+xml"><div><p class="wc-field__help">JPG, PNG, WEBP oder SVG.</p>
                    <input type="hidden" name="existing_photo_path" value="<?= $fieldValue('photo_path') ?>">
                    <?php if (!empty($contactForm['photo_path'])): ?><img class="wc-contact-photo" src="/system/offers/contact-asset?id=<?= (int)$contactForm['id'] ?>&amp;type=photo" alt="Aktuelles Foto"><?php endif; ?></div>
                </div>
                <div class="wc-field"><label for="contactSignatureFile">Unterschrift als SVG</label><input id="contactSignatureFile" class="uk-input" type="file" name="signature_svg_file" accept="image/svg+xml,.svg"><div><p class="wc-field__help">Wird im PDF über den Kontaktdaten angezeigt.</p>
                    <input type="hidden" name="existing_signature_svg_path" value="<?= $fieldValue('signature_svg_path') ?>">
                    <?php if (!empty($contactForm['signature_svg_path'])): ?><img class="wc-contact-signature" src="/system/offers/contact-asset?id=<?= (int)$contactForm['id'] ?>&amp;type=signature" alt="Aktuelle Unterschrift"><?php endif; ?></div>
                </div>
                <div class="wc-field"><label for="contactSignatureHeight">Höhe im PDF (mm)</label><input id="contactSignatureHeight" class="uk-input" type="number" min="4" max="50" step="0.5" name="signature_height_mm" value="<?= e(number_format(\App\Views\OfferSignatureRenderer::graphicHeightMm($contactForm),1,'.','')) ?>"></div>
                <div class="wc-field"><label for="contactSignatureOffset">Versatz nach oben (mm)</label><input id="contactSignatureOffset" class="uk-input" type="number" min="0" max="30" step="0.5" name="signature_offset_y_mm" value="<?= e(number_format(\App\Views\OfferSignatureRenderer::graphicOffsetMm($contactForm),1,'.','')) ?>"></div>
            </div>
            </div>
        </details>
        <div class="w-actions wc-contact-save"><a class="uk-button uk-button-default" href="#contact-list">Zur Ansprechpartnerliste</a><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Ansprechpartner speichern</button></div>
    </form>
    <?php if ((int)$contactForm['id'] > 0 && current_user_is_superadmin() && !$contactFormIsDeleted): ?>
        <form method="post" action="<?= e('/system/settings/contacts'.$contactTenantSuffix) ?>" class="wc-contact-delete" onsubmit="return confirm(&quot;Ansprechpartner wirklich löschen? Er steht danach für neue Angebote nicht mehr zur Verfügung. Historische Zuordnungen bleiben erhalten.&quot;);">
            <?= csrf_field().$contactTenantFields ?><input type="hidden" name="revision" value="<?= (int)($contactForm['revision']??0) ?>"><input type="hidden" name="action" value="delete_contact"><input type="hidden" name="id" value="<?= (int)$contactForm['id'] ?>"><button class="uk-button uk-button-danger uk-button-small" type="submit"><span uk-icon="trash"></span> Ansprechpartner löschen</button>
        </form>
    <?php endif; ?>
    </div>
</details>
