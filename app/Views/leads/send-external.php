<?php
declare(strict_types=1);

page_start('Lead extern senden', 'Nachricht und ausgewählte Lead-Dokumente an eine externe E-Mail-Adresse senden.');
?>
<form method="post" class="w-form-panel" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="lead_id" value="<?= (int) $leadId ?>">
    <div class="w-actionbar">
        <div><h2 class="w-card-title"><?= e((string) $lead['subject']) ?></h2><p class="w-card-subtitle"><?= e((string) $lead['customer_name']) ?></p></div>
        <div class="w-actions"><a class="uk-button uk-button-default" href="/admin/leads/show?id=<?= (int) $leadId ?>">Zurück</a><a class="uk-button uk-button-default" href="/admin/settings/mail-templates"><span uk-icon="settings"></span> Standardtext</a></div>
    </div>
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-1"><?= wenzel_m365_sender_select_html($senderOptions, $senderSelected) ?></div>
        <div class="uk-width-1-1"><label for="leadExternalTo">E-Mail-Adresse *</label><input class="uk-input" type="email" id="leadExternalTo" name="to_email" value="<?= e($recipientDefault) ?>" required autocomplete="email" placeholder="empfaenger@unternehmen.at"></div>
        <div class="uk-width-1-1"><label for="leadExternalSubject">Betreff *</label><input class="uk-input" id="leadExternalSubject" name="subject" value="<?= e($subjectDefault) ?>" required></div>
        <div class="uk-width-1-1"><label for="leadExternalBody">Nachricht *</label><textarea class="uk-textarea w-mail-editor-textarea js-mail-rich-editor" id="leadExternalBody" name="body" rows="10" data-editorjs="on" data-editor-type="mail" required><?= e($bodyDefault) ?></textarea><div class="w-small w-muted uk-margin-small-top">Der Standardtext wird unter <a href="/admin/settings/mail-templates">Einstellungen → Mailvorlagen → Benutzer & Leads</a> gepflegt. Verfügbare Variablen: <code>{lead.subject}</code> <code>{lead.type}</code> <code>{lead.status}</code> <code>{customer.name}</code> <code>{customer.contact_name}</code> <code>{user.name}</code>.</div></div>
        <div class="uk-width-1-1">
            <div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:8px"><h3 class="uk-margin-remove">Dokumente auswählen *</h3><?php if ($docs): ?><div><button class="uk-button uk-button-default uk-button-small" type="button" data-doc-select-all>Alle auswählen</button> <button class="uk-button uk-button-default uk-button-small" type="button" data-doc-clear>Auswahl löschen</button></div><?php endif; ?></div>
            <?php if (!$docs): ?>
                <div class="uk-alert-warning uk-margin-small-top" uk-alert>Für diesen Lead sind noch keine Dokumente vorhanden.</div>
            <?php else: ?>
                <div class="uk-margin-small-top" data-doc-list>
                    <?php foreach ($docs as $document): ?><label class="uk-display-block uk-margin-small-top"><input class="uk-checkbox" type="checkbox" name="document_ids[]" value="<?= (int) $document['id'] ?>"> <?= e((string) $document['original_name']) ?> <span class="w-muted">(<?= e(number_format(((int) $document['file_size']) / 1024, 1, ',', '.')) ?> KB)</span></label><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="uk-margin-top"><button class="uk-button w-primary"<?= !$docs ? ' disabled' : '' ?>><span uk-icon="mail"></span> Extern senden</button></div>
</form>
<script>
(function(){var form=document.currentScript.previousElementSibling;if(!form)return;var boxes=function(){return Array.from(form.querySelectorAll('input[name="document_ids[]"]'));};var all=form.querySelector('[data-doc-select-all]'),clear=form.querySelector('[data-doc-clear]');if(all)all.addEventListener('click',function(){boxes().forEach(function(box){box.checked=true;});});if(clear)clear.addEventListener('click',function(){boxes().forEach(function(box){box.checked=false;});});})();
</script>
<?php page_end(); ?>
