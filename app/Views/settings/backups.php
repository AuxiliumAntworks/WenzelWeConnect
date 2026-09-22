<?php

declare(strict_types=1);

page_start('Backups', 'Konfiguration und Dokumentation der automatischen WeConnect-Sicherung nach Microsoft OneDrive.');
$get = static fn(string $key, string $default = ''): string => (string)($config[$key] ?? $default);
$remoteTarget = $get('RCLONE_REMOTE', 'Onedrive').':'.$get('RCLONE_BASE_PATH', 'WeConnect-Backup');
$disabled = $configWritable && $configError === '' ? '' : ' disabled';
?>

<?php if (!empty($_GET['saved'])): ?>
    <div class="uk-alert-success" uk-alert><strong>Backup-Konfiguration gespeichert.</strong> Sie wird beim nächsten manuellen Lauf oder Cronjob verwendet.</div>
<?php endif; ?>
<?php if ($saveError !== '' || $configError !== ''): ?>
    <div class="uk-alert-danger" uk-alert><strong>Backup-Konfiguration konnte nicht geladen oder gespeichert werden.</strong><br><?= e($saveError !== '' ? $saveError : $configError) ?></div>
<?php endif; ?>

<div class="uk-grid-small uk-child-width-1-3@m" uk-grid>
    <div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-kpi-label">OneDrive-Ziel</div><div class="w-card-title"><?= e($remoteTarget) ?></div><div class="w-small w-muted">Struktur nach Kategorie, Jahr und Monat</div></div></div>
    <div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-kpi-label">Mailbericht</div><div class="w-card-title">weconnect@wenzel-logistics.com</div><div class="w-small w-muted"><?= e(\App\Services\CronStatusService::line(is_array($lastReport ?? null) ? $lastReport : [])) ?></div></div></div>
    <div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-kpi-label">Konfigurationsdatei</div><div class="w-card-title <?= $configPermissions['secure'] ? 'uk-text-success' : 'uk-text-danger' ?>"><?= $configWritable ? 'Schreibbar' : 'Nur lesbar' ?> · <?= $configPermissions['mode'] !== null ? 'Modus '.e($configPermissions['mode']) : 'Modus nicht ermittelbar' ?></div><div class="w-small w-muted"><?= e($configPath) ?> · Modus 600 empfohlen</div></div></div>
</div>

<form method="post" action="/system/settings/backups" class="w-form-panel uk-margin-large-top">
    <?= csrf_field() ?>
    <div class="w-actionbar"><div><h2 class="w-card-title">Backup-Konfiguration</h2><p class="w-card-subtitle">Nur betriebliche Werte sind bearbeitbar. Datenbank-, rclone- und Host-Zugangsdaten werden hier weder angezeigt noch geändert.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/system/system/compatibility"><span uk-icon="check"></span> Voraussetzungen prüfen</a><button class="uk-button w-primary" type="submit"<?= $disabled ?>><span uk-icon="check"></span> Speichern</button></div></div>

    <div class="w-form-section">
        <h3 class="w-section-title">Microsoft OneDrive</h3>
        <div class="uk-grid-small" uk-grid>
            <div class="uk-width-1-3@m"><label>rclone-Remote</label><input class="uk-input" name="RCLONE_REMOTE" value="<?= e($get('RCLONE_REMOTE', 'Onedrive')) ?>" required<?= $disabled ?>><div class="w-small w-muted">Name des eingerichteten Remotes, ohne Doppelpunkt.</div></div>
            <div class="uk-width-2-3@m"><label>Basisordner in OneDrive</label><input class="uk-input" name="RCLONE_BASE_PATH" value="<?= e($get('RCLONE_BASE_PATH', 'WeConnect-Backup')) ?>" required<?= $disabled ?>><div class="w-small w-muted">Darunter entstehen <code>daily</code>, <code>weekly</code>, <code>monthly</code> und <code>yearly</code>.</div></div>
            <div class="uk-width-1-1"><label>HTTPS-Endpunkt für den Mailbericht</label><input class="uk-input" type="url" name="BACKUP_REPORT_URL" value="<?= e($get('BACKUP_REPORT_URL')) ?>" required<?= $disabled ?>><div class="w-small w-muted">Der Endpunkt wird intern mit einem aus dem APP_KEY abgeleiteten X-Cron-Key authentifiziert.</div></div>
        </div>
    </div>

    <div class="w-form-section">
        <h3 class="w-section-title">Zeit und Aufbewahrung</h3>
        <div class="uk-alert-primary" uk-alert>Die Startzeit wird im Plesk-Cronjob festgelegt. Diese Werte steuern, wie lange die jeweiligen Sicherungen in OneDrive erhalten bleiben.</div>
        <div class="uk-grid-small" uk-grid>
            <div class="uk-width-1-3@m"><label>Zeitzone</label><input class="uk-input" name="BACKUP_TIMEZONE" value="<?= e($get('BACKUP_TIMEZONE')) ?>" required<?= $disabled ?>></div>
            <div class="uk-width-1-4@m"><label>Täglich – Tage</label><input class="uk-input" type="number" min="1" max="365" name="DAILY_RETENTION_DAYS" value="<?= e($get('DAILY_RETENTION_DAYS', '14')) ?>" required<?= $disabled ?>></div>
            <div class="uk-width-1-4@m"><label>Wöchentlich – Tage</label><input class="uk-input" type="number" min="7" max="730" name="WEEKLY_RETENTION_DAYS" value="<?= e($get('WEEKLY_RETENTION_DAYS', '56')) ?>" required<?= $disabled ?>></div>
            <div class="uk-width-1-4@m"><label>Monatlich – Tage</label><input class="uk-input" type="number" min="30" max="3650" name="MONTHLY_RETENTION_DAYS" value="<?= e($get('MONTHLY_RETENTION_DAYS', '370')) ?>" required<?= $disabled ?>></div>
            <div class="uk-width-1-4@m"><label>Jährlich – Tage</label><input class="uk-input" type="number" min="365" max="7300" name="YEARLY_RETENTION_DAYS" value="<?= e($get('YEARLY_RETENTION_DAYS', '3650')) ?>" required<?= $disabled ?>></div>
        </div>
    </div>

    <div class="w-form-section">
        <h3 class="w-section-title">Inhalt und lokale Kopie</h3>
        <label>Vom Datenbank-Dump ausgeschlossene Tabellen</label>
        <input class="uk-input" name="DB_EXCLUDED_TABLES" value="<?= e($get('DB_EXCLUDED_TABLES')) ?>"<?= $disabled ?>>
        <div class="w-small w-muted">Kommagetrennte Tabellennamen. Aktuell werden die großen Betriebsprotokolle <code>change_logs</code> und <code>audit_logs</code> nicht exportiert.</div>
        <label class="uk-display-block uk-margin-top"><input class="uk-checkbox" type="checkbox" name="KEEP_LOCAL_AFTER_UPLOAD" value="1"<?= $get('KEEP_LOCAL_AFTER_UPLOAD') === 'true' ? ' checked' : '' ?><?= $disabled ?>> Nach erfolgreichem Upload zusätzlich eine lokale Kopie behalten</label>
        <div class="w-small w-muted">Das lokale Ziel wird aus der geschützten Host-Konfiguration verwendet und ist nicht über diese Oberfläche änderbar.</div>
    </div>

    <div class="uk-margin-top"><button class="uk-button w-primary" type="submit"<?= $disabled ?>><span uk-icon="check"></span> Backup-Konfiguration speichern</button></div>
</form>

<section class="uk-card uk-card-default uk-card-body w-card uk-margin-large-top">
    <h2 class="w-card-title">So funktioniert das Backup</h2>
    <div class="uk-grid-medium uk-child-width-1-2@m" uk-grid>
        <div>
            <h3 class="w-section-title">Ablauf je Lauf</h3>
            <ol>
                <li>Konsistenter MariaDB-Dump mit Transaktion, Triggern, Routinen und Events.</li>
                <li>Eigenes Datenbank-ZIP und vollständiges Projekt-ZIP einschließlich <code>.env</code>, <code>vendor</code>, <code>storage</code> und versteckter Dateien.</li>
                <li><code>.git</code> sowie die oben konfigurierten Protokolltabellen werden ausgeschlossen.</li>
                <li>Beide ZIP-Dateien werden geprüft und erhalten eine SHA-256-Prüfsummendatei.</li>
                <li>Upload nach OneDrive, Bereinigung abgelaufener Sicherungen und E-Mail-Bericht bei Erfolg oder Fehler.</li>
            </ol>
        </div>
        <div>
            <h3 class="w-section-title">Gemeinsame Vierergruppe</h3>
            <pre><code>JJJJMM_TTHHMMSS_backup-database.zip
JJJJMM_TTHHMMSS_backup-files.zip
JJJJMM_TTHHMMSS_backup-report.txt
JJJJMM_TTHHMMSS_backup-sha.txt</code></pre>
            <p class="w-small w-muted">Der Präfix wird einmal beim Start erzeugt und bleibt für alle vier Dateien gleich. Mehrere Läufe pro Tag erzeugen getrennte Vierergruppen und überschreiben einander nicht.</p>
        </div>
    </div>
</section>

<section class="uk-card uk-card-default w-card w-table-card uk-margin-large-top">
    <div class="uk-card-header"><h2 class="w-card-title">Sicherungsstufen</h2></div>
    <div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Stufe</th><th>Erstellung</th><th>OneDrive-Pfad</th><th>Aufbewahrung</th></tr></thead><tbody>
        <tr><td><strong>Täglich</strong></td><td>Bei jedem Lauf</td><td><code><?= e($remoteTarget) ?>/daily/JJJJ/MM/</code></td><td><?= e($get('DAILY_RETENTION_DAYS', '14')) ?> Tage</td></tr>
        <tr><td><strong>Wöchentlich</strong></td><td>Zusätzlich sonntags</td><td><code><?= e($remoteTarget) ?>/weekly/JJJJ/MM/</code></td><td><?= e($get('WEEKLY_RETENTION_DAYS', '56')) ?> Tage</td></tr>
        <tr><td><strong>Monatlich</strong></td><td>Zusätzlich am Monatsersten</td><td><code><?= e($remoteTarget) ?>/monthly/JJJJ/MM/</code></td><td><?= e($get('MONTHLY_RETENTION_DAYS', '370')) ?> Tage</td></tr>
        <tr><td><strong>Jährlich</strong></td><td>Zusätzlich am 1. Januar</td><td><code><?= e($remoteTarget) ?>/yearly/JJJJ/01/</code></td><td><?= e($get('YEARLY_RETENTION_DAYS', '3650')) ?> Tage</td></tr>
    </tbody></table></div>
</section>

<section class="uk-card uk-card-default uk-card-body w-card uk-margin-large-top">
    <h2 class="w-card-title">Plesk-Cronjob</h2>
    <p>Empfohlener täglicher Start um 02:00 Uhr unter dem Plesk-Abonnementbenutzer:</p>
    <pre><code>0 2 * * *
/bin/bash /httpdocs/tools/backup-to-onedrive.sh &gt;&gt; /private/weconnect-backup.log 2&gt;&amp;1</code></pre>
    <p class="w-small w-muted">Die Weboberfläche verändert den Plesk-Cronjob nicht. Nach Konfigurationsänderungen kann die Umgebung über <a href="/system/system/compatibility">System → Kompatibilitätsprüfung</a> geprüft werden.</p>
</section>

<div class="uk-alert-warning uk-margin-large-top" uk-alert><strong>Sicherheit:</strong> Die ZIP-Dateien sind bewusst nicht mit einem zusätzlichen Passwort verschlüsselt und enthalten die <code>.env</code>. Der Schutz erfolgt über Host-Berechtigungen, HTTPS beim Upload und die Zugriffskontrollen von Microsoft 365/OneDrive.</div>

<section class="w-form-panel uk-margin-large-top">
    <h2 class="w-card-title">Backup-Protokolle</h2>
    <p>Alle gespeicherten Backup-Läufe mit Ergebnis, Ziel und Fehlerdetails dauerhaft einsehen.</p>
    <a class="uk-button w-primary" href="/system/settings/backups/logs"><span uk-icon="history"></span> Backup-Protokolle öffnen</a>
</section>

<?php page_end(); ?>
