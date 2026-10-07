<?php
declare(strict_types=1);

page_start('Kundenmail schreiben', 'Mail-Lead zuerst als Entwurf speichern und anschließend bewusst über WeConnect versenden.');
$backUrl = \App\Tenancy\LeadRequestContext::url($parentLeadId > 0 ? '/system/leads/show?id='.(int)$parentLeadId : '/system/leads');
?>
<link rel="stylesheet" href="/assets/admin/leads.css?v=16">
<link rel="stylesheet" href="/vendor/jodit/jodit.min.css">
<?php if (isset($_GET['draft_saved'])): ?><div class="uk-alert-success" uk-alert><strong>Mail-Lead gespeichert.</strong><br>Der Entwurf wurde noch nicht versendet. Prüfen Sie die Angaben und lösen Sie den Versand mit „Mail jetzt senden“ separat aus.</div><?php endif; ?>
<?php if (isset($_GET['test_mail_sent'])): ?><div class="uk-alert-success" uk-alert><strong>Testmail gesendet.</strong><br>Die Testmail wurde ausschließlich an <?= e($testRecipientEmail) ?> gesendet. Der Kundenmail-Entwurf bleibt offen und unversendet.</div><?php endif; ?>
<?php if (!empty($_GET['document_error'])): ?><div class="uk-alert-warning" uk-alert><?= e((string)$_GET['document_error']) ?></div><?php endif; ?>
<?php if ($formError !== ''): ?><div class="uk-alert-danger" uk-alert><strong>Mail konnte nicht versendet werden.</strong><br><?= e($formError) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data" class="w-form-panel" autocomplete="off" data-lead-mail-compose>
    <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?>
    <input type="hidden" name="mail_lead_id" value="<?= (int)$mailLeadId ?>">
    <input type="hidden" name="parent_lead_id" value="<?= (int)$parentLeadId ?>">
    <div class="w-actionbar">
        <div>
            <h2 class="w-card-title">Mail an Kunden schreiben</h2>
            <p class="w-card-subtitle"><?= $mailLeadId > 0 ? 'Gespeicherter Mail-Lead #'.(int)$mailLeadId.' · noch nicht versendet' : 'Unternehmen und Ansprechpartner bestimmen den Empfänger. Zuerst wird ein Mail-Lead-Entwurf angelegt.' ?></p>
        </div>
        <div class="w-actions">
            <a class="wc-button wc-button--ghost" href="<?= e($backUrl) ?>"><span uk-icon="arrow-left"></span> Zurück</a>
            <a class="wc-button wc-button--secondary" href="<?= e(\App\Tenancy\LeadRequestContext::url('/system/settings/mail-templates')) ?>"><span uk-icon="settings"></span> Standardtext</a>
        </div>
    </div>

    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-2@m">
            <label for="leadMailCustomerSearch">Kunde *</label>
            <div class="w-outlook-live-field">
                <div class="uk-inline uk-width-1-1"><span class="uk-form-icon" uk-icon="search"></span><input class="uk-input" type="search" id="leadMailCustomerSearch" value="<?= e($selectedCustomerLabel) ?>" placeholder="Unternehmen suchen …" autocomplete="off" aria-autocomplete="list" aria-controls="leadMailCustomerResults" required></div>
                <input type="hidden" name="customer_id" id="leadMailCustomerId" value="<?= (int)$selectedCustomerId ?>">
                <div class="w-lead-live-results" id="leadMailCustomerResults" role="listbox"></div>
            </div>
        </div>
        <div class="uk-width-1-2@m">
            <label for="leadMailContactSearch">Ansprechpartner mit E-Mail-Adresse *</label>
            <div class="w-outlook-live-field">
                <div class="uk-inline uk-width-1-1"><span class="uk-form-icon" uk-icon="user"></span><input class="uk-input" type="search" id="leadMailContactSearch" value="<?= e($selectedContactLabel) ?>" placeholder="Ansprechpartner suchen …" autocomplete="off" aria-autocomplete="list" aria-controls="leadMailContactResults"<?= $selectedCustomerId < 1 ? ' disabled' : '' ?> required></div>
                <input type="hidden" name="customer_contact_id" id="leadMailContactId" value="<?= (int)$selectedContactId ?>">
                <div class="w-lead-live-results" id="leadMailContactResults" role="listbox"></div>
            </div>
            <div class="w-small w-muted uk-margin-small-top">Es können nur Ansprechpartner mit gültiger E-Mail-Adresse übernommen werden.</div>
        </div>

        <div class="uk-width-1-1">
            <label for="leadMailOfferSearch">Bezugnahme auf Angebot (optional) · Livesuche</label>
            <div class="w-outlook-live-field">
                <input class="uk-input" type="search" id="leadMailOfferSearch" value="<?= e($selectedOfferLabel) ?>" placeholder="Angebotsnummer oder Titel suchen …" autocomplete="off" aria-autocomplete="list" aria-controls="leadMailOfferResults"<?= $selectedCustomerId < 1 ? ' disabled' : '' ?>>
                <input type="hidden" name="offer_id" id="leadMailOfferId" value="<?= (int)$selectedOfferId ?>">
                <div class="w-lead-live-results" id="leadMailOfferResults" role="listbox"></div>
            </div>
            <button type="button" class="wc-button wc-button--ghost uk-margin-small-top" id="leadMailOfferClear"<?= $selectedOfferId < 1 ? ' hidden' : '' ?>>Angebotsbezug entfernen</button>
            <div class="w-small w-muted uk-margin-small-top">Der Mail-Lead wird dem ausgewählten Angebot dieses Kunden zugeordnet. Für die Angebotsnummer im Nachrichtentext können Sie {offer.number} verwenden.</div>
        </div>

        <div class="uk-width-1-1"><?= \App\Views\M365MailboxRenderer::senderSelect($senderOptions, $senderSelected) ?></div>
        <div class="uk-width-1-2@m"><label for="leadMailCc">CC</label><textarea class="uk-textarea" id="leadMailCc" name="cc_email" rows="2" data-editorjs="off" data-plain-text="1" placeholder="cc@firma.at; weitere@firma.at"><?= e($ccDefault) ?></textarea><div class="w-small w-muted uk-margin-small-top">Mehrere Adressen mit Komma, Semikolon oder Zeilenumbruch trennen.</div></div>
        <div class="uk-width-1-2@m"><label for="leadMailBcc">BCC</label><textarea class="uk-textarea" id="leadMailBcc" name="bcc_email" rows="2" data-editorjs="off" data-plain-text="1" placeholder="bcc@firma.at; weitere@firma.at"><?= e($bccDefault) ?></textarea><div class="w-small w-muted uk-margin-small-top">BCC bleibt für die übrigen Empfänger unsichtbar. Das zentrale Archiv-BCC wird zusätzlich ergänzt.</div></div>
        <div class="uk-width-1-1"><label for="leadExternalSubject">Betreff *</label><input class="uk-input" id="leadExternalSubject" name="subject" value="<?= e($subjectDefault) ?>" required></div>
        <div class="uk-width-1-1"><label for="leadExternalBody">Nachricht *</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" id="leadExternalBody"<?= \App\Services\EditorVariableCatalogService::attributes('lead') ?> name="body" rows="12" data-editorjs="off"><?= e($bodyDefault) ?></textarea><div class="w-small w-muted uk-margin-small-top">Rich-Text-Editor wie im Newsletterbereich. Der Standardtext wird unter <a href="<?= e(\App\Tenancy\LeadRequestContext::url('/system/settings/mail-templates')) ?>">Einstellungen → Mailvorlagen → Benutzer & Leads</a> gepflegt.</div></div>

        <div class="uk-width-1-2@m">
            <label for="leadMailDocuments">Anhänge</label>
            <input class="uk-input" type="file" id="leadMailDocuments" name="documents[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.zip,.doc,.docx,.xls,.xlsx,.eml">
            <div class="w-small w-muted uk-margin-small-top">Optional, maximal 20 MB je Datei. Die versendeten Anhänge werden beim Mail-Lead gespeichert.</div>
            <?php if ($draftDocuments): ?><div class="uk-margin-small-top"><strong>Bereits am Entwurf:</strong><ul class="uk-list uk-list-small"><?php foreach ($draftDocuments as $document): ?><li><span uk-icon="attachment"></span> <?= e((string)$document['original_name']) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        </div>
        <div class="uk-width-1-2@m">
            <label>Signatur</label>
            <div class="w-soft uk-padding-small"><div class="w-small w-muted uk-margin-small-bottom">Die zentrale Signatur des angemeldeten Benutzers wird automatisch angefügt.</div><div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px"><?= $signaturePreview ?></div></div>
        </div>
    </div>

    <div class="uk-margin-top uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px">
        <span class="w-small w-muted"><span uk-icon="check"></span> Speichern versendet noch keine Nachricht.<?php if ($mailLeadId > 0): ?> Testempfänger: <?= $testRecipientEmail !== '' ? e($testRecipientEmail) : 'keine gültige Benutzer-E-Mail hinterlegt' ?>.<?php endif; ?></span>
        <div class="wc-actions">
            <button class="wc-button wc-button--secondary" type="submit" name="mail_action" value="save"><span uk-icon="check"></span> Entwurf speichern</button>
            <?php if ($mailLeadId > 0): ?>
                <button class="wc-button wc-button--secondary" type="submit" name="mail_action" value="test"<?= $testRecipientEmail === '' ? ' disabled title="Beim angemeldeten Benutzer fehlt eine gültige E-Mail-Adresse."' : '' ?> onclick="return confirm('Testmail ausschließlich an Ihre Benutzer-E-Mail senden? Der Kundenmail-Entwurf bleibt unversendet.');"><span uk-icon="user"></span> Testmail an mich</button>
                <button class="wc-button wc-button--primary" type="submit" name="mail_action" value="send" onclick="return confirm('Diese Kundenmail jetzt über WeConnect versenden?');"><span uk-icon="mail"></span> Mail jetzt senden</button>
            <?php endif; ?>
        </div>
    </div>
</form>
<script src="/vendor/jodit/jodit.min.js"></script>
<script src="/assets/admin/lead-mail-compose.js?v=<?= substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/lead-mail-compose.js'),0,16) ?>"></script>
<?php page_end(); ?>
