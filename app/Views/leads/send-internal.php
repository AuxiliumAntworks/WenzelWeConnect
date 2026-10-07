<?php
declare(strict_types=1);

page_start('Lead intern senden', 'PDF-Bericht und Lead-Dokumente intern weiterleiten.');
?>
<style>
.w-recipient-toolbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:8px 0 12px}.w-recipient-search{max-width:420px}.w-recipient-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:7px;max-height:310px;overflow:auto;border:1px solid rgba(17,20,41,.10);border-radius:14px;background:#fff;padding:10px}.w-recipient-name{display:flex;gap:8px;align-items:center;border:1px solid rgba(17,20,41,.08);border-radius:11px;padding:8px 10px;background:#fff;cursor:pointer}.w-recipient-name:hover{border-color:rgba(130,188,33,.65);background:#fbfdf8}.w-recipient-name span{font-weight:600;color:#111429}.w-recipient-name[hidden]{display:none!important}.w-recipient-manual{margin-top:12px}
</style>
<form method="post" class="w-form-panel" autocomplete="off">
    <?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?>
    <input type="hidden" name="lead_id" value="<?= (int) $leadId ?>">
    <div class="w-actionbar">
        <div><h2 class="w-card-title"><?= e((string) $lead['subject']) ?></h2><p class="w-card-subtitle"><?= e((string) $lead['customer_name']) ?></p></div>
        <div class="w-actions"><a class="uk-button uk-button-default" href="<?= e(\App\Tenancy\LeadRequestContext::url('/system/leads/show?id='.$leadId)) ?>">Zurück</a><a class="uk-button uk-button-default" href="<?= e(\App\Tenancy\LeadRequestContext::url('/system/settings/mail-templates#lead-internal-mail-template')) ?>"><span uk-icon="settings"></span> Mailvorlage</a></div>
    </div>
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-1"><?= \App\Views\M365MailboxRenderer::senderSelect($senderOptions, $senderSelected) ?></div>
        <div class="uk-width-1-1"><label>Empfänger aus Ansprechpartnern *</label>
            <?php if ($contactRecipients): ?>
                <div class="w-recipient-toolbar"><input class="uk-input w-recipient-search" type="search" placeholder="Ansprechpartner suchen ..." data-recipient-search><button type="button" class="uk-button uk-button-default uk-button-small" data-recipient-select-all>Alle sichtbaren auswählen</button><button type="button" class="uk-button uk-button-default uk-button-small" data-recipient-clear>Auswahl löschen</button></div>
                <div class="w-recipient-list">
                    <?php foreach (\App\Services\PersonNameService::forList($contactRecipients) as $recipient):
                        $email = trim((string) ($recipient['email'] ?? ''));
                        $label = trim((string) ($recipient['name'] ?? '')) ?: $email;
                        $checkedDefault = $toDefault !== '' && mb_strtolower($email, 'UTF-8') === mb_strtolower($toDefault, 'UTF-8'); ?>
                        <label class="w-recipient-name" data-recipient-name="<?= e(mb_strtolower($label, 'UTF-8')) ?>"><input class="uk-checkbox" type="checkbox" name="recipient_contact_ids[]" value="<?= (int) $recipient['id'] ?>"<?= checked($checkedDefault) ?>><span><?= e($label) ?></span></label>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="uk-alert-warning" uk-alert>Keine aktiven Ansprechpartner mit Mailadresse gefunden. Bitte Empfänger manuell eintragen.</div>
            <?php endif; ?>
            <div class="w-recipient-manual"><label>Zusätzliche Empfänger manuell</label><input class="uk-input" name="to_email" value="<?= $contactRecipients ? '' : e($toDefault) ?>" placeholder="name@wenzel-logistics.com; weitere@wenzel-logistics.com"><div class="w-small w-muted uk-margin-small-top">Mehrere Mailadressen mit Komma oder Semikolon trennen. Die ausgewählten Ansprechpartner werden automatisch ergänzt.</div></div>
        </div>
        <div class="uk-width-1-1"><label>CC</label><input class="uk-input" name="cc_email" placeholder="optional, mehrere Adressen mit Komma oder Semikolon"></div>
        <div class="uk-width-1-1"><label>Betreff *</label><input class="uk-input" name="subject" value="<?= e($subjectDefault) ?>" required></div>
        <div class="uk-width-1-1"><label>Nachricht / Mailvorlage</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" name="body"<?= \App\Services\EditorVariableCatalogService::attributes('lead') ?> rows="10" data-editorjs="on" data-editor-type="mail"><?= e($bodyDefault) ?></textarea><div class="w-small w-muted uk-margin-small-top">Verfügbare Lead-Variablen: <code>{lead.subject}</code> <code>{lead.type}</code> <code>{lead.status}</code> <code>{lead.url}</code> <code>{customer.name}</code> <code>{user.name}</code>.</div></div>
        <div class="uk-width-1-1"><h3>Anlagen</h3><label><input class="uk-checkbox" type="checkbox" id="leadAttachPdfDefault" name="attach_pdf" value="1" checked autocomplete="off"> PDF-Bericht des Leads</label>
            <?php foreach ($docs as $document): ?><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="document_ids[]" value="<?= (int) $document['id'] ?>" checked> <?= e((string) $document['original_name']) ?> <span class="w-muted">(<?= e(number_format(((int) $document['file_size']) / 1024, 1, ',', '.')) ?> KB)</span></label><?php endforeach; ?>
        </div>
    </div>
    <div class="uk-margin-top"><button class="uk-button w-primary"><span uk-icon="mail"></span> Intern senden</button></div>
</form>
<script>
(function(){var root=document.currentScript.previousElementSibling;if(!root)return;var boxes=function(visibleOnly){var list=[].slice.call(root.querySelectorAll('input[name="recipient_contact_ids[]"]'));return visibleOnly?list.filter(function(b){return !b.closest('.w-recipient-name').hidden;}):list;};var all=root.querySelector('[data-recipient-select-all]'),clear=root.querySelector('[data-recipient-clear]'),search=root.querySelector('[data-recipient-search]');if(search)search.addEventListener('input',function(){var q=(search.value||'').toLowerCase().trim();root.querySelectorAll('.w-recipient-name').forEach(function(row){row.hidden=q!==''&&(row.getAttribute('data-recipient-name')||'').indexOf(q)===-1;});});if(all)all.addEventListener('click',function(){boxes(true).forEach(function(b){b.checked=true;});});if(clear)clear.addEventListener('click',function(){boxes(false).forEach(function(b){b.checked=false;});});})();
</script>
<?php page_end(); ?>
