<?php
declare(strict_types=1);

page_start('E-Mail aus Outlook hinzufügen', 'Die vollständige Originalnachricht einschließlich ihrer Anhänge als .eml-Datei zum Lead hinzufügen.');
if (isset($_GET['error'])) {
    echo '<div class="uk-alert-danger" uk-alert>'.e((string) $_GET['error']).'</div>';
}
if ($error !== '') {
    echo '<div class="uk-alert-warning" uk-alert><strong>Microsoft-Zugriff nicht möglich.</strong><br>'.e($error).'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/system/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten verwalten</a></div></div>';
}
?>
<div class="w-actionbar"><div><h2 class="w-card-title">E-Mail zum Lead hinzufügen</h2><p class="w-card-subtitle"><?= e((string) $lead['customer_name']) ?> · <?= e((string) $lead['subject']) ?></p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/leads/show?id=<?= (int) $leadId ?>"><span uk-icon="arrow-left"></span> Zurück</a><a class="uk-button uk-button-default" href="/system/leads/mail-accounts"><span uk-icon="settings"></span> Mailkonten</a></div></div>
<?= \App\Views\M365MailboxRenderer::selection($selection, $folders, $query, $onlyAttachments, '/system/leads/email-import', '<input type="hidden" name="id" value="'.(int) $leadId.'">') ?>
<?php if ($connected): ?>
<div class="uk-card uk-card-default uk-card-body w-card">
    <div class="uk-flex uk-flex-between uk-flex-middle"><h3 class="uk-margin-remove"><?= e((string) $mailbox['mailbox_address']) ?> · <?= e($folderName) ?></h3><span class="uk-label"><?= count($rows) ?> Treffer</span></div>
    <div class="uk-alert-primary uk-margin-top" uk-alert>Die ausgewählte Nachricht wird vollständig als eine <code>.eml</code>-Datei gespeichert. Enthaltene Anhänge bleiben Bestandteil der Originalmail.</div>
    <?php if (!$rows): ?><div class="w-empty uk-margin-top">Keine passenden E-Mails gefunden.</div>
    <?php else: ?><table class="uk-table uk-table-divider uk-table-middle uk-table-small"><thead><tr><th>E-Mail</th><th>Datum</th><th>Enthält Anhänge</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>
    <?php foreach ($rows as $message):
        $from = \App\Services\GraphMailMessageService::addressText(is_array($message['from'] ?? null) ? $message['from'] : null);
        $date = \App\Services\GraphMailMessageService::dateToDatabase((string) ($message['receivedDateTime'] ?? ''));
        $hasAttachments = !empty($message['hasAttachments']); ?>
        <tr><td><strong><?= e((string) ($message['subject'] ?? '(ohne Betreff)')) ?></strong><div class="w-small w-muted"><?= e($from) ?></div><div class="w-small"><?= e((string) ($message['bodyPreview'] ?? '')) ?></div></td><td><?= e($date ? date('d.m.Y H:i', strtotime($date)) : '—') ?></td><td><?= $hasAttachments ? '<span class="uk-label">Ja</span>' : '<span class="w-small w-muted">Nein</span>' ?></td><td class="uk-text-right"><form method="post" action="/system/leads/email-import"><?= csrf_field() ?><?= \App\Tenancy\LeadRequestContext::formFields() ?><input type="hidden" name="lead_id" value="<?= (int) $leadId ?>"><input type="hidden" name="message_id" value="<?= e((string) ($message['id'] ?? '')) ?>"><input type="hidden" name="connection_id" value="<?= $connectionId ?>"><input type="hidden" name="mailbox_id" value="<?= $mailboxId ?>"><input type="hidden" name="folder_id" value="<?= e($folderId) ?>"><input type="hidden" name="import_mode" value="eml"><button class="uk-button w-primary uk-button-small"><span uk-icon="download"></span> Ganze Mail als .eml hinzufügen</button></form></td></tr>
    <?php endforeach; ?></tbody></table><?php endif; ?>
</div>
<?php endif; page_end(); ?>
