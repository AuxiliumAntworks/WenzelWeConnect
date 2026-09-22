<?php
use App\Admin\Ui;
use App\Services\CustomerDocumentService;

page_back_action('/system/documents', 'Zurück zur Übersicht');
page_start((string)($document['document_number'] ?: $document['title']), 'Kundendokument');
$status = (string)$document['status'];
$documentType = (string)$document['document_type'];
$contactName = trim((string)($document['contact_first_name'] ?? '').' '.(string)($document['contact_last_name'] ?? ''));
$approvalMode = (string)($document['approval_mode'] ?? 'all') === 'any' ? 'any' : 'all';
$approvalRuleLabel = $approvalMode === 'any' ? 'Eine Freigabe reicht (1 von X)' : 'Alle müssen freigeben (X von X)';
$approvalStatusLabels = [
    'pending' => 'Offen',
    'approved' => 'Freigegeben',
    'rejected' => 'Abgelehnt',
    'not_required' => 'Nicht mehr erforderlich',
];
$statusMeta = [
    'draft' => ['tone' => 'neutral', 'icon' => 'pencil', 'chip' => 'is-open'],
    'internal_review' => ['tone' => 'pending', 'icon' => 'clock', 'chip' => 'is-approval'],
    'approved' => ['tone' => 'info', 'icon' => 'check', 'chip' => 'is-approval'],
    'released' => ['tone' => 'success', 'icon' => 'world', 'chip' => 'is-open'],
    'rejected' => ['tone' => 'danger', 'icon' => 'close', 'chip' => 'is-locked'],
    'revoked' => ['tone' => 'warning', 'icon' => 'ban', 'chip' => 'is-locked'],
][$status] ?? ['tone' => 'neutral', 'icon' => 'file-text', 'chip' => 'is-open'];
$currentApproval = null;
foreach ($approvals as $approval) {
    if ((int)$approval['approver_user_id'] === (int)current_user_id()) { $currentApproval = $approval; break; }
}
$approvalAction = match (true) {
    $status === 'draft' || $status === 'rejected' => ['label'=>'Freigabe starten', 'icon'=>'git-branch', 'href'=>'#document-approval', 'primary'=>true],
    $status === 'internal_review' && $currentApproval && (string)$currentApproval['status'] === 'pending'
        => ['label'=>'Freigabe entscheiden', 'icon'=>'check', 'href'=>'#document-approval', 'primary'=>true],
    $status === 'approved' => ['label'=>'Extern freigeben', 'icon'=>'world', 'href'=>'#document-release', 'primary'=>true],
    $status === 'released' => ['label'=>'Freigabe & Versand', 'icon'=>'mail', 'href'=>'#document-release', 'primary'=>false],
    default => ['label'=>'Freigabe-Prozess', 'icon'=>'git-branch', 'href'=>'#document-approval', 'primary'=>false],
};
?>
<?php if (!empty($_GET['saved'])): ?><?php Ui::toast('Der Entwurf wurde gespeichert. Eine Änderung setzt bestehende Freigaben zurück.', 'success', 'Entwurf gespeichert'); ?><?php endif; ?>
<?php if (!empty($_GET['action_done'])): ?><?php Ui::toast('Die Dokumentaktion wurde ausgeführt.', 'success', 'Aktion ausgeführt'); ?><?php endif; ?>
<?php if (!empty($_GET['action_error'])): ?><?php Ui::toast((string)$_GET['action_error'], 'danger', 'Dokumentaktion fehlgeschlagen'); ?><?php endif; ?>
<?php if ($documentFeatureWarnings): ?><?= Ui::alert(implode(' ', $documentFeatureWarnings), 'warning', 'Datenbankaktualisierung erforderlich') ?><?php endif; ?>
<section class="w-offer-action-surface tone-<?= e($statusMeta['tone']) ?> uk-margin-bottom" aria-label="Dokumentaktionen">
    <div class="w-offer-action-surface__head">
        <div class="w-offer-action-surface__identity">
            <span class="w-offer-action-surface__icon"><span uk-icon="<?= e($statusMeta['icon']) ?>"></span></span>
            <div>
                <span class="w-offer-action-surface__eyebrow">Dokumentaktionen</span>
                <h2><?= e((string)($document['document_number'] ?: $document['title'])) ?></h2>
                <div class="w-offer-action-surface__chips">
                    <span class="w-offer-action-chip <?= e($statusMeta['chip']) ?>"><span uk-icon="tag"></span>Status: <?= e(CustomerDocumentService::statusLabel($status)) ?></span>
                    <span class="w-offer-action-chip is-approval"><span uk-icon="home"></span><?= e((string)$document['customer_name']) ?></span>
                </div>
            </div>
        </div>
        <div class="w-offer-action-status">
            <label>Primäre nächste Schritte</label>
            <div>
                <?php if ($documentType === 'letter'): ?>
                    <a class="uk-button w-primary" href="/system/documents/pdf?id=<?= (int)$document['id'] ?>"><span uk-icon="download"></span><span> PDF herunterladen</span></a>
                    <?php if ($status === 'approved' || $status === 'released'): ?><a class="uk-button uk-button-default" href="#document-send"><span uk-icon="mail"></span><span> Dokument senden</span></a><?php endif; ?>
                    <a class="uk-button uk-button-default" href="/system/documents/edit?id=<?= (int)$document['id'] ?>"><span uk-icon="pencil"></span><span> Bearbeiten</span></a>
                <?php else: ?>
                    <a class="uk-button w-primary" href="/system/documents/download?id=<?= (int)$document['id'] ?>"><span uk-icon="download"></span><span> Herunterladen</span></a>
                    <a class="uk-button uk-button-default" href="/system/documents/download?id=<?= (int)$document['id'] ?>&amp;disposition=inline" target="_blank" rel="noopener"><span uk-icon="external-link"></span><span> Öffnen</span></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="w-offer-action-facts" aria-label="Dokumentdaten kompakt">
        <div><span>Dokumentnummer</span><strong><?= e((string)($document['document_number'] ?: '—')) ?></strong></div>
        <div><span>Dokumentart</span><strong><?= $documentType === 'letter' ? 'Anschreiben' : 'Kundendokument' ?></strong></div>
        <div><span>Kunde</span><strong><?= e((string)$document['customer_name']) ?></strong></div>
        <div><span>Ansprechpartner</span><strong><?= e($contactName !== '' ? $contactName : '—') ?></strong></div>
        <div><span>Bezug auf Angebot</span><strong><?= e(!empty($document['offer_id']) ? trim((string)($document['offer_number'] ?? '').' · '.(string)($document['offer_title'] ?? ''), " \t\n\r\0\x0B·") : '—') ?></strong></div>
        <div><span>Freigaberegel</span><strong><?= e($approvalRuleLabel) ?></strong></div>
        <div><span>Erstellt</span><strong><?= e(date('d.m.Y H:i', strtotime((string)$document['created_at']))) ?></strong></div>
    </div>
    <div class="w-offer-action-groups-compact">
        <div class="w-offer-action-cluster">
            <div class="w-offer-action-cluster__title"><span uk-icon="git-branch"></span><span>Freigabe</span></div>
            <div class="w-offer-action-cluster__buttons">
                <a class="w-offer-action-button<?= $approvalAction['primary'] ? ' is-primary' : '' ?>" href="<?= e($approvalAction['href']) ?>"><span uk-icon="<?= e($approvalAction['icon']) ?>"></span><span><?= e($approvalAction['label']) ?></span></a>
            </div>
        </div>
        <div class="w-offer-action-cluster">
            <div class="w-offer-action-cluster__title"><span uk-icon="file-edit"></span><span>Dokument</span></div>
            <div class="w-offer-action-cluster__buttons">
                <?php if ($documentType === 'letter'): ?>
                    <a class="w-offer-action-button is-primary" href="/system/documents/edit?id=<?= (int)$document['id'] ?>"><span uk-icon="pencil"></span><span>Bearbeiten</span></a>
                    <a class="w-offer-action-button" href="/system/documents/pdf?id=<?= (int)$document['id'] ?>&amp;disposition=inline" target="_blank" rel="noopener"><span uk-icon="file-pdf"></span><span>PDF öffnen</span></a>
                <?php else: ?>
                    <a class="w-offer-action-button is-primary" href="/system/documents/download?id=<?= (int)$document['id'] ?>&amp;disposition=inline" target="_blank" rel="noopener"><span uk-icon="external-link"></span><span>Öffnen</span></a>
                <?php endif; ?>
            </div>
        </div>
        <div class="w-offer-action-cluster">
            <div class="w-offer-action-cluster__title"><span uk-icon="download"></span><span>Ablage</span></div>
            <div class="w-offer-action-cluster__buttons">
                <a class="w-offer-action-button" href="<?= $documentType === 'letter' ? '/system/documents/pdf?id='.(int)$document['id'] : '/system/documents/download?id='.(int)$document['id'] ?>"><span uk-icon="download"></span><span>Herunterladen</span></a>
                <a class="w-offer-action-button" href="/system/documents"><span uk-icon="list"></span><span>Zur Übersicht</span></a>
            </div>
        </div>
        <?php if ($status === 'approved' || $status === 'released'): ?>
            <div class="w-offer-action-cluster">
                <div class="w-offer-action-cluster__title"><span uk-icon="mail"></span><span>Versand</span></div>
                <div class="w-offer-action-cluster__buttons">
                    <a class="w-offer-action-button is-primary" href="#document-send"><span uk-icon="mail"></span><span>Dokument senden</span></a>
                </div>
            </div>
        <?php endif; ?>
        <?php if (!empty($document['offer_id'])): ?>
            <div class="w-offer-action-cluster">
                <div class="w-offer-action-cluster__title"><span uk-icon="file-text"></span><span>Bezug</span></div>
                <div class="w-offer-action-cluster__buttons">
                    <a class="w-offer-action-button" href="/system/offers/show?id=<?= (int)$document['offer_id'] ?>" target="_blank" rel="noopener"><span uk-icon="external-link"></span><span>Angebot öffnen</span></a>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <div class="w-offer-action-surface__footer">
        <div class="w-offer-action-hint"><span uk-icon="info"></span><span>Bearbeitung, Ausgabe und zugehöriger Kundenkontext sind hier zentral gebündelt.</span></div>
    </div>
</section>

<div class="uk-grid-small uk-margin-top" uk-grid>
    <main class="uk-width-2-3@m">
        <section class="wc-card"><div class="wc-card__header"><div><h3 class="wc-card__title">Dokumentdaten</h3></div><?= Ui::badge(CustomerDocumentService::statusLabel($status), $status === 'released' ? 'success' : ($status === 'rejected' ? 'danger' : 'neutral')) ?></div><div class="wc-card__body"><dl class="uk-description-list"><dt>Kunde</dt><dd><?= e((string)$document['customer_name']) ?></dd><?php if ((string)$document['document_type'] === 'letter'): ?><dt>Absendeunternehmen</dt><dd><?= e((string)($document['offer_company_name'] ?? '—')) ?></dd><?php endif; ?><dt>Ansprechpartner</dt><dd><?= e(trim((string)($document['contact_first_name'] ?? '').' '.(string)($document['contact_last_name'] ?? '')) ?: '—') ?></dd><dt>Bezug auf Angebot</dt><dd><?php if (!empty($document['offer_id'])): ?><a href="/system/offers/show?id=<?= (int)$document['offer_id'] ?>"><?= e(trim((string)($document['offer_number'] ?? '').' · '.(string)($document['offer_title'] ?? ''), " \t\n\r\0\x0B·")) ?></a><?php else: ?>—<?php endif; ?></dd><dt>Betreff</dt><dd><?= e((string)($document['subject'] ?: $document['title'])) ?></dd><dt>Erstellt</dt><dd><?= e(date('d.m.Y H:i', strtotime((string)$document['created_at']))) ?> · <?= e((string)($document['created_by_name'] ?: 'System')) ?></dd></dl><?php if ($attachments): ?><h4>Anlagen</h4><ul class="uk-list uk-list-divider"><?php foreach ($attachments as $attachment): ?><li><?= e((string)($attachment['original_name'] ?: $attachment['title'])) ?></li><?php endforeach; ?></ul><?php endif; ?></div></section>

        <section class="wc-card uk-margin-top" id="document-approval"><div class="wc-card__header"><div><h3 class="wc-card__title">Interne Freigabe</h3><p class="wc-card__subtitle"><?= e($approvalRuleLabel) ?></p></div></div><div class="wc-card__body">
            <?php if ($approvals): ?><table class="wc-table"><thead><tr><th>Prüfer</th><th>Status</th><th>Kommentar</th><th>Zeitpunkt</th></tr></thead><tbody><?php foreach ($approvals as $approval): ?><tr><td><?= e((string)$approval['approver_name']) ?></td><td><?= e($approvalStatusLabels[(string)$approval['status']] ?? (string)$approval['status']) ?></td><td><?= e((string)($approval['comment'] ?: '—')) ?></td><td><?= !empty($approval['decided_at']) ? e(date('d.m.Y H:i', strtotime((string)$approval['decided_at']))) : '—' ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
            <?php if ($status === 'draft' || $status === 'rejected'): ?><form method="post" action="/system/documents/action" class="uk-margin-top"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="request_review"><label for="document-approval-mode">Freigaberegel *</label><select class="wc-select" id="document-approval-mode" name="approval_mode" required><option value="">Bitte wählen</option><option value="all">Alle ausgewählten Personen müssen freigeben (X von X)</option><option value="any">Eine Freigabe reicht (1 von X)</option></select><div class="w-small w-muted uk-margin-small-top">Bei „alle“ beendet eine Ablehnung den Vorgang. Bei „eine“ bleibt er nach einer Ablehnung für die übrigen Prüfer offen.</div><label class="uk-margin-small-top">Interne Prüfer *</label><select class="wc-select" name="approver_user_ids[]" multiple size="6" required><?php foreach (\App\Services\PersonNameService::forList($users) as $user): ?><option value="<?= (int)$user['id'] ?>"><?= e((string)$user['name']) ?><?= !empty($user['email']) ? ' · '.e((string)$user['email']) : '' ?></option><?php endforeach; ?></select><div class="w-small w-muted uk-margin-small-top">Mehrfachauswahl mit Strg bzw. ⌘. Die Freigaberegel wird für diesen Vorgang gespeichert.</div><?= Ui::button('Interne Freigabe starten', '', 'primary', 'check', ['type'=>'submit','class'=>'uk-margin-small-top']) ?></form><?php endif; ?>
            <?php if ($status === 'internal_review' && $currentApproval && (string)$currentApproval['status'] === 'pending'): ?><form method="post" action="/system/documents/action" class="uk-margin-top"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><label>Kommentar</label><textarea class="wc-textarea" name="comment" rows="3" data-editorjs="off"></textarea><div class="wc-actions uk-margin-small-top"><?= Ui::button('Freigeben', '', 'primary', 'check', ['type'=>'submit','name'=>'document_action','value'=>'approve']) ?><?= Ui::button('Ablehnen', '', 'danger', 'close', ['type'=>'submit','name'=>'document_action','value'=>'reject']) ?></div></form><?php endif; ?>
        </div></section>

        <section class="wc-card uk-margin-top"><div class="wc-card__header"><div><h3 class="wc-card__title">Verlauf</h3></div></div><div class="wc-card__body"><ul class="uk-list uk-list-divider"><?php foreach ($events as $event): ?><li><strong><?= e((string)$event['event_type']) ?></strong><div class="w-small w-muted"><?= e(date('d.m.Y H:i', strtotime((string)$event['created_at']))) ?> · <?= e((string)($event['user_name'] ?: 'System')) ?><?= !empty($event['recipient_email']) ? ' · '.e((string)$event['recipient_email']) : '' ?></div><?php if (!empty($event['comment'])): ?><div><?= nl2br(e((string)$event['comment'])) ?></div><?php endif; ?></li><?php endforeach; ?></ul></div></section>
    </main>
    <aside class="uk-width-1-3@m">
        <section class="wc-card" id="document-release"><div class="wc-card__header"><div><h3 class="wc-card__title">Freigabe & Versand</h3></div></div><div class="wc-card__body">
            <?php if ($status === 'approved'): ?><form method="post" action="/system/documents/action"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="release"><?= Ui::button('Dokument freigeben', '', 'secondary', 'world', ['type'=>'submit','class'=>'uk-width-1-1']) ?></form><?php endif; ?>
            <?php if ($status === 'released'): ?><div class="uk-alert-success" uk-alert>Öffentlicher Link ist aktiv.</div><input class="wc-input" readonly value="<?= e(CustomerDocumentService::publicUrl($document)) ?>"><?php endif; ?>
            <?php if ($status === 'approved' || $status === 'released'): ?><form method="post" action="/system/documents/action" class="uk-margin-top" id="document-send"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="<?= $status === 'approved' ? 'release_and_send' : 'send_contact' ?>"><h4 class="uk-margin-remove-bottom">Dokument senden</h4><div class="w-small w-muted uk-margin-small-top"><?= $status === 'approved' ? 'Der sichere externe Dokumentlink wird aktiviert und anschließend an den Ansprechpartner gesendet.' : 'An Ansprechpartner senden oder eine abweichende gültige E-Mail-Adresse eintragen.' ?></div><label class="uk-margin-small-top">Empfänger</label><input class="wc-input" type="email" name="recipient_email" required value="<?= e((string)($document['contact_email'] ?: $document['customer_email'])) ?>"><label class="uk-margin-small-top">Betreff</label><input class="wc-input" name="mail_subject" required value="<?= e((string)($document['subject'] ?: $document['title'])) ?>"><label class="uk-margin-small-top">Nachricht</label><textarea class="wc-textarea" name="mail_message" rows="5" data-editorjs="off" required>Ihr Dokument steht zum sicheren Abruf bereit.</textarea><?= Ui::button('Dokument senden', '', 'primary', 'mail', ['type'=>'submit','class'=>'uk-width-1-1 uk-margin-small-top']) ?></form><?php endif; ?>
            <?php if ($status === 'released'): ?><form method="post" action="/system/documents/action" class="uk-margin-top" onsubmit="return confirm('Öffentliche Freigabe wirklich widerrufen?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="revoke"><?= Ui::button('Freigabe widerrufen', '', 'danger', 'ban', ['type'=>'submit','class'=>'uk-width-1-1']) ?></form><?php endif; ?>
            <hr>
            <form method="post" action="/system/documents/action"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="send_internal"><label>Intern senden</label><select class="wc-select" name="internal_user_ids[]" multiple size="5" required><?php foreach (\App\Services\PersonNameService::forList($users) as $user): ?><option value="<?= (int)$user['id'] ?>"><?= e((string)$user['name']) ?></option><?php endforeach; ?></select><input class="wc-input uk-margin-small-top" name="mail_subject" value="<?= e((string)($document['subject'] ?: $document['title'])) ?>"><textarea class="wc-textarea uk-margin-small-top" name="mail_message" rows="3" data-editorjs="off">Dokument zur internen Information.</textarea><?= Ui::button('Intern senden', '', 'secondary', 'mail', ['type'=>'submit','class'=>'uk-width-1-1 uk-margin-small-top']) ?></form>
        </div></section>
        <section class="wc-card uk-margin-top"><div class="wc-card__header"><div><h3 class="wc-card__title">Downloads</h3><p class="wc-card__subtitle"><?= count($downloads) ?> protokolliert</p></div></div><div class="wc-card__body"><?php foreach ($downloads as $download): ?><div class="uk-margin-small-bottom"><strong><?= e(date('d.m.Y H:i:s', strtotime((string)$download['created_at']))) ?></strong><div class="w-small w-muted"><?= e((string)($download['client_ip'] ?: 'IP unbekannt')) ?> · <?= e((string)$download['filename']) ?></div></div><?php endforeach; ?><?php if (!$downloads): ?><div class="w-small w-muted">Noch kein öffentlicher Download.</div><?php endif; ?></div></section>
    </aside>
</div>
<?php page_end(); ?>
