<?php

\page_start('Adressbuch-Synchronisierung', 'WeConnect-Ansprechpartner mit dem persönlichen Microsoft-Adressbuch abgleichen');

$isFieldSales = !empty($addressBook['is_field_sales']);
$available = !empty($addressBook['available']);
$connected = !empty($addressBook['connected']);
$connection = is_array($addressBook['connection'] ?? null) ? $addressBook['connection'] : [];
$email = trim((string)($connection['microsoft_email'] ?? ''));
$assignedCustomers = count(array_unique(array_map('intval', (array)($addressBook['eligible_customer_ids'] ?? []))));
$queueSummary = is_array($addressBook['queue_summary'] ?? null) ? $addressBook['queue_summary'] : [];
$queuePending = max(0, (int)($queueSummary['pending'] ?? 0));
$queueFailed = max(0, (int)($queueSummary['failed'] ?? 0));
$connectUrl = '/system/leads/microsoft/connect?mode=contacts&return='.rawurlencode('/system/address-book-sync');
if ($email !== '') {
    $connectUrl .= '&login_hint='.rawurlencode($email);
}

if (($loadErrorReference ?? '') !== '') {
    echo '<div class="uk-alert-danger" uk-alert><strong>Status konnte nicht geladen werden.</strong><br>Fehlerreferenz: <code>'.e((string)$loadErrorReference).'</code></div>';
}
if (isset($_GET['address_book_error'])) {
    echo '<div class="uk-alert-danger" uk-alert><strong>Adressbuch-Synchronisierung fehlgeschlagen.</strong>'
        .(!empty($_GET['reason']) ? '<br>Grund: '.e((string)$_GET['reason']) : '')
        .(!empty($_GET['ref']) ? '<br>Fehlerreferenz: <code>'.e((string)$_GET['ref']).'</code>' : '')
        .'</div>';
}
if (isset($_GET['address_book_bulk_queued'])) {
    $total = max(0, (int)($_GET['total'] ?? 0));
    $queued = max(0, (int)($_GET['queued'] ?? 0));
    $failed = max(0, (int)($_GET['failed'] ?? 0));
    if ($total === 0) {
        echo '<div class="uk-alert-primary" uk-alert>Es wurden keine aktiven Ansprechpartner bei Ihren zugeordneten Kunden gefunden.</div>';
    } elseif ($failed > 0) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Synchronisierung teilweise eingereiht.</strong> '.e((string)$queued).' von '.e((string)$total).' Kontakten wurden vorgemerkt; bei '.e((string)$failed).' Kontakten ist ein Fehler aufgetreten.</div>';
    } else {
        echo '<div class="uk-alert-primary" uk-alert><strong>Synchronisierung eingereiht.</strong> Alle '.e((string)$queued).' betreffenden Kontakte werden im Hintergrund verarbeitet.</div>';
    }
}
if (isset($_GET['queue_processed'])) {
    echo '<div class="uk-alert-success" uk-alert><strong>Queue verarbeitet.</strong> '
        .(int)($_GET['processed'] ?? 0).' geprüft, '
        .(int)($_GET['synced'] ?? 0).' synchronisiert, '
        .(int)($_GET['failed'] ?? 0).' fehlgeschlagen, '
        .(int)($_GET['pending'] ?? 0).' weiterhin offen.</div>';
}
if (isset($_GET['queue_process_error'])) {
    echo '<div class="uk-alert-danger" uk-alert><strong>Queue konnte nicht verarbeitet werden.</strong>'
        .(!empty($_GET['ref']) ? '<br>Fehlerreferenz: <code>'.e((string)$_GET['ref']).'</code>' : '')
        .'</div>';
}
?>

<div class="uk-card uk-card-default uk-card-body w-card">
    <div class="w-section-heading">
        <div>
            <h2 class="uk-margin-remove">Microsoft-Adressbuch</h2>
            <div class="w-small w-muted">Synchronisiert werden aktive Ansprechpartner von Kunden, bei denen Sie als „Kundenbetreuer Standard“ zugeordnet sind.</div>
        </div>
        <?php if ($available): ?>
            <span class="uk-label uk-label-success">Zugriff freigegeben</span>
        <?php elseif ($connected): ?>
            <span class="uk-label uk-label-warning">Berechtigung fehlt</span>
        <?php else: ?>
            <span class="uk-label">Nicht verbunden</span>
        <?php endif; ?>
    </div>

    <?php if (!$isFieldSales): ?>
        <div class="uk-alert-primary uk-margin-top" uk-alert>Die Kontaktsynchronisierung ist ausschließlich für Kundenbetreuer-Benutzer verfügbar.</div>
    <?php elseif (!$available): ?>
        <dl class="uk-description-list uk-margin-top">
            <dt>Microsoft-Konto</dt>
            <dd><?= $email !== '' ? e($email) : 'Noch nicht verbunden' ?></dd>
            <dt>Zugeordnete Kunden</dt>
            <dd><?= (int)$assignedCustomers ?></dd>
        </dl>
        <a class="uk-button uk-button-primary" href="<?= e($connectUrl) ?>"><span uk-icon="microsoft"></span> <?= $connected ? 'Adressbuch-Zugriff freigeben' : 'Microsoft-Konto verbinden' ?></a>
        <div class="w-small w-muted uk-margin-small-top">Erforderliche Microsoft-Berechtigung: Contacts.ReadWrite</div>
    <?php else: ?>
        <dl class="uk-description-list uk-margin-top">
            <dt>Status</dt>
            <dd>Adressbuchzugriff ist freigegeben.</dd>
            <dt>Microsoft-Konto</dt>
            <dd><?= $email !== '' ? e($email) : 'Verbunden' ?></dd>
            <dt>Zugeordnete Kunden</dt>
            <dd><?= (int)$assignedCustomers ?></dd>
            <dt>Automatische Synchronisierung</dt>
            <dd>Beim Speichern wird der Kontakt eingereiht; der Cronjob verarbeitet die Queue minütlich.</dd>
            <dt>Queue-Status</dt>
            <dd><?= (int)$queuePending ?> offen<?= $queueFailed > 0 ? ' · '.(int)$queueFailed.' dauerhaft fehlgeschlagen' : '' ?></dd>
        </dl>
        <form method="post" action="/system/customer-contacts/address-book-sync-all" onsubmit="return confirm('Alle aktiven Ansprechpartner Ihrer zugeordneten Kunden jetzt synchronisieren?');">
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="address_book">
            <button class="uk-button uk-button-primary" type="submit"><span uk-icon="refresh"></span> Alle Kontakte einreihen</button>
            <a class="uk-button uk-button-default" href="/system/customer-contacts">Ansprechpartner anzeigen</a>
        </form>
    <?php endif; ?>
</div>

<?php if (is_array($adminQueue ?? null)): ?>
    <?php
    $adminSummary = is_array($adminQueue['summary'] ?? null) ? $adminQueue['summary'] : [];
    $adminRecent = is_array($adminQueue['recent'] ?? null) ? $adminQueue['recent'] : [];
    $queueCron = is_array($adminQueue['cron'] ?? null) ? $adminQueue['cron'] : [];
    $reconciliationCron = is_array($adminQueue['reconciliation_cron'] ?? null) ? $adminQueue['reconciliation_cron'] : [];
    $lastSync = is_array($adminQueue['last_sync'] ?? null) ? $adminQueue['last_sync'] : [];
    ?>
    <div class="uk-card uk-card-default uk-card-body w-card uk-margin-top">
        <div class="w-section-heading">
            <div>
                <h2 class="uk-margin-remove">Administrative Überwachung</h2>
                <div class="w-small w-muted">Queue, Cron-Lebenszeichen und letzte Verarbeitung für alle Kundenbetreuer-Benutzer.</div>
            </div>
            <form method="post" action="/system/customer-contacts/address-book-process-queue" onsubmit="return confirm('Alle aktuell fälligen Adressbuch-Aufträge jetzt verarbeiten?');">
                <?= csrf_field() ?>
                <button class="uk-button uk-button-primary uk-button-small" type="submit"><span uk-icon="play"></span> Queue jetzt verarbeiten</button>
            </form>
        </div>

        <div class="uk-grid-small uk-child-width-1-2 uk-child-width-1-5@l uk-margin-top" uk-grid>
            <div><div class="uk-card uk-card-muted uk-card-body uk-padding-small"><strong><?= (int)($adminSummary['queued'] ?? 0) ?></strong><div class="w-small w-muted">Wartend</div></div></div>
            <div><div class="uk-card uk-card-muted uk-card-body uk-padding-small"><strong><?= (int)($adminSummary['running'] ?? 0) ?></strong><div class="w-small w-muted">In Verarbeitung</div></div></div>
            <div><div class="uk-card uk-card-muted uk-card-body uk-padding-small"><strong><?= (int)($adminSummary['completed'] ?? 0) ?></strong><div class="w-small w-muted">Erfolgreich synchronisiert</div></div></div>
            <div><div class="uk-card uk-card-muted uk-card-body uk-padding-small"><strong><?= (int)($adminSummary['skipped'] ?? 0) ?></strong><div class="w-small w-muted">Übersprungen</div></div></div>
            <div><div class="uk-card uk-card-muted uk-card-body uk-padding-small"><strong><?= (int)($adminSummary['failed'] ?? 0) ?></strong><div class="w-small w-muted">Dauerhaft fehlgeschlagen</div></div></div>
        </div>

        <dl class="uk-description-list uk-margin-top">
            <dt>Queue-Cron</dt>
            <dd><?= e(\App\Services\CronStatusService::line($queueCron)) ?></dd>
            <dt>Automatischer Komplettabgleich</dt>
            <dd><?= e(\App\Services\CronStatusService::line($reconciliationCron)) ?></dd>
            <?php if ($reconciliationCron !== []): ?>
                <dd class="w-small w-muted">
                    <?= (int)($reconciliationCron['contacts'] ?? 0) ?> Kontakte geprüft ·
                    <?= (int)($reconciliationCron['queued'] ?? 0) ?> eingereiht ·
                    <?= (int)($reconciliationCron['skipped'] ?? 0) ?> ohne verfügbare Verbindung übersprungen ·
                    <?= (int)($reconciliationCron['failed'] ?? 0) ?> fehlerhaft
                </dd>
            <?php endif; ?>
            <dt>Letzte erfolgreiche Kontaktsynchronisierung</dt>
            <dd>
                <?php if ($lastSync === []): ?>
                    Noch keine
                <?php else: ?>
                    <?= e(trim((string)($lastSync['contact_name'] ?? '')) ?: 'Unbekannter Ansprechpartner') ?>
                    · <?= e((string)($lastSync['customer_name'] ?? 'Unbekannter Kunde')) ?>
                    · <?= e((string)($lastSync['user_email'] ?? 'Unbekannter Benutzer')) ?>
                    · <?= e((string)($lastSync['synced_at'] ?? '')) ?>
                <?php endif; ?>
            </dd>
        </dl>
    </div>

    <div class="uk-card uk-card-default w-card w-table-card uk-margin-top">
        <div class="uk-card-header"><h2 class="w-card-title">Letzte Queue-Einträge</h2></div>
        <div class="w-table-wrap">
            <table class="uk-table uk-table-divider uk-table-small">
                <thead><tr><th>Status</th><th>Ansprechpartner</th><th>Kunde</th><th>Microsoft-Benutzer</th><th>Versuche</th><th>Aktualisiert</th><th>Hinweis</th></tr></thead>
                <tbody>
                <?php if ($adminRecent === []): ?>
                    <tr><td colspan="7" class="w-muted">Noch keine Queue-Einträge vorhanden.</td></tr>
                <?php else: ?>
                    <?php foreach ($adminRecent as $job): ?>
                        <?php
                        $jobStatus = (string)($job['status'] ?? '');
                        $labelClass = $jobStatus === 'completed' ? 'uk-label-success' : ($jobStatus === 'failed' ? 'uk-label-danger' : ($jobStatus === 'running' ? 'uk-label-warning' : ''));
                        $jobStatusLabel = [
                            'queued' => 'wartend',
                            'running' => 'in Verarbeitung',
                            'completed' => 'synchronisiert',
                            'skipped' => 'übersprungen',
                            'failed' => 'fehlgeschlagen',
                        ][$jobStatus] ?? ($jobStatus !== '' ? $jobStatus : '—');
                        ?>
                        <tr>
                            <td><span class="uk-label <?= e($labelClass) ?>"><?= e($jobStatusLabel) ?></span></td>
                            <td><?= e(trim((string)($job['contact_name'] ?? '')) ?: ('#'.(int)($job['customer_contact_id'] ?? 0))) ?><div class="w-small w-muted"><?= e((string)($job['contact_email'] ?? '')) ?></div></td>
                            <td><?= e((string)($job['customer_name'] ?? '—')) ?></td>
                            <td><?= e((string)($job['user_email'] ?? ('#'.(int)($job['user_id'] ?? 0)))) ?></td>
                            <td><?= (int)($job['attempts'] ?? 0) ?></td>
                            <td><?= e((string)($job['updated_at'] ?? '—')) ?></td>
                            <td><?= e((string)($job['last_error'] ?? '')) ?: '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<style>
.w-section-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
@media(max-width:640px){.w-section-heading{flex-direction:column}.uk-button{margin-bottom:8px}}
</style>

<?php \page_end(); ?>
