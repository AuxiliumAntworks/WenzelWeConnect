<?php
declare(strict_types=1);
page_start('Backup-Protokolle', 'Dauerhafte Historie der gemeldeten Backup-Läufe.');
?>
<a class="uk-button uk-button-default" href="/system/settings/backups"><span uk-icon="arrow-left"></span> Backup-Einstellungen</a>
<?php require __DIR__.'/backup-history.php'; ?>
<?php if ($backupHistoryError === ''): ?>
    <nav class="uk-flex uk-flex-middle uk-flex-between uk-margin-top" aria-label="Protokollseiten">
        <span class="w-small w-muted"><?= (int)$historyPage['total'] ?> Protokolle · Seite <?= (int)$historyPage['page'] ?> von <?= (int)$historyPage['pages'] ?></span>
        <div>
            <?php if ($historyPage['page'] > 1): ?><a class="uk-button uk-button-default" href="/system/settings/backups/logs?page=<?= (int)$historyPage['page'] - 1 ?>" rel="prev">Neuere</a><?php endif; ?>
            <?php if ($historyPage['page'] < $historyPage['pages']): ?><a class="uk-button uk-button-default" href="/system/settings/backups/logs?page=<?= (int)$historyPage['page'] + 1 ?>" rel="next">Ältere</a><?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
<?php page_end(); ?>
