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
$connectUrl = '/admin/leads/microsoft/connect?mode=contacts&return='.rawurlencode('/admin/address-book-sync');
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
?>

<div class="uk-card uk-card-default uk-card-body w-card">
    <div class="w-section-heading">
        <div>
            <h2 class="uk-margin-remove">Microsoft-Adressbuch</h2>
            <div class="w-small w-muted">Synchronisiert werden aktive Ansprechpartner von Kunden, bei denen Sie als „Außendienst Standard“ zugeordnet sind.</div>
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
        <div class="uk-alert-primary uk-margin-top" uk-alert>Die Kontaktsynchronisierung ist ausschließlich für Außendienst-Benutzer verfügbar.</div>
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
        <form method="post" action="/admin/customer-contacts/address-book-sync-all" onsubmit="return confirm('Alle aktiven Ansprechpartner Ihrer zugeordneten Kunden jetzt synchronisieren?');">
            <?= csrf_field() ?>
            <input type="hidden" name="return_to" value="address_book">
            <button class="uk-button uk-button-primary" type="submit"><span uk-icon="refresh"></span> Alle Kontakte einreihen</button>
            <a class="uk-button uk-button-default" href="/admin/customer-contacts">Ansprechpartner anzeigen</a>
        </form>
    <?php endif; ?>
</div>

<style>
.w-section-heading{display:flex;align-items:flex-start;justify-content:space-between;gap:12px}
@media(max-width:640px){.w-section-heading{flex-direction:column}.uk-button{margin-bottom:8px}}
</style>

<?php \page_end(); ?>
