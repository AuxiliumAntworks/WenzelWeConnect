<?php
declare(strict_types=1);

page_start($actionLabel, $actionLabel.' über das ausgewählte Microsoft-Postfach verfassen und anschließend bewusst senden.');
?>
<link rel="stylesheet" href="/assets/admin/leads.css?v=16">
<link rel="stylesheet" href="/vendor/jodit/jodit.min.css">
<?php if ($formError !== ''): ?><div class="uk-alert-danger" uk-alert><strong><?= e($actionLabel) ?> nicht möglich.</strong><br><?= e($formError) ?></div><?php endif; ?>
<form method="post" action="/mail/compose" enctype="multipart/form-data" class="w-form-panel" autocomplete="off" data-wemail-compose>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= e($action) ?>">
    <input type="hidden" name="message_id" value="<?= e($messageId) ?>">
    <input type="hidden" name="connection_id" value="<?= (int)$context['selection']['connection_id'] ?>">
    <input type="hidden" name="mailbox_id" value="<?= (int)$context['selection']['mailbox_id'] ?>">
    <input type="hidden" name="folder_id" value="<?= e((string)$context['selection']['folder_id']) ?>">
    <div class="w-actionbar">
        <div><h2 class="w-card-title"><?= e($actionLabel) ?></h2><p class="w-card-subtitle">Von <?= e($mailboxLabel) ?> · Versand wird erst mit „Mail jetzt senden“ ausgelöst.</p></div>
        <div class="w-actions"><a class="wc-button wc-button--ghost" href="<?= e($backUrl) ?>"><span uk-icon="arrow-left"></span> Zurück zu WeMail</a></div>
    </div>
    <div class="uk-grid-small" uk-grid>
        <div class="uk-width-1-1"><label for="wemailComposeTo">An *</label><textarea class="uk-textarea" id="wemailComposeTo" name="to_email" rows="2" data-editorjs="off" data-plain-text="1" required placeholder="name@firma.at; weitere@firma.at"><?= e($toValue) ?></textarea></div>
        <div class="uk-width-1-2@m"><label for="wemailComposeCc">CC</label><textarea class="uk-textarea" id="wemailComposeCc" name="cc_email" rows="2" data-editorjs="off" data-plain-text="1" placeholder="cc@firma.at"><?= e($ccValue) ?></textarea></div>
        <div class="uk-width-1-2@m"><label for="wemailComposeBcc">BCC</label><textarea class="uk-textarea" id="wemailComposeBcc" name="bcc_email" rows="2" data-editorjs="off" data-plain-text="1" placeholder="bcc@firma.at"><?= e($bccValue) ?></textarea></div>
        <div class="uk-width-1-1"><label for="wemailComposeSubject">Betreff *</label><input class="uk-input" id="wemailComposeSubject" name="subject" required value="<?= e($subjectValue) ?>"></div>
        <div class="uk-width-1-1"><label for="wemailComposeBody">Nachricht *</label><textarea class="uk-textarea js-mail-rich-editor" id="wemailComposeBody" name="body" rows="16" data-editorjs="off"><?= e($bodyValue) ?></textarea><div class="w-small w-muted uk-margin-small-top">Rich-Text-Editor mit Ihrer persönlichen Signatur und dem bisherigen Nachrichtenverlauf.</div></div>
        <div class="uk-width-1-1"><label for="wemailComposeAttachments">Neue Anhänge</label><input class="uk-input" type="file" id="wemailComposeAttachments" name="attachments[]" multiple><div class="w-small w-muted uk-margin-small-top">Bis zu zehn Dateien mit jeweils maximal 3 MB. Beim Weiterleiten bleiben vorhandene Originalanhänge über Outlook erhalten.</div></div>
    </div>
    <div class="uk-margin-top uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:10px">
        <span class="w-small w-muted"><span uk-icon="info"></span> Regeln, Spamfilter und automatische Antworten verbleiben in Outlook.</span>
        <button class="wc-button wc-button--primary" type="submit" onclick="return confirm('Diese Mail jetzt über WeMail senden?');"><span uk-icon="mail"></span> Mail jetzt senden</button>
    </div>
</form>
<script src="/vendor/jodit/jodit.min.js"></script>
<script src="/assets/admin/wemail-compose.js?v=2"></script>
<?php page_end(); ?>
