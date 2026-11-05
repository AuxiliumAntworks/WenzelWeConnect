<?php
declare(strict_types=1);

$approvalModeLabel = (int)$approvalCounts['total'] === 0
    ? 'Noch nicht festgelegt'
    : ($approvalMode === 'any'
        ? 'Eine Freigabe reicht (1 von '.(int)$approvalCounts['total'].')'
        : 'Alle müssen freigeben ('.(int)$approvalCounts['total'].' von '.(int)$approvalCounts['total'].')');
$approverNames = array_values(array_filter(array_map(
    static fn(array $row): string => trim((string)($row['approver_name'] ?? '')),
    $approvalRows
)));
$rowStatusMeta = static fn(string $status): array => match ($status) {
    'approved' => ['Freigegeben', 'uk-label-success'],
    'rejected' => ['Abgelehnt', 'uk-label-danger'],
    'not_required' => ['Nicht mehr erforderlich', 'uk-label'],
    default => ['Offen', 'uk-label-warning'],
};

// Legacy callers retain the exact existing controls and URLs.
$tenantApprovalPage = $tenantApprovalPage ?? false;
$currentUserIsSysadmin = $tenantApprovalPage && ($currentUserIsSysadmin ?? false);
$canRequestApproval = $canRequestApproval ?? true;
$canApprove = $canApprove ?? $currentUserCanDecide;
$canReject = $canReject ?? ($currentUserCanDecide && $currentApproval !== null);
$canViewApprovalPdf = $canViewApprovalPdf ?? true;
$canSendApprovalInternally = $canSendApprovalInternally ?? true;
$approvalUrls = $approvalUrls ?? [
    'show'=>'/system/offers/show?id='.(int)$id,
    'pdf'=>'/system/offers/pdf?id='.(int)$id,
    'internal'=>'/system/offers/send-internal-mail?id='.(int)$id,
    'request'=>'/system/offers/approval/request',
    'approve'=>'/system/offers/approval/approve',
    'reject'=>'/system/offers/approval/reject',
];
$approvalForms = $approvalForms ?? [];
$approvalContextFields = static function(string $action) use ($tenantApprovalPage, $approvalForms): string {
    if (!$tenantApprovalPage || !isset($approvalForms[$action])) { return "\n"; }
    $form = $approvalForms[$action];
    return '<input type="hidden" name="context" value="'.e($form['context']).'"><input type="hidden" name="signature" value="'.e($form['signature']).'">'."\n";
};

page_start('Freigabe · '.(string)$offer['offer_number'], 'Freigabeprozess mit mehreren Freigebenden, Entscheidungsregel und vollständigem Protokoll.');
alert_saved();
if (isset($_GET['pdf_archived'])) { echo '<div class="uk-alert-success" uk-alert>Der freigegebene PDF-Originalstand wurde mit Datum und Uhrzeit archiviert.</div>'; }
if (isset($_GET['pdf_archive_error'])) { echo '<div class="uk-alert-danger" uk-alert>Freigabe wurde gespeichert, der PDF-Originalstand konnte jedoch nicht archiviert werden. Bitte Serverrechte und Migration 174 prüfen.</div>'; }
if (in_array((string)($_GET['approval_error'] ?? ''), ['responsible','approvers'], true)) { echo '<div class="uk-alert-danger" uk-alert>Bitte mindestens eine freigebende Person auswählen.</div>'; }
if (($_GET['approval_error'] ?? '') === 'not_assigned') { echo '<div class="uk-alert-danger" uk-alert>Sie sind für diese offene Freigabe nicht als freigebende Person eingetragen.</div>'; }
if (isset($_GET['approval_action_error'])) { echo '<div class="uk-alert-danger" uk-alert><strong>Die Freigabeaktion konnte nicht gespeichert werden.</strong><br>Fehlerreferenz: <code>'.e((string)($_GET['ref'] ?? '')).'</code></div>'; }
if (isset($_GET['approval_requested'])) { echo '<div class="uk-alert-success" uk-alert>Freigabe wurde angefordert.</div>'; }
if (isset($_GET['approval_mail_sent'])) { echo '<div class="uk-alert-success" uk-alert>Die Freigabemails wurden an alle ausgewählten Personen versendet.</div>'; }
if (isset($_GET['approval_mail_error'])) { echo '<div class="uk-alert-danger" uk-alert>Freigabe wurde protokolliert, aber mindestens eine Freigabemail konnte nicht versendet werden. Details stehen im Freigabe- bzw. Mailprotokoll.</div>'; }
if (isset($_GET['approval_decision_saved'])) { echo '<div class="uk-alert-success" uk-alert>Ihre Entscheidung wurde gespeichert. Weitere Freigaben sind noch offen.</div>'; }
if (isset($_GET['approval_already_decided'])) { echo '<div class="uk-alert-primary" uk-alert>Dieser Freigabeprozess ist bereits abgeschlossen.</div>'; }
if (isset($_GET['approval_approved'])) { echo '<div class="uk-alert-success" uk-alert>Angebot wurde freigegeben.</div>'; }
if (isset($_GET['approval_notice_sent'])) { echo '<div class="uk-alert-success" uk-alert>Der Anforderer und der zugeordnete Kundenbetreuer wurden – soweit mit gültiger E-Mail-Adresse vorhanden – automatisch informiert.</div>'; }
if (isset($_GET['approval_notice_error'])) { echo '<div class="uk-alert-danger" uk-alert>Das Angebot ist freigegeben, die automatische Benachrichtigung konnte jedoch nicht versendet werden. Details stehen im Versand- und Freigabeprotokoll.</div>'; }
if (isset($_GET['approval_rejected'])) { echo '<div class="uk-alert-warning" uk-alert>Freigabe wurde abgelehnt bzw. Änderungen wurden angefordert.</div>'; }
?>
<style>
.wc-approval-picker{margin-top:8px}.wc-approval-picker__toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px}.wc-approval-picker__search{flex:1 1 240px;min-width:0}.wc-approval-picker__count{margin-left:auto;white-space:nowrap}.wc-approval-picker__list{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:8px;max-height:330px;overflow:auto;padding:10px;border:1px solid rgba(17,20,41,.12);border-radius:12px;background:#f8f9fb}.wc-approval-picker__item{display:flex;align-items:flex-start;gap:10px;min-width:0;padding:10px 12px;border:1px solid rgba(17,20,41,.10);border-radius:10px;background:#fff;cursor:pointer;transition:border-color .15s,box-shadow .15s,background .15s}.wc-approval-picker__item:hover{border-color:rgba(130,188,33,.70);background:#fbfdf8}.wc-approval-picker__item:has(input:checked){border-color:#82bc21;box-shadow:0 0 0 1px #82bc21;background:#f7fbea}.wc-approval-picker__item[hidden]{display:none!important}.wc-approval-picker__item-copy{min-width:0}.wc-approval-picker__item-copy strong,.wc-approval-picker__item-copy span{display:block;overflow:hidden;text-overflow:ellipsis}.wc-approval-picker__item-copy strong{color:#111429}.wc-approval-picker__empty{display:none;padding:20px;text-align:center}.wc-approval-picker__empty.is-visible{display:block}
</style>

<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-grid-small uk-margin-bottom" uk-grid>
    <div><a class="uk-button uk-button-default" href="<?= e($approvalUrls['show']) ?>"><span uk-icon="arrow-left"></span> Zur Angebotsseite</a></div>
    <div>
        <?php if ($canViewApprovalPdf): ?><a class="uk-button uk-button-default" href="<?= e($approvalUrls['pdf']) ?>" target="wc-offer-pdf-<?= (int)$id ?>"><span uk-icon="file-pdf"></span> PDF prüfen</a><?php endif; echo "\n"; ?>
        <?php if ($canSendApprovalInternally && \App\Http\TenantAreaBoundary::opens('/system/offers/send-internal-mail')): ?><a class="uk-button uk-button-default" href="<?= e($approvalUrls['internal']) ?>"><span uk-icon="mail"></span> intern senden</a><?php elseif ($canSendApprovalInternally): ?><button class="uk-button uk-button-default" type="button" disabled title="Im aktuellen Mandanten noch nicht freigegeben"><span uk-icon="lock"></span> intern senden</button><?php endif; echo "\n"; ?>
    </div>
</div>

<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">
    <div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap uk-grid-small" uk-grid>
        <div>
            <div class="w-kpi-label">Angebot</div>
            <h2 class="w-card-title uk-margin-remove"><?= e((string)$offer['offer_number']) ?> · <?= e((string)$offer['title']) ?></h2>
            <div class="w-card-subtitle">Kunde: <?= e((string)$offer['customer_name']) ?></div>
        </div>
        <div><span class="uk-label <?= e($approvalMeta['class']) ?>"><span uk-icon="<?= e($approvalMeta['icon']) ?>"></span> <?= e($approvalMeta['label']) ?></span></div>
    </div>
    <div class="uk-grid-small uk-margin-top" uk-grid>
        <div class="uk-width-1-3@m"><div class="w-soft uk-padding-small uk-height-1-1">
            <div class="w-kpi-label">Freigebende</div>
            <strong><?= $approvalRows ? (int)$approvalCounts['total'].' Person'.((int)$approvalCounts['total'] === 1 ? '' : 'en') : 'Noch nicht festgelegt' ?></strong>
            <div class="w-small w-muted"><?= e($approverNames ? implode(', ', $approverNames) : '—') ?></div>
        </div></div>
        <div class="uk-width-1-3@m"><div class="w-soft uk-padding-small uk-height-1-1">
            <div class="w-kpi-label">Angefordert</div>
            <strong><?= e($fmtDateTime($offer['approval_requested_at'] ?? '')) ?></strong>
            <div class="w-small w-muted"><?= e($approvalModeLabel) ?></div>
        </div></div>
        <div class="uk-width-1-3@m"><div class="w-soft uk-padding-small uk-height-1-1">
            <div class="w-kpi-label">Entschieden</div>
            <strong><?= e($fmtDateTime($offer['approval_decided_at'] ?? '')) ?></strong>
            <div class="w-small w-muted"><?= (int)$approvalCounts['approved'] ?> freigegeben · <?= (int)$approvalCounts['pending'] ?> offen</div>
        </div></div>
    </div>
    <?php $approvalNoteHtml = \App\Services\OfferApprovalService::noteHtml($offer['approval_note'] ?? ''); ?>
    <?php if ($approvalNoteHtml !== ''): ?><div class="uk-alert-primary uk-margin-top" uk-alert><strong>Letzte Rückmeldung:</strong><br><?= $approvalNoteHtml ?></div><?php endif; ?>
</div>

<?php if ($approvalRows): ?>
<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom">
    <h3 class="w-section-title">Freigabestatus</h3>
    <div class="uk-overflow-auto">
        <table class="uk-table uk-table-divider uk-table-small">
            <thead><tr><th>Freigebende Person</th><th>Status</th><th>Entschieden</th><th>Rückmeldung</th></tr></thead>
            <tbody>
            <?php foreach ($approvalRows as $approvalRow): $statusMeta=$rowStatusMeta((string)($approvalRow['status'] ?? 'pending')); ?>
                <tr>
                    <td><strong><?= e((string)(($approvalRow['approver_name'] ?? '') ?: 'Kontakt #'.(int)$approvalRow['approver_contact_id'])) ?></strong><div class="w-small w-muted"><?= e((string)($approvalRow['approver_email'] ?? '')) ?></div></td>
                    <td><span class="uk-label <?= e($statusMeta[1]) ?>"><?= e($statusMeta[0]) ?></span></td>
                    <td><?= e($fmtDateTime($approvalRow['decided_at'] ?? '')) ?><div class="w-small w-muted"><?= e((string)($approvalRow['decided_by_name'] ?? '')) ?></div></td>
                    <td><?= \App\Services\OfferApprovalService::noteHtml($approvalRow['comment'] ?? '') ?: '<span class="w-muted">—</span>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="uk-grid-small" uk-grid>
    <div class="uk-width-1-2@m"><div class="uk-card uk-card-default uk-card-body w-card uk-height-1-1">
        <h3 class="w-section-title">Freigabe anfordern / erneut anfordern</h3>
        <p class="w-card-subtitle">Wählen Sie eine oder mehrere Personen und legen Sie fest, wie viele Zustimmungen erforderlich sind.</p>
        <form method="post" action="<?= e($approvalUrls['request']) ?>" data-approval-request-form>
            <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$id ?>"><?= $approvalContextFields('approval.request') ?>
<?php if (!$canRequestApproval): ?><fieldset class="uk-fieldset" disabled inert><?php endif; ?>            <label for="approvalApproverSearch">Freigebende</label>
            <?php if ($approvalContacts): ?>
                <div class="wc-approval-picker" data-approval-approvers>
                    <div class="wc-approval-picker__toolbar">
                        <input class="uk-input wc-approval-picker__search" id="approvalApproverSearch" type="search" placeholder="Name, Bereich, Rolle oder E-Mail suchen …" autocomplete="off" data-approval-search>
                        <button type="button" class="uk-button uk-button-default uk-button-small" data-approval-select-visible>Alle Treffer auswählen</button>
                        <button type="button" class="uk-button uk-button-default uk-button-small" data-approval-clear>Auswahl aufheben</button>
                        <span class="uk-label wc-approval-picker__count" data-approval-count>0 ausgewählt</span>
                    </div>
                    <div class="wc-approval-picker__list">
                        <?php foreach (\App\Services\PersonNameService::forList($approvalContacts) as $contact):
                            $contactName=trim((string)($contact['name'] ?? '')) ?: 'Kontakt #'.(int)$contact['id'];
                            $contactArea=trim((string)($contact['area_name'] ?? ''));
                            $contactRole=trim((string)($contact['role_name'] ?? ''));
                            $contactEmail=trim((string)($contact['email'] ?? ''));
                            $contactMeta=implode(' · ',array_values(array_filter([$contactArea,$contactRole])));
                            $contactSearch=mb_strtolower(implode(' ',[$contactName,$contactArea,$contactRole,$contactEmail]),'UTF-8');
                        ?>
                            <label class="wc-approval-picker__item" data-approval-person="<?= e($contactSearch) ?>">
                                <input class="uk-checkbox uk-margin-small-top" type="checkbox" name="approver_contact_ids[]" value="<?= (int)$contact['id'] ?>"<?= checked(in_array((int)$contact['id'],$selectedApproverIds,true)) ?>>
                                <span class="wc-approval-picker__item-copy">
                                    <strong><?= e($contactName) ?></strong>
                                    <?php if ($contactMeta !== ''): ?><span class="w-small"><?= e($contactMeta) ?></span><?php endif; ?>
                                    <?php if ($contactEmail !== ''): ?><span class="w-small w-muted"><?= e($contactEmail) ?></span><?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <div class="wc-approval-picker__empty w-muted" data-approval-empty>Keine passende Person gefunden.</div>
                    </div>
                    <div class="uk-alert-danger uk-margin-small-top" hidden data-approval-required>Bitte mindestens eine freigebende Person auswählen.</div>
                </div>
            <?php else: ?>
                <div class="uk-alert-warning" uk-alert>Es sind keine aktiven Freigebenden verfügbar.</div>
            <?php endif; ?>
            <label class="uk-margin-small-top uk-display-block" for="approvalMode">Entscheidung</label>
            <select class="uk-select" id="approvalMode" name="approval_mode" required>
                <option value="any"<?= selected($approvalMode,'any') ?>>1 von X – eine Freigabe reicht</option>
                <option value="all"<?= selected($approvalMode,'all') ?>>Alle von X – alle müssen freigeben</option>
            </select>
            <div class="w-small w-muted uk-margin-small-top">Bei „alle“ beendet eine Ablehnung den Vorgang. Bei „1 von X“ bleibt er nach einer Ablehnung für die übrigen Freigebenden offen.</div>
            <label class="uk-margin-small-top uk-display-block" for="approvalRequestNote">Nachricht / Änderungsbeschreibung</label>
            <textarea class="uk-textarea" id="approvalRequestNote" name="approval_note" rows="5" placeholder="Was soll geprüft werden? Welche Änderungen wurden vorgenommen?"></textarea>
            <button class="uk-button w-primary uk-margin-small-top"><span uk-icon="forward"></span> Freigabe anfordern</button>
<?php if (!$canRequestApproval): ?></fieldset><?php endif; ?>        </form>
    </div></div>
    <div class="uk-width-1-2@m"><div class="uk-card uk-card-default uk-card-body w-card uk-height-1-1">
        <h3 class="w-section-title">Entscheidung / Rückmeldung</h3>
        <?php if ($currentUserCanDecide): ?>
            <?php if ($currentUserIsSysadmin): ?>
                <div class="uk-alert-primary" uk-alert><strong>Sysadmin-Freigabe:</strong> Sie können den Vorgang unabhängig von der gewählten Entscheidungsregel sofort freigeben oder ablehnen.</div>
            <?php elseif ($currentUserIsSuperadmin): ?>
                <div class="uk-alert-primary" uk-alert><strong>Superadmin-Freigabe:</strong> Sie können den Vorgang unabhängig von der gewählten Entscheidungsregel sofort freigeben.</div>
            <?php else: ?>
                <p class="w-card-subtitle">Sie entscheiden als <?= e((string)(($currentApproval['approver_name'] ?? '') ?: 'freigebende Person')) ?>. Regel: <?= e($approvalModeLabel) ?>.</p>
            <?php endif; ?>
            <div class="uk-grid-small" uk-grid>
                <?php if ($canApprove): ?><div class="<?= $canReject ? 'uk-width-1-2' : 'uk-width-1-1' ?>"><form method="post" action="<?= e($approvalUrls['approve']) ?>">
                    <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$id ?>"><?= $approvalContextFields('approval.approve') ?>
                    <textarea class="uk-textarea" name="approval_note" rows="5" placeholder="Freigabe-Kommentar"></textarea>
                    <button class="uk-button w-primary uk-width-1-1 uk-margin-small-top"><span uk-icon="check"></span> <?= $currentUserIsSuperadmin ? 'Als Superadmin freigeben' : 'Freigeben' ?></button>
                </form></div><?php endif; echo "\n"; ?>
                <?php if ($canReject): ?><div class="<?= $canApprove ? 'uk-width-1-2' : 'uk-width-1-1' ?>"><form method="post" action="<?= e($approvalUrls['reject']) ?>">
                    <?= csrf_field() ?><input type="hidden" name="offer_id" value="<?= (int)$id ?>"><?= $approvalContextFields('approval.reject') ?>
                    <textarea class="uk-textarea" name="approval_note" rows="5" placeholder="Änderungswunsch / Ablehnungsgrund"></textarea>
                    <button class="uk-button uk-button-danger uk-width-1-1 uk-margin-small-top"><span uk-icon="ban"></span> Änderungen anfordern</button>
                </form></div><?php endif; ?>
            </div>
        <?php elseif ($approvalStatus === 'requested'): ?>
            <div class="uk-alert-primary" uk-alert>Sie sind nicht als offene freigebende Person eingetragen. Der Fortschritt ist oben sichtbar.</div>
        <?php else: ?>
            <div class="w-empty">Aktuell wartet das Angebot auf keine Entscheidung.</div>
        <?php endif; ?>
    </div></div>
</div>

<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
    <h3 class="w-section-title">Freigabeprotokoll</h3>
    <?php if (!$logs): ?><div class="w-empty">Noch keine Freigabeereignisse vorhanden.</div>
    <?php else: ?><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Zeit</th><th>Aktion</th><th>Benutzer</th><th>Freigebende Person</th><th>Rückmeldung</th></tr></thead><tbody>
    <?php foreach ($logs as $log): $logAction=(string)($log['action'] ?? ''); $logLabel=match($logAction){'requested'=>'Freigabe angefordert','approved'=>'Freigegeben','rejected'=>'Änderung angefordert','approved_partial'=>'Teilfreigabe','rejected_partial'=>'Teilablehnung',default=>$logAction}; ?>
        <tr><td><?= e($fmtDateTime($log['created_at'] ?? '')) ?></td><td><strong><?= e($logLabel) ?></strong></td><td><?= e((string)(($log['user_name'] ?? '') ?: ($log['username'] ?? '—'))) ?></td><td><?= e((string)(($log['responsible_name'] ?? '') ?: '—')) ?></td><td><?= \App\Services\OfferApprovalService::noteHtml($log['note'] ?? '') ?: '<span class="w-muted">—</span>' ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
    <h3 class="w-section-title">Versand-/Abstimmungsprotokoll</h3>
    <?php if (!$mailLogs): ?><div class="w-empty">Noch keine internen oder externen Mailprotokolle vorhanden.</div>
    <?php else: ?><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Zeit</th><th>Status</th><th>Empfänger</th><th>Betreff</th><th>Fehler</th></tr></thead><tbody>
    <?php foreach ($mailLogs as $mailLog): $mailCc=trim((string)($mailLog['cc_email'] ?? '')); ?>
        <tr><td><?= e($fmtDateTime($mailLog['created_at'] ?? '')) ?></td><td><?= e((string)($mailLog['status'] ?? '')) ?></td><td><?= e((string)($mailLog['to_email'] ?? '')) ?><?= $mailCc!==''?'<div class="w-small w-muted">CC: '.e($mailCc).'</div>':'' ?></td><td><?= e((string)($mailLog['subject'] ?? '')) ?></td><td><?= e((string)($mailLog['error_message'] ?? '')) ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<script>
(function(){
    var root=document.querySelector('[data-approval-approvers]');
    if(!root)return;
    var form=root.closest('form');
    var search=root.querySelector('[data-approval-search]');
    var count=root.querySelector('[data-approval-count]');
    var empty=root.querySelector('[data-approval-empty]');
    var required=root.querySelector('[data-approval-required]');
    var rows=function(){return Array.prototype.slice.call(root.querySelectorAll('[data-approval-person]'));};
    var boxes=function(visibleOnly){return rows().filter(function(row){return !visibleOnly||!row.hidden;}).map(function(row){return row.querySelector('input[type="checkbox"]');});};
    var update=function(){
        var selected=boxes(false).filter(function(box){return box.checked;}).length;
        count.textContent=selected+' ausgewählt';
        required.hidden=selected>0;
    };
    search.addEventListener('input',function(){
        var query=(search.value||'').toLocaleLowerCase('de').trim();
        var visible=0;
        rows().forEach(function(row){
            row.hidden=query!==''&&(row.getAttribute('data-approval-person')||'').indexOf(query)===-1;
            if(!row.hidden)visible++;
        });
        empty.classList.toggle('is-visible',visible===0);
    });
    root.querySelector('[data-approval-select-visible]').addEventListener('click',function(){boxes(true).forEach(function(box){box.checked=true;});update();});
    root.querySelector('[data-approval-clear]').addEventListener('click',function(){boxes(false).forEach(function(box){box.checked=false;});update();});
    boxes(false).forEach(function(box){box.addEventListener('change',update);});
    form.addEventListener('submit',function(event){
        if(boxes(false).some(function(box){return box.checked;}))return;
        event.preventDefault();
        required.hidden=false;
        search.focus();
    });
    update();
})();
</script>
<?php page_end(); ?>
