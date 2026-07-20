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
    if (isset($_GET['resent'])) { echo '<div class="uk-alert-success" uk-alert>Benachrichtigung wurde erneut an die Sysadmins gesendet.</div>'; }
    if (isset($_GET['mail_failed'])) { echo '<div class="uk-alert-danger" uk-alert>Die Benachrichtigung konnte nicht gesendet werden. Der genaue Fehler steht unter Zustellung.</div>'; }
    if (isset($_GET['confirmation_resent'])) { echo '<div class="uk-alert-success" uk-alert>Die Eingangsbestätigung wurde erneut an den einreichenden Benutzer gesendet.</div>'; }
    if (isset($_GET['confirmation_failed'])) { echo '<div class="uk-alert-danger" uk-alert>Die Eingangsbestätigung konnte nicht gesendet werden. Der genaue Fehler steht unter Zustellung.</div>'; }
    echo '<div class="w-actionbar"><div><span class="uk-label '.e($statusClasses[(string)$suggestion['status']] ?? 'w-badge-inactive').'">'.e($statusLabels[(string)$suggestion['status']] ?? (string)$suggestion['status']).'</span> <span class="uk-label w-badge-inactive">'.e($categoryLabels[(string)$suggestion['category']] ?? (string)$suggestion['category']).'</span></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/settings/improvement-suggestions"><span uk-icon="arrow-left"></span> Übersicht</a></div></div>';
    echo '<div class="uk-grid-medium w-improvement-detail-grid" uk-grid><div class="uk-width-2-3@l"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="w-card-title">'.e((string)$suggestion['subject']).'</h2><div style="white-space:pre-wrap">'.e((string)$suggestion['description']).'</div><hr><dl class="uk-description-list uk-description-list-divider"><dt>Formular geöffnet auf</dt><dd>'.($safePageUrl !== '' ? '<a href="'.e($safePageUrl).'" target="_blank" rel="noopener">'.e($safePageUrl).'</a>' : e((string)($suggestion['page_url'] ?: '—'))).'</dd><dt>Vorherige Seite / Herkunft</dt><dd>'.($safeReferrerUrl !== '' ? '<a href="'.e($safeReferrerUrl).'" target="_blank" rel="noopener noreferrer">'.e($safeReferrerUrl).'</a>' : '<span class="w-muted">Nicht vom Browser übermittelt</span>').'</dd><dt>Erfasst durch</dt><dd>'.e(trim((string)$suggestion['user_name']) ?: '—').(trim((string)$suggestion['user_email']) !== '' ? ' · <a href="mailto:'.e((string)$suggestion['user_email']).'">'.e((string)$suggestion['user_email']).'</a>' : '').'</dd><dt>IP-Adresse</dt><dd><code>'.e((string)($suggestion['client_ip'] ?: '—')).'</code></dd><dt>User-Agent</dt><dd class="w-small">'.e((string)($suggestion['user_agent'] ?: '—')).'</dd></dl></div>';
    if (!empty($suggestion['screenshot_path'])) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><div class="w-actionbar"><div><h2 class="w-card-title">Screenshot der gesamten Seite</h2><p class="w-card-subtitle">'.number_format(((int)($suggestion['screenshot_size'] ?? 0))/1024, 1, ',', '.').' KB</p></div><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/improvement-suggestions/screenshot?id='.$id.'" target="_blank"><span uk-icon="expand"></span> Original öffnen</a></div><a href="/admin/settings/improvement-suggestions/screenshot?id='.$id.'" target="_blank"><img src="/admin/settings/improvement-suggestions/screenshot?id='.$id.'" alt="Screenshot zu Verbesserung #'.$id.'" style="width:100%;height:auto;border:1px solid #e4e8ef;border-radius:10px"></a></div>';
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
