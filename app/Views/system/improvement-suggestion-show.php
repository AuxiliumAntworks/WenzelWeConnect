<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\TrustedNetworkService;

page_start('Verbesserung #'.$id, 'Erfasst am '.e(date('d.m.Y H:i', strtotime((string)$suggestion['created_at']))).' Uhr · nur für Sysadmins');
    if (isset($_GET['saved'])) { echo '<div class="uk-alert-success" uk-alert>Status wurde gespeichert.</div>'; }
    if (isset($_GET['status_notified'])) { echo '<div class="uk-alert-success" uk-alert>Der Absender wurde über die Statusänderung informiert.</div>'; }
    if (isset($_GET['status_mail_failed'])) { echo '<div class="uk-alert-danger" uk-alert>Der Status wurde gespeichert, die Benachrichtigung an den Absender konnte jedoch nicht gesendet werden.'.($statusMailError !== '' ? '<br>'.e($statusMailError) : '').'</div>'; }
    if (isset($_GET['resent'])) { echo '<div class="uk-alert-success" uk-alert>Benachrichtigung wurde erneut an die Sysadmins gesendet.</div>'; }
    if (isset($_GET['mail_failed'])) { echo '<div class="uk-alert-danger" uk-alert>Die Benachrichtigung konnte nicht gesendet werden. Der genaue Fehler steht unter Zustellung.</div>'; }
    if (isset($_GET['confirmation_resent'])) { echo '<div class="uk-alert-success" uk-alert>Die Eingangsbestätigung wurde erneut an den einreichenden Benutzer gesendet.</div>'; }
    if (isset($_GET['confirmation_failed'])) { echo '<div class="uk-alert-danger" uk-alert>Die Eingangsbestätigung konnte nicht gesendet werden. Der genaue Fehler steht unter Zustellung.</div>'; }
    if (isset($_GET['reply_sent'])) { echo '<div class="uk-alert-success" uk-alert>Die Antwort wurde an den Absender gesendet und im Vorgang protokolliert.</div>'; }
    if (isset($_GET['reply_failed'])) { echo '<div class="uk-alert-danger" uk-alert>Die Antwort konnte nicht gesendet werden. Bitte ausgewählte Bilder vor einem erneuten Versand nochmals hinzufügen.'.($replyFormError !== '' ? '<br>'.e($replyFormError) : '').'</div>'; }
    echo '<div class="w-actionbar"><div><span class="uk-label '.e($statusClasses[(string)$suggestion['status']] ?? 'w-badge-inactive').'">'.e($statusLabels[(string)$suggestion['status']] ?? (string)$suggestion['status']).'</span> <span class="uk-label w-badge-inactive">'.e($categoryLabels[(string)$suggestion['category']] ?? (string)$suggestion['category']).'</span></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/improvement-suggestions"><span uk-icon="arrow-left"></span> Übersicht</a></div></div>';
    echo '<div class="uk-grid-medium w-improvement-detail-grid" uk-grid><div class="uk-width-2-3@l"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">'.e((string)$suggestion['subject']).'</h2><div style="white-space:pre-wrap">'.e((string)$suggestion['description']).'</div><hr><dl class="uk-description-list uk-description-list-divider"><dt>Formular geöffnet auf</dt><dd>'.($safePageUrl !== '' ? '<a href="'.e($safePageUrl).'" target="_blank" rel="noopener">'.e($safePageUrl).'</a>' : e((string)($suggestion['page_url'] ?: '—'))).'</dd><dt>Vorherige Seite / Herkunft</dt><dd>'.($safeReferrerUrl !== '' ? '<a href="'.e($safeReferrerUrl).'" target="_blank" rel="noopener noreferrer">'.e($safeReferrerUrl).'</a>' : '<span class="w-muted">Nicht vom Browser übermittelt</span>').'</dd><dt>Erfasst durch</dt><dd>'.e(trim((string)$suggestion['user_name']) ?: '—').(trim((string)$suggestion['user_email']) !== '' ? ' · <a href="mailto:'.e((string)$suggestion['user_email']).'">'.e((string)$suggestion['user_email']).'</a>' : '').'</dd><dt>IP-Adresse</dt><dd><code>'.e((string)($suggestion['client_ip'] ?: '—')).'</code></dd><dt>User-Agent</dt><dd class="w-small">'.e((string)($suggestion['user_agent'] ?: '—')).'</dd></dl></div>';
    echo '<form id="reply-form" method="post" enctype="multipart/form-data" action="/system/settings/improvement-suggestions/show" class="uk-card uk-card-default uk-card-body w-card uk-margin-top" onsubmit="return confirm(&quot;Antwort jetzt an '.e($replyRecipient).' senden?&quot;);">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="reply"><div class="w-actionbar uk-margin-remove"><div><h2 class="w-card-title">Antwort an Absender</h2><p class="w-card-subtitle">Die Nachricht wird über den zentral konfigurierten System-Mailversand gesendet und im Vorgang protokolliert.</p></div></div>';
    if (!$replyRecipientValid) {
        echo '<div class="uk-alert-danger" uk-alert>Beim Absender ist keine gültige E-Mail-Adresse hinterlegt. Ein Versand ist deshalb nicht möglich.</div>';
    }
    if ($replySchemaError !== '') {
        echo '<div class="uk-alert-danger" uk-alert>Die Antwortprotokollierung ist nicht verfügbar: '.e($replySchemaError).'</div>';
    }
    echo '<div class="uk-grid-small" uk-grid><div class="uk-width-1-1"><label class="uk-form-label">Empfänger</label><input class="uk-input" type="email" value="'.e($replyRecipient).'" readonly></div><div class="uk-width-1-1"><label class="uk-form-label" for="replySubject">Betreff</label><input class="uk-input" id="replySubject" name="reply_subject" maxlength="190" value="'.e($replyFormSubject).'" required></div><div class="uk-width-1-1"><label class="uk-form-label" for="replyMessage">Nachricht</label><textarea class="uk-textarea" id="replyMessage" name="reply_message" data-editorjs="off" rows="9" maxlength="20000" placeholder="Antwort an den Absender formulieren …" required>'.e($replyFormMessage).'</textarea></div>';
    require __DIR__.'/improvement-reply-images.php';
    echo '<div class="uk-width-1-1 uk-text-right"><button class="uk-button w-primary" type="submit"'.(!$replyRecipientValid || $replySchemaError !== '' ? ' disabled' : '').'><span uk-icon="mail"></span> Antwort senden</button></div></div></form>';
    if ($suggestionReplies) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">Antwortverlauf</h2><div class="uk-margin-small-top">';
        foreach ($suggestionReplies as $replyRow) {
            $replyStatus = (string)($replyRow['status'] ?? 'pending');
            $replyStatusLabel = ['sent'=>'Gesendet','failed'=>'Fehlgeschlagen','pending'=>'In Versand'][$replyStatus] ?? $replyStatus;
            $replyStatusClass = $replyStatus === 'sent' ? 'uk-label-success' : ($replyStatus === 'failed' ? 'uk-label-danger' : 'uk-label-warning');
            $replyTime = !empty($replyRow['sent_at']) ? (string)$replyRow['sent_at'] : (string)($replyRow['created_at'] ?? '');
            echo '<article class="uk-padding-small uk-margin-small-bottom" style="border:1px solid #e4e8ef;border-radius:10px"><div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:8px"><strong>'.e((string)$replyRow['subject']).'</strong><span class="uk-label '.e($replyStatusClass).'">'.e($replyStatusLabel).'</span></div><div class="w-small w-muted uk-margin-small-top">An '.e((string)$replyRow['recipient_email']).' · '.e(trim((string)($replyRow['sender_name'] ?? '')) ?: 'Systemadministration').($replyTime !== '' ? ' · '.e(date('d.m.Y H:i', strtotime($replyTime))).' Uhr' : '').'</div><div class="uk-margin-small-top" style="white-space:pre-wrap">'.e((string)$replyRow['body_text']).'</div>'.(!empty($replyRow['error_message']) ? '<div class="uk-alert-danger uk-margin-small-top" uk-alert>'.e((string)$replyRow['error_message']).'</div>' : '');
            require __DIR__.'/improvement-reply-history-images.php';
            echo '</article>';
        }
        echo '</div></div>';
    }
    if (!empty($suggestion['screenshot_path'])) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><div class="w-actionbar"><div><h2 class="w-card-title">Screenshot der gesamten Seite</h2><p class="w-card-subtitle">'.number_format(((int)($suggestion['screenshot_size'] ?? 0))/1024, 1, ',', '.').' KB</p></div><a class="uk-button uk-button-default uk-button-small" href="/system/settings/improvement-suggestions/screenshot?id='.$id.'" target="_blank"><span uk-icon="expand"></span> Original öffnen</a></div><a href="/system/settings/improvement-suggestions/screenshot?id='.$id.'" target="_blank"><img src="/system/settings/improvement-suggestions/screenshot?id='.$id.'" alt="Screenshot zu Verbesserung #'.$id.'" style="width:100%;height:auto;border:1px solid #e4e8ef;border-radius:10px"></a></div>';
    }
    echo '</div><div class="uk-width-1-3@l"><form method="post" class="uk-card uk-card-default uk-card-body w-card">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="status"><h2 class="w-card-title">Bearbeitungsstatus</h2><select class="uk-select" name="status">';
    foreach ($statusLabels as $statusCode=>$statusLabel) { echo '<option value="'.e($statusCode).'"'.selected((string)$suggestion['status'],$statusCode).'>'.e($statusLabel).'</option>'; }
    echo '</select><button class="uk-button w-primary uk-width-1-1 uk-margin-top"><span uk-icon="check"></span> Status speichern</button></form>';
    $notificationRecipients = trim((string)($suggestion['notification_recipients'] ?? ''));
    $notificationError = trim((string)($suggestion['notification_error'] ?? ''));
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">Zustellung an Sysadmin</h2><dl class="uk-description-list uk-description-list-divider"><dt>Empfänger</dt><dd>'.e($notificationRecipients !== '' ? $notificationRecipients : '—').'</dd><dt>Versendet</dt><dd>'.(!empty($suggestion['notification_sent_at']) ? e(date('d.m.Y H:i', strtotime((string)$suggestion['notification_sent_at'])).' Uhr') : '<span class="uk-label uk-label-danger">Nicht versendet</span>').'</dd><dt>Fehler</dt><dd>'.e($notificationError !== '' ? $notificationError : '—').'</dd></dl><form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="resend"><button class="uk-button uk-button-default uk-width-1-1"><span uk-icon="mail"></span> Erneut senden</button></form></div>';
    $confirmationRecipient = trim((string)($suggestion['confirmation_recipient'] ?? $suggestion['user_email'] ?? ''));
    $confirmationError = trim((string)($suggestion['confirmation_error'] ?? ''));
    $hasConfirmationColumns = array_key_exists('confirmation_sent_at', $suggestion);
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">Eingangsbestätigung an Benutzer</h2><dl class="uk-description-list uk-description-list-divider"><dt>Empfänger</dt><dd>'.e($confirmationRecipient !== '' ? $confirmationRecipient : '—').'</dd><dt>Versendet</dt><dd>'.(!$hasConfirmationColumns ? '<span class="uk-label uk-label-warning">Migration 223 fehlt</span>' : (!empty($suggestion['confirmation_sent_at']) ? e(date('d.m.Y H:i', strtotime((string)$suggestion['confirmation_sent_at'])).' Uhr') : '<span class="uk-label uk-label-danger">Nicht versendet</span>')).'</dd><dt>Fehler</dt><dd>'.e($confirmationError !== '' ? $confirmationError : '—').'</dd></dl><form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="action" value="resend_confirmation"><button class="uk-button uk-button-default uk-width-1-1"><span uk-icon="mail"></span> Bestätigung erneut senden</button></form></div>';
    if ($metadata) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">Browserdaten</h2><dl class="uk-description-list uk-description-list-divider">';
        foreach ($metadata as $key=>$value) { echo '<dt>'.e((string)$key).'</dt><dd>'.e((string)$value).'</dd>'; }
        echo '</dl></div>';
    }
    echo '</div></div>';
    page_end();
