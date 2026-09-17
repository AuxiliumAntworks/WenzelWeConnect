<section class="w-form-panel uk-margin-large-top" aria-labelledby="backup-history-title">
    <h2 class="w-card-title" id="backup-history-title">Backup-Protokolle</h2>
    <p class="w-small w-muted">Dauerhaft gespeicherte Läufe · neueste zuerst · 50 Einträge pro Seite. Angezeigt werden die vom Backup-Skript gemeldeten Ergebnisse. Frühere Läufe sind nur verfügbar, soweit sie gespeichert wurden.</p>
    <?php if (!empty($backupHistoryError)): ?>
        <div class="uk-alert-danger" uk-alert><?= e($backupHistoryError) ?></div>
    <?php elseif (!$backupHistory): ?>
        <div class="uk-alert-primary" uk-alert>Es sind noch keine Backup-Protokolle vorhanden.</div>
    <?php else: ?>
        <div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small">
            <thead><tr><th>Backup-Lauf</th><th>Ergebnis</th><th>Ziel</th><th>Mailbericht</th><th>Protokoll</th></tr></thead>
            <tbody><?php foreach ($backupHistory as $report): ?>
                <tr>
                    <td><?= e(substr($report['run_id'],8,2).'.'.substr($report['run_id'],5,2).'.'.substr($report['run_id'],0,4).' '.substr($report['run_id'],11,2).':'.substr($report['run_id'],13,2).':'.substr($report['run_id'],15,2)) ?></td>
                    <td class="<?= $report['backup_status'] === 'success' ? 'uk-text-success' : 'uk-text-danger' ?>"><?= $report['backup_status'] === 'success' ? 'Erfolgreich' : 'Fehlgeschlagen' ?></td>
                    <td><?= $report['mode'] === 'local' ? 'Lokal' : 'OneDrive' ?></td>
                    <td><?= $report['mail_sent'] === null ? 'Nicht bestätigt' : ((int)$report['mail_sent'] === 1 ? 'Versendet' : 'Versand fehlgeschlagen') ?></td>
                    <td><details><summary>Details anzeigen</summary>
                        <div class="w-small uk-margin-small-top">Lauf: <?= e($report['run_id']) ?><br>
                        <?php if ($report['exit_code'] !== null): ?>Exit-Code: <?= (int)$report['exit_code'] ?><br><?php endif; ?>
                        <?php if (!empty($report['error_line'])): ?>Skriptzeile: <?= (int)$report['error_line'] ?><br><?php endif; ?>
                        <?php if ($report['backup_prefix'] !== ''): ?>
                            <?php foreach (['_backup-files.zip','_backup-database.zip','_backup-report.txt','_backup-sha.txt'] as $suffix): ?><?= e($report['backup_prefix'].$suffix) ?><br><?php endforeach; ?>
                        <?php else: ?>Für diesen älteren Bericht sind keine weiteren Details gespeichert.<?php endif; ?>
                        </div>
                    </details></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    <?php endif; ?>
</section>
