<?php
/** @var array<string,mixed> $tender */
/** @var array<int,array<string,mixed>> $documents */
/** @var array<int,array<string,mixed>> $customerRecipients */
/** @var array<int,array<string,mixed>> $internalRecipients */
/** @var string $subjectDefault */
/** @var string $bodyDefault */
/** @var int $expiresAt */

$id = (int)($tender['id'] ?? 0);
\page_start('Ergebnisdokumente senden', (string)($tender['title'] ?? ''));
?>
<style>
.w-tender-recipient-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.w-tender-recipient-option{display:flex;gap:10px;align-items:flex-start;border:1px solid rgba(17,20,41,.10);border-radius:12px;background:#fff;padding:10px 12px}.w-tender-recipient-option input{margin-top:4px}.w-tender-recipient-option strong{display:block;color:#111429;line-height:1.2}.w-tender-recipient-option span{display:block;color:#667085;font-size:.82rem;overflow-wrap:anywhere}.w-tender-recipient-option em{display:block;color:#667085;font-size:.76rem;font-style:normal;margin-top:2px}.w-tender-doc-preview{display:grid;gap:7px}@media(max-width:760px){.w-tender-recipient-grid{grid-template-columns:1fr}}
</style>

<div class="w-actionbar">
    <div>
        <h2 class="w-card-title uk-margin-remove">Ergebnisdokumente dem Kunden senden</h2>
        <p class="w-card-subtitle uk-margin-small-top"><?= \e((string)($tender['customer_name'] ?? '')) ?> · <?= \e((string)($tender['title'] ?? '')) ?></p>
    </div>
    <div class="w-actions">
        <a class="uk-button uk-button-default" href="/system/tenders/show?id=<?= $id ?>"><span uk-icon="arrow-left"></span> Zur Ausschreibung</a>
        <a class="uk-button uk-button-default" href="/system/settings/mail-templates#tender-final-documents-template"><span uk-icon="file-text"></span> Vorlage bearbeiten</a>
    </div>
</div>

<?php if (!$documents): ?>
    <div class="uk-alert-warning" uk-alert>Es sind keine Ergebnisdokumente vorhanden. Der Versand ist erst mit mindestens einem Dokument möglich.</div>
<?php endif; ?>

<form method="post" action="/system/tenders/send-final-documents" class="w-form-panel">
    <?= \csrf_field() ?>
    <input type="hidden" name="tender_id" value="<?= $id ?>">
    <input type="hidden" name="mail_form" value="1">
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-2@m">
            <div class="uk-card uk-card-default uk-card-body w-card">
                <h3 class="w-card-title">Kundenkontakte</h3>
                <p class="w-card-subtitle">Diese Empfänger erhalten den Link zur Downloadseite.</p>
                <?php if (!$customerRecipients): ?>
                    <div class="w-empty">Keine Kundenkontakte mit gültiger E-Mail vorhanden.</div>
                <?php else: ?>
                    <div class="w-tender-recipient-grid uk-margin-top">
                        <?php foreach ($customerRecipients as $recipient): ?>
                            <label class="w-tender-recipient-option">
                                <input class="uk-checkbox" type="checkbox" name="customer_recipients[]" value="<?= \e((string)$recipient['email']) ?>"<?= !empty($recipient['default']) ? ' checked' : '' ?>>
                                <span><strong><?= \e((string)$recipient['label']) ?></strong><span><?= \e((string)$recipient['email']) ?></span><em><?= \e((string)$recipient['source']) ?><?= !empty($recipient['default']) ? ' · Standardempfänger' : '' ?></em></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="uk-width-1-2@m">
            <div class="uk-card uk-card-default uk-card-body w-card">
                <h3 class="w-card-title">Interne Kontakte</h3>
                <p class="w-card-subtitle">Ausgewählte interne Kontakte werden in CC gesetzt.</p>
                <?php if (!$internalRecipients): ?>
                    <div class="w-empty">Keine internen Kontakte mit gültiger E-Mail vorhanden.</div>
                <?php else: ?>
                    <div class="w-tender-recipient-grid uk-margin-top">
                        <?php foreach ($internalRecipients as $recipient): ?>
                            <label class="w-tender-recipient-option">
                                <input class="uk-checkbox" type="checkbox" name="internal_recipients[]" value="<?= \e((string)$recipient['email']) ?>"<?= !empty($recipient['default']) ? ' checked' : '' ?>>
                                <span><strong><?= \e((string)$recipient['label']) ?></strong><span><?= \e((string)$recipient['email']) ?></span><em><?= \e((string)$recipient['source']) ?><?= !empty($recipient['default']) ? ' · Standard-CC' : '' ?></em></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="uk-width-1-1">
            <div class="uk-card uk-card-default uk-card-body w-card">
                <h3 class="w-card-title">Nachricht</h3>
                <div class="uk-grid-small" uk-grid>
                    <div class="uk-width-1-1"><label>Betreff *</label><input class="uk-input" name="subject" value="<?= \e($subjectDefault) ?>" required></div>
                    <div class="uk-width-1-1"><label>Mailtext *</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" name="body"<?= \App\Services\EditorVariableCatalogService::attributes('tender-documents') ?> rows="12" data-editorjs="on" data-editor-type="mail" required><?= \e($bodyDefault) ?></textarea><div class="w-small w-muted uk-margin-small-top">Die Standardvorlage wird unter <a href="/system/settings/mail-templates#tender-final-documents-template">Einstellungen → Mailvorlagen → Ausschreibungen</a> gepflegt. Der signierte Downloadlink ist gültig bis <?= \e(date('d.m.Y H:i', $expiresAt)) ?>.</div></div>
                </div>
            </div>
        </div>
        <div class="uk-width-1-1">
            <div class="uk-card uk-card-default uk-card-body w-card">
                <h3 class="w-card-title">Ergebnisdokumente</h3>
                <div class="w-tender-doc-preview">
                    <?php if (!$documents): ?><div class="w-empty">Keine Ergebnisdokumente vorhanden.</div><?php endif; ?>
                    <?php foreach ($documents as $document): ?>
                        <div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong><?= \e((string)$document['original_name']) ?></strong><div class="w-small w-muted"><?= number_format(((int)($document['size_bytes'] ?? 0)) / 1024, 1, ',', '.') ?> KB</div></div></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="uk-margin-top uk-flex uk-flex-right uk-grid-small" uk-grid>
        <div><a class="uk-button uk-button-default" href="/system/tenders/show?id=<?= $id ?>">Abbrechen</a></div>
        <div><button class="uk-button w-primary" type="submit"<?= !$documents || !$customerRecipients ? ' disabled' : '' ?>><span uk-icon="mail"></span> Ergebnisdokumente senden</button></div>
    </div>
</form>
<?php \page_end(); ?>
