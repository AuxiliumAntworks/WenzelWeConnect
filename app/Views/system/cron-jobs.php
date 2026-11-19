<?php
\page_start('Cronjobs', 'Ein gemeinsamer Schlüssel und sichere direkte PHP-Aufrufe für alle geplanten Aufgaben.');
?>
<?php if (!empty($_GET['rotated'])): ?>
    <div class="uk-alert-warning" uk-alert>
        <strong>System-Cron-Schlüssel erneuert.</strong>
        Alle Plesk-Cronjobs müssen jetzt auf den neuen Schlüssel aktualisiert werden.
    </div>
<?php endif; ?>

<div class="uk-card uk-card-default uk-card-body w-card">
    <h2 class="w-card-title">Gemeinsamer System-Cron-Schlüssel</h2>
    <p class="w-card-subtitle">Dieser Schlüssel gilt für sämtliche Cron-Endpunkte. Schlüssel nicht in URLs verwenden.</p>
    <div class="uk-flex uk-flex-middle" style="gap:8px">
        <input class="uk-input" type="password" id="systemCronKey" value="<?= e($cronKey) ?>" readonly autocomplete="off">
        <button class="uk-button uk-button-default" type="button" id="copySystemCronKey">Schlüssel kopieren</button>
    </div>
    <form method="post" class="uk-margin-top">
        <?= \csrf_field() ?>
        <input type="hidden" name="action" value="rotate">
        <button class="uk-button uk-button-danger" onclick="return confirm('System-Cron-Schlüssel wirklich erneuern? Danach müssen alle Plesk-Aufgaben aktualisiert werden.')">
            Neuen System-Cron-Schlüssel erzeugen
        </button>
    </form>
</div>

<?php
$projectRoot = dirname(__DIR__, 3);
$jobs = [
    ['Europäische Feiertage (KI)', $projectRoot.'/public/cron/european-holidays/index.php', '*/5 * * * *'],
    ['Lead-Benachrichtigungen', $projectRoot.'/public/cron/lead-notifications/index.php', '* * * * *'],
    ['Kalenderabgleich', $projectRoot.'/public/cron/lead-calendar-sync/index.php', '*/5 * * * *'],
    ['Adressbuch-Queue', $projectRoot.'/public/cron/customer-contact-address-book-sync/index.php', '* * * * *'],
    ['Newsletter-Versandqueue', $projectRoot.'/public/cron/newsletters-process/index.php', '* * * * *'],
    ['Kontaktdaten-Prüfung', $projectRoot.'/public/cron/contact-data-completion/index.php', '15 3 * * *'],
    ['Monatliche UID-Prüfung', $projectRoot.'/public/cron/monthly-vat-check/index.php', '*/5 * * * *'],
    ['Shipping.net-Unternehmensabgleich', $projectRoot.'/public/cron/shippingnet-companies/index.php', '0 * * * *'],
    ['Globale 500-Fehlerberichte', $projectRoot.'/tools/process-system-errors.php', '* * * * *'],
    ['Shipping.net-Queue-Worker', $projectRoot.'/public/cron/shippingnet-companies-worker/index.php', '* * * * *'],
    ['Translogica-Testlauf-Worker (Plesk-PHP 8.5)', $projectRoot.'/public/cron/translogica-sync-worker/index.php', '* * * * *'],
    ['BMD-UID-Import', $projectRoot.'/public/cron/address0-bmd-import/index.php', '*/5 * * * *'],
    ['Kundenbetreuer-Reminder', $projectRoot.'/public/cron/sales-reminders/index.php', '0 7 * * *'],
];
?>
<div class="uk-card uk-card-default w-card w-table-card uk-margin-top">
    <div class="uk-card-header"><h2 class="w-card-title">Plesk-Aufgaben</h2></div>
    <div class="uk-alert-primary uk-margin-remove" uk-alert>
        <strong>Aufgabentyp „PHP-Skript ausführen“ verwenden.</strong>
        Bestehende Aufgaben vom Typ „URL abrufen“, die <code>/cron/…?key=…</code> aufrufen, deaktivieren oder löschen.
        Andernfalls laufen sie zusätzlich weiter und erzeugen wegen des alten Schlüssels 403-Einträge im Webserver-Protokoll.
    </div>
    <div class="uk-card-body uk-padding-small">
        <strong>Europäische Feiertage:</strong> <?= e(\App\Services\CronStatusService::line(\App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'european_holidays'))) ?><br>
        <strong>Lead-Benachrichtigungen:</strong> <?= e(\App\Services\CronStatusService::line(is_array($leadNotificationCronStatus ?? null) ? $leadNotificationCronStatus : [])) ?>
        <br><strong>Adressbuch-Queue:</strong> <?= e(\App\Services\CronStatusService::line(is_array($addressBookCronStatus ?? null) ? $addressBookCronStatus : [])) ?>
        <br><strong>Newsletter-Queue:</strong> <?= e(\App\Services\CronStatusService::line(is_array($newsletterCronStatus ?? null) ? $newsletterCronStatus : [])) ?>
    </div>
    <div class="w-table-wrap">
        <table class="uk-table uk-table-divider uk-table-small">
            <thead><tr><th>Aufgabe</th><th>Plesk-Konfiguration</th></tr></thead>
            <tbody>
            <?php foreach ($jobs as [$label, $script, $schedule]): ?>
                <tr>
                    <td><strong><?= e($label) ?></strong></td>
                    <td>
                        <div><code><?= e($script) ?></code></div>
                        <div class="w-small uk-margin-small-top"><strong>Argument:</strong> <?php if (basename($script)==='process-system-errors.php'): ?>keines (nur lokaler CLI-Aufruf)<?php else: ?><code>--key=&lt;System-Cron-Schlüssel&gt;</code><?php endif; ?></div>
                        <div class="w-small uk-margin-small-top"><strong>Zeitplan:</strong> <code><?= e($schedule) ?></code></div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<script>
(function () {
    var button = document.getElementById('copySystemCronKey');
    var input = document.getElementById('systemCronKey');
    if (!button || !input || !navigator.clipboard) return;
    button.addEventListener('click', function () {
        navigator.clipboard.writeText(input.value).then(function () { button.textContent = 'Kopiert'; });
    });
})();
</script>
<?php \page_end(); ?>
