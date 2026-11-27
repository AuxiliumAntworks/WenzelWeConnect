<?php
use App\Admin\Ui;
use App\Services\CustomerDocumentService;
use App\Services\CustomerDocumentActionText;
use App\Services\EditorVariableCatalogService;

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
$documentFormFields=$documentActionForms??$documentTransitionForms??[];
$recoveryInput=new \App\Views\CustomerDocumentRecoveryInput($documentRecoveryInput??[]);
$actionUnavailable=static fn(string $action):bool=>isset($documentActionForms)&&!isset($documentActionForms[$action]);
$externalAction=$recoveryInput->active('release_and_send')?'release_and_send':($recoveryInput->active('send_contact')?'send_contact':($status==='approved'?'release_and_send':'send_contact'));
$decisionRecoveryAction=$recoveryInput->active('approve')?'approve':'reject';
$canRequestReview = isset($documentActionForms) ? isset($documentActionForms['request_review']) : in_array($status, ['draft','rejected'], true);
$canRequestReview = $canRequestReview || $recoveryInput->active('request_review');
$canApprove = isset($documentActionForms) ? isset($documentActionForms['approve']) : ($status === 'internal_review' && $currentApproval && (string)$currentApproval['status'] === 'pending');
$canApprove = $canApprove || $recoveryInput->active('approve');
$canReject = isset($documentActionForms) ? isset($documentActionForms['reject']) : $canApprove;
$canReject = $canReject || $recoveryInput->active('reject');
$approvalAction = match (true) {
    $canRequestReview => ['label'=>'Freigabe starten', 'icon'=>'git-branch', 'href'=>'#document-approval', 'primary'=>true],
    ($canApprove || $canReject)
        => ['label'=>'Freigabe entscheiden', 'icon'=>'check', 'href'=>'#document-approval', 'primary'=>true],
    $status === 'approved' && (!isset($documentActionForms) || isset($documentActionForms['release'])) => ['label'=>'Extern freigeben', 'icon'=>'world', 'href'=>'#document-release', 'primary'=>true],
    $status === 'released' => ['label'=>'Freigabe & Versand', 'icon'=>'mail', 'href'=>'#document-release', 'primary'=>false],
    default => ['label'=>'Freigabe-Prozess', 'icon'=>'git-branch', 'href'=>'#document-approval', 'primary'=>false],
};
?>
<?php if (!empty($documentRecoveryMessage)): ?><?= Ui::alert($documentRecoveryMessage,'warning','Eingaben vor Ausführung vergleichen') ?><?php endif; ?>
<?php if (!empty($_GET['saved'])): ?><?php Ui::toast('Der Entwurf wurde gespeichert. Eine Änderung setzt bestehende Freigaben zurück.', 'success', 'Entwurf gespeichert'); ?><?php endif; ?>
<?php $internalMail=(string)($_GET['internal_mail']??''); ?>
<?php if ($internalMail==='sent'): ?><?php Ui::toast('Die interne Mail wurde versendet.'.(($_GET['internal_mail_copy']??'')==='sent'?' Eine Kopie ging an Sie.':''), 'success', 'Intern gesendet'); ?>
<?php elseif ($internalMail!==''): ?><?= Ui::alert('Der Ausgang der internen Mail ist ungeklärt. Bitte vor einem neuen Versand das Ergebnis unter „Versandklärung“ prüfen.','warning','Versand ungeklärt') ?><?php endif; ?>
<?php if (isset($documentReviewReceipt) && is_array($documentReviewReceipt)): ?>
    <?php $reviewFeedback=\App\Views\CustomerDocumentReviewFeedback::message($documentReviewReceipt); ?>
    <?php if ($documentReviewReceipt['state'] !== 'sent'): ?>
        <?= Ui::alert($reviewFeedback['message'], $reviewFeedback['status'], $reviewFeedback['title']) ?>
    <?php elseif (($_GET['action_done'] ?? '') === 'request_review'): ?>
        <?php Ui::toast($reviewFeedback['message'], $reviewFeedback['status'], $reviewFeedback['title']); ?>
    <?php endif; ?>
    <?php if (!empty($_GET['action_done']) && $_GET['action_done'] !== 'request_review'): ?><?php Ui::toast('Die Dokumentaktion wurde ausgeführt.', 'success', 'Aktion ausgeführt'); ?><?php endif; ?>
    <?php if (!empty($_GET['action_error'])): ?><?php Ui::toast((string)$_GET['action_error'], 'danger', 'Dokumentaktion fehlgeschlagen'); ?><?php endif; ?>
<?php else: ?>
<?php if (!empty($_GET['action_done'])): ?><?php Ui::toast('Die Dokumentaktion wurde ausgeführt.', 'success', 'Aktion ausgeführt'); ?><?php endif; ?>
<?php if (!empty($_GET['action_error'])): ?><?php Ui::toast((string)$_GET['action_error'], 'danger', 'Dokumentaktion fehlgeschlagen'); ?><?php endif; ?>
<?php endif; ?>
<?php if (isset($documentDeliveryCounts)): ?>
    <?php $deliveryCounts=$documentDeliveryCounts; $pending=(int)($deliveryCounts['pending']??0);$uncertain=(int)($deliveryCounts['uncertain']??0)+(int)($deliveryCounts['sending']??0);$failed=(int)($deliveryCounts['failed']??0); ?>
    <?php if ($pending+$uncertain+$failed>0): ?><?= Ui::alert('Dokumentversand: '.(int)($deliveryCounts['sent']??0).' bestätigt, '.$pending.' ausstehend, '.$uncertain.' ungeklärt, '.$failed.' fehlgeschlagen oder als nicht versendet bestätigt. Ungeklärte Versuche vor einem erneuten Versand administrativ prüfen.','warning','Versandstatus') ?><?php endif; ?>
<?php endif; ?>
<?php if (!empty($_SESSION['document_delivery_error']) && (int)$_SESSION['document_delivery_error']['id']===(int)$document['id']): ?><?= Ui::alert($_SESSION['document_delivery_error']['message'],'warning','Freigabe gespeichert') ?><?php unset($_SESSION['document_delivery_error']);endif; ?>
<?php if (isset($documentDeliveryRows)) require __DIR__.'/reconciliation.php'; ?>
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
                <?php if (!isset($documentCanDownload) || $documentCanDownload): ?><a class="uk-button w-primary" href="/system/documents/pdf?id=<?= (int)$document['id'] ?>"><span uk-icon="download"></span><span> PDF herunterladen</span></a><?php endif; ?>
                    <?php if (($status === 'approved' || $status === 'released') && (!isset($documentActionForms) || isset($documentActionForms[$status==='approved'?'release_and_send':'send_contact']))): ?><a class="uk-button uk-button-default" href="#document-send"><span uk-icon="mail"></span><span> Dokument senden</span></a><?php endif; ?>
                    <?php if (!isset($documentRights) || !empty($documentRights['documents.edit'])): ?><a class="uk-button uk-button-default" href="/system/documents/edit?id=<?= (int)$document['id'] ?>"><span uk-icon="pencil"></span><span> Bearbeiten</span></a><?php endif; ?>
                <?php else: ?>
                <?php if (!isset($documentCanDownload) || $documentCanDownload): ?><a class="uk-button w-primary" href="/system/documents/download?id=<?= (int)$document['id'] ?>"><span uk-icon="download"></span><span> Herunterladen</span></a><?php endif; ?>
                <?php if (!isset($documentCanDownload) || $documentCanDownload): ?><a class="uk-button uk-button-default" href="/system/documents/download?id=<?= (int)$document['id'] ?>&amp;disposition=inline" target="_blank" rel="noopener"><span uk-icon="external-link"></span><span> Öffnen</span></a><?php endif; ?>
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
                    <?php if (!isset($documentRights) || !empty($documentRights['documents.edit'])): ?><a class="w-offer-action-button is-primary" href="/system/documents/edit?id=<?= (int)$document['id'] ?>"><span uk-icon="pencil"></span><span>Bearbeiten</span></a><?php endif; ?>
                <?php if (!isset($documentCanDownload) || $documentCanDownload): ?><a class="w-offer-action-button" href="/system/documents/pdf?id=<?= (int)$document['id'] ?>&amp;disposition=inline" target="_blank" rel="noopener"><span uk-icon="file-pdf"></span><span>PDF öffnen</span></a><?php endif; ?>
                <?php else: ?>
                <?php if (!isset($documentCanDownload) || $documentCanDownload): ?><a class="w-offer-action-button is-primary" href="/system/documents/download?id=<?= (int)$document['id'] ?>&amp;disposition=inline" target="_blank" rel="noopener"><span uk-icon="external-link"></span><span>Öffnen</span></a><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <div class="w-offer-action-cluster">
            <div class="w-offer-action-cluster__title"><span uk-icon="download"></span><span>Ablage</span></div>
            <div class="w-offer-action-cluster__buttons">
                <?php if (!isset($documentCanDownload) || $documentCanDownload): ?><a class="w-offer-action-button" href="<?= $documentType === 'letter' ? '/system/documents/pdf?id='.(int)$document['id'] : '/system/documents/download?id='.(int)$document['id'] ?>"><span uk-icon="download"></span><span>Herunterladen</span></a><?php endif; ?>
            </div>
        </div>
        <?php if (($status === 'approved' || $status === 'released') && (!isset($documentActionForms) || isset($documentActionForms[$status==='approved'?'release_and_send':'send_contact']))): ?>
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

<link rel="stylesheet" href="/assets/admin/document-preview.css?v=<?= e(substr(hash_file('sha256', dirname(__DIR__, 3).'/public/assets/admin/document-preview.css'), 0, 16)) ?>">
<div class="uk-grid-small uk-margin-top" uk-grid>
    <main class="uk-width-2-3@m">
        <section class="wc-card"><div class="wc-card__header"><div><h3 class="wc-card__title">Dokumentdaten</h3></div><?= Ui::badge(CustomerDocumentService::statusLabel($status), $status === 'released' ? 'success' : ($status === 'rejected' ? 'danger' : 'neutral')) ?></div><div class="wc-card__body"><dl class="uk-description-list"><dt>Kunde</dt><dd><?= e((string)$document['customer_name']) ?></dd><?php if ((string)$document['document_type'] === 'letter'): ?><dt>Absendeunternehmen</dt><dd><?= e((string)($document['offer_company_name'] ?? '—')) ?></dd><?php endif; ?><dt>Ansprechpartner</dt><dd><?= e(trim((string)($document['contact_first_name'] ?? '').' '.(string)($document['contact_last_name'] ?? '')) ?: '—') ?></dd><dt>Bezug auf Angebot</dt><dd><?php if (!empty($document['offer_id'])): ?><a href="/system/offers/show?id=<?= (int)$document['offer_id'] ?>"><?= e(trim((string)($document['offer_number'] ?? '').' · '.(string)($document['offer_title'] ?? ''), " \t\n\r\0\x0B·")) ?></a><?php else: ?>—<?php endif; ?></dd><dt>Betreff</dt><dd><?= e((string)($document['subject'] ?: $document['title'])) ?></dd><dt>Erstellt</dt><dd><?= e(date('d.m.Y H:i', strtotime((string)$document['created_at']))) ?> · <?= e((string)($document['created_by_name'] ?: 'System')) ?></dd></dl><?php if ($attachments): ?><h4>Anlagen</h4><ul class="uk-list uk-list-divider"><?php foreach ($attachments as $attachment): ?><li><?= e((string)($attachment['original_name'] ?: $attachment['title'])) ?></li><?php endforeach; ?></ul><?php endif; ?></div></section>
        <?php /* Nutzerauftrag 26.11.2026: Vorschau unter den Dokumentdaten, nur mit Download-Recht (wie „PDF öffnen“/„Herunterladen“). */ ?>
        <?php if (!isset($documentCanDownload) || $documentCanDownload): ?>
        <?php $previewMime=strtolower(trim((string)($document['mime_type'] ?? ''))); $previewUrl=($documentType==='letter' ? '/system/documents/pdf' : '/system/documents/download').'?id='.(int)$document['id'].'&disposition=inline'; $previewKind=($documentType==='letter' || $previewMime==='application/pdf') ? 'pdf' : (str_starts_with($previewMime,'image/') ? 'image' : ''); $previewTitle='Vorschau '.(string)($document['document_number'] ?: $document['title']); ?>
        <section class="wc-card uk-margin-top" id="document-preview"><div class="wc-card__header"><div><h3 class="wc-card__title">Vorschau</h3></div></div><div class="wc-card__body">
            <?php if ($previewKind==='pdf'): ?><iframe class="w-document-preview__frame" src="<?= e($previewUrl) ?>" title="<?= e($previewTitle) ?>" loading="lazy"></iframe>
            <?php elseif ($previewKind==='image'): ?><img class="w-document-preview__image" src="<?= e($previewUrl) ?>" alt="<?= e($previewTitle) ?>" loading="lazy">
            <?php else: ?><div class="w-empty">Für diesen Dateityp ist keine Vorschau verfügbar.</div><div class="uk-margin-small-top"><?= Ui::button('Herunterladen', '/system/documents/download?id='.(int)$document['id'], 'secondary', 'download') ?></div><?php endif; ?>
        </div></section>
        <?php endif; ?>
    </main>
    <aside class="uk-width-1-3@m">
        <section class="wc-card" id="document-release"><div class="wc-card__header"><div><h3 class="wc-card__title">Freigabe & Versand</h3></div></div><div class="wc-card__body">
            <?php if (($status === 'approved' || $recoveryInput->active('release')) && (!isset($documentActionForms) || isset($documentActionForms['release']) || $recoveryInput->active('release'))): ?><form method="post" action="/system/documents/action"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="release"><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentFormFields['release']??null) ?><?= Ui::button('Dokument freigeben', '', 'secondary', 'world', ['type'=>'submit','class'=>'uk-width-1-1','disabled'=>$actionUnavailable('release')]) ?></form><?php endif; ?>
            <?php if ($status === 'released'): ?><div class="uk-alert-success" uk-alert>Öffentlicher Link ist aktiv.</div><input class="wc-input" readonly value="<?= e($documentPublicUrl??CustomerDocumentService::publicUrl($document)) ?>"><?php endif; ?>
            <?php if ((($status === 'approved' || $status === 'released') && (!isset($documentActionForms) || isset($documentActionForms[$externalAction])) || $recoveryInput->active($externalAction))): ?><form method="post" action="/system/documents/action" class="uk-margin-top" id="document-send"><?= csrf_field() ?><input type="hidden" name="document_text_format" value="<?= e($recoveryInput->format($externalAction)) ?>"><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="<?= e($externalAction) ?>"><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentFormFields[$externalAction]??null) ?><h4 class="uk-margin-remove-bottom">Dokument senden</h4><div class="w-small w-muted uk-margin-small-top"><?= $status === 'approved' ? 'Der sichere externe Dokumentlink wird aktiviert und anschließend an den Ansprechpartner gesendet.' : 'An Ansprechpartner senden oder eine abweichende gültige E-Mail-Adresse eintragen.' ?></div><label class="uk-margin-small-top">Empfänger</label><input class="wc-input" type="email" name="recipient_email" required value="<?= e($recoveryInput->value($externalAction,'recipient_email',(string)($document['contact_email'] ?: $document['customer_email']))) ?>"><label class="uk-margin-small-top">Betreff</label><input class="wc-input" name="mail_subject" required value="<?= e($recoveryInput->value($externalAction,'mail_subject',(string)($document['subject'] ?: $document['title']))) ?>"><label class="uk-margin-small-top">Nachricht</label><textarea class="wc-textarea" name="mail_message" rows="5" data-editorjs="on" data-editor-type="mail" data-editor-preserve-lines="1"<?= EditorVariableCatalogService::attributes(CustomerDocumentActionText::catalog()) ?> aria-required="true"><?= e($recoveryInput->editor($externalAction,'mail_message','Ihr Dokument steht zum sicheren Abruf bereit.')) ?></textarea><?= Ui::button('Dokument senden', '', 'primary', 'mail', ['type'=>'submit','class'=>'uk-width-1-1 uk-margin-small-top','disabled'=>$actionUnavailable($externalAction)]) ?></form><?php endif; ?>
            <?php if (($status === 'released' || $recoveryInput->active('revoke')) && (!isset($documentActionForms) || isset($documentActionForms['revoke']) || $recoveryInput->active('revoke'))): ?><form method="post" action="/system/documents/action" class="uk-margin-top" onsubmit="return confirm('Öffentliche Freigabe wirklich widerrufen?');"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="revoke"><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentFormFields['revoke']??null) ?><?= Ui::button('Freigabe widerrufen', '', 'danger', 'ban', ['type'=>'submit','class'=>'uk-width-1-1','disabled'=>$actionUnavailable('revoke')]) ?></form><?php endif; ?>
            <hr>
            <?php if (isset($documentActionForms) && isset($documentActionForms['send_internal']) && !empty($documentCanDownload) && !$recoveryInput->active('send_internal')): ?>
            <?php /* Nutzerauftrag 26.11.2026: interner Versand auf eigener Seite (wie „Angebot intern senden“). */ ?>
            <?= Ui::button('Intern senden', '/system/documents/send-internal?'.http_build_query(['id'=>(int)$document['id'],'tenant'=>(int)$document['tenant_id']]), 'secondary', 'mail', ['class'=>'uk-width-1-1','id'=>'document-send-internal']) ?>
            <?php elseif (!isset($documentActionForms) || $recoveryInput->active('send_internal')): ?>
            <form method="post" action="/system/documents/action" id="document-send-internal"><?= csrf_field() ?><input type="hidden" name="document_text_format" value="<?= e($recoveryInput->format('send_internal')) ?>"><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="send_internal"><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentFormFields['send_internal']??null) ?><label>Intern senden</label><select class="wc-select" name="internal_user_ids[]" multiple size="5" required><?php foreach (\App\Services\PersonNameService::forList($recoveryInput->people($users,'send_internal','internal_user_ids')) as $user): ?><option value="<?= (int)$user['id'] ?>"<?= in_array((int)$user['id'],$recoveryInput->ids('send_internal','internal_user_ids'),true)?' selected':'' ?>><?= e((string)$user['name']) ?></option><?php endforeach; ?></select><input class="wc-input uk-margin-small-top" name="mail_subject" value="<?= e($recoveryInput->value('send_internal','mail_subject',(string)($document['subject'] ?: $document['title']))) ?>"><textarea class="wc-textarea uk-margin-small-top" name="mail_message" rows="3" data-editorjs="on" data-editor-type="mail" data-editor-preserve-lines="1"<?= EditorVariableCatalogService::attributes(CustomerDocumentActionText::catalog()) ?>><?= e($recoveryInput->editor('send_internal','mail_message','Dokument zur internen Information.')) ?></textarea><?= Ui::button('Intern senden', '', 'secondary', 'mail', ['type'=>'submit','class'=>'uk-width-1-1 uk-margin-small-top','disabled'=>$actionUnavailable('send_internal')]) ?></form><?php endif; ?>
        </div></section>
        <?php /* Nutzerentscheidung 26.11.2026: Reihenfolge rechts Freigabe & Versand, Interne Freigabe, Downloads, Verlauf. */ ?>
        <section class="wc-card uk-margin-top" id="document-approval"><div class="wc-card__header"><div><h3 class="wc-card__title">Interne Freigabe</h3><p class="wc-card__subtitle"><?= e($approvalRuleLabel) ?></p></div></div><div class="wc-card__body">
            <?php if ($approvals): ?><table class="wc-table wc-table--responsive wc-table--auto"><thead><tr><th scope="col">Prüfer</th><th scope="col">Status</th><th scope="col">Kommentar</th><th scope="col">Zeitpunkt</th></tr></thead><tbody><?php foreach ($approvals as $approval): ?><tr><td data-label="Prüfer"><?= e((string)$approval['approver_name']) ?></td><td data-label="Status"><?= e($approvalStatusLabels[(string)$approval['status']] ?? (string)$approval['status']) ?></td><td data-label="Kommentar"><?= e((string)($approval['comment'] ?: '—')) ?></td><td data-label="Zeitpunkt"><?= !empty($approval['decided_at']) ? e(date('d.m.Y H:i', strtotime((string)$approval['decided_at']))) : '—' ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
            <?php if ($canRequestReview): ?><form method="post" action="/system/documents/action" class="uk-margin-top"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><input type="hidden" name="document_action" value="request_review"><?= \App\Tenancy\TenantCustomerDocumentForm::fields($documentFormFields['request_review']??null) ?><label for="document-approval-mode">Freigaberegel *</label><select class="wc-select" id="document-approval-mode" name="approval_mode" required><option value="">Bitte wählen</option><option value="all"<?= $recoveryInput->value('request_review','approval_mode')==='all'?' selected':'' ?>>Alle ausgewählten Personen müssen freigeben (X von X)</option><option value="any"<?= $recoveryInput->value('request_review','approval_mode')==='any'?' selected':'' ?>>Eine Freigabe reicht (1 von X)</option></select><div class="w-small w-muted uk-margin-small-top">Bei „alle“ beendet eine Ablehnung den Vorgang. Bei „eine“ bleibt er nach einer Ablehnung für die übrigen Prüfer offen.</div><label class="uk-margin-small-top">Interne Prüfer *</label><select class="wc-select" name="approver_user_ids[]" multiple size="6" required><?php foreach (\App\Services\PersonNameService::forList($recoveryInput->people($users,'request_review','approver_user_ids')) as $user): ?><option value="<?= (int)$user['id'] ?>"<?= in_array((int)$user['id'],$recoveryInput->ids('request_review','approver_user_ids'),true)?' selected':'' ?>><?= e((string)$user['name']) ?><?= !empty($user['email']) ? ' · '.e((string)$user['email']) : '' ?></option><?php endforeach; ?></select><div class="w-small w-muted uk-margin-small-top">Mehrfachauswahl mit Strg bzw. ⌘. Die Freigaberegel wird für diesen Vorgang gespeichert.</div><?= Ui::button('Interne Freigabe starten', '', 'primary', 'check', ['type'=>'submit','class'=>'uk-margin-small-top','disabled'=>$actionUnavailable('request_review')]) ?></form><?php endif; ?>
            <?php if ($canApprove || $canReject): ?><form method="post" action="/system/documents/action" class="uk-margin-top"><?= csrf_field() ?><input type="hidden" name="document_text_format" value="<?= e($recoveryInput->format($decisionRecoveryAction)) ?>"><input type="hidden" name="id" value="<?= (int)$document['id'] ?>"><?php foreach (['approve','reject'] as $decision): ?><?php if (isset($documentFormFields[$decision])): ?><input type="hidden" name="decision_forms[<?= e($decision) ?>][context]" value="<?= e($documentFormFields[$decision]['context']) ?>"><input type="hidden" name="decision_forms[<?= e($decision) ?>][signature]" value="<?= e($documentFormFields[$decision]['signature']) ?>"><?php endif; ?><?php endforeach; ?><label>Kommentar</label><textarea class="wc-textarea" name="comment" rows="3" data-editorjs="on" data-editor-type="mail" data-editor-preserve-lines="1"<?= EditorVariableCatalogService::attributes(CustomerDocumentActionText::catalog()) ?>><?= e($recoveryInput->editor($decisionRecoveryAction,'comment')) ?></textarea><div class="wc-actions uk-margin-small-top"><?php if ($canApprove): ?><?= Ui::button('Freigeben', '', 'primary', 'check', ['type'=>'submit','name'=>'document_action','value'=>'approve','disabled'=>$actionUnavailable('approve')]) ?><?php endif; ?><?php if ($canReject): ?><?= Ui::button('Ablehnen', '', 'danger', 'close', ['type'=>'submit','name'=>'document_action','value'=>'reject','disabled'=>$actionUnavailable('reject')]) ?><?php endif; ?></div></form><?php endif; ?>
        </div></section>
        <section class="wc-card uk-margin-top"><div class="wc-card__header"><div><h3 class="wc-card__title">Downloads</h3><p class="wc-card__subtitle"><?= count($downloads) ?> protokolliert</p></div></div><div class="wc-card__body"><?php foreach ($downloads as $download): ?><div class="uk-margin-small-bottom"><strong><?= e(date('d.m.Y H:i:s', strtotime((string)$download['created_at']))) ?></strong><div class="w-small w-muted"><?= e((string)($download['client_ip'] ?: 'IP unbekannt')) ?> · <?= e((string)$download['filename']) ?></div></div><?php endforeach; ?><?php if (!$downloads): ?><div class="w-small w-muted">Noch kein öffentlicher Download.</div><?php endif; ?></div></section>
        <section class="wc-card uk-margin-top"><div class="wc-card__header"><div><h3 class="wc-card__title">Verlauf</h3></div></div><div class="wc-card__body"><ul class="uk-list uk-list-divider"><?php foreach ($events as $event): ?><li><strong><?= e((string)$event['event_type']) ?></strong><div class="w-small w-muted"><?= e(date('d.m.Y H:i', strtotime((string)$event['created_at']))) ?> · <?= e((string)($event['user_name'] ?: 'System')) ?><?= !empty($event['recipient_email']) ? ' · '.e((string)$event['recipient_email']) : '' ?></div><?php if (!empty($event['comment'])): ?><div><?= nl2br(e((string)$event['comment'])) ?></div><?php endif; ?></li><?php endforeach; ?></ul></div></section>
    </aside>
</div>
<?php page_end(); ?>
