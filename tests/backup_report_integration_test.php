<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/BackupReportController.php');
$script = (string) file_get_contents($root.'/tools/backup-to-onedrive.sh');

foreach ([
    [$routes, '\'/cron/backup-report\''],
    [$routes, 'BackupReportController::class'],
    [$routes, 'Router::PUBLIC'],
    [$controller, 'private const RECIPIENT = \'weconnect@wenzel-logistics.com\''],
    [$controller, 'hash(\'sha256\', $appKey.self::TOKEN_CONTEXT)'],
    [$controller, '[\'success\', \'failure\']'],
    [$controller, 'preg_match(\'/^\\d{6}_\\d{8}$/\', $backupPrefix)'],
    [$controller, '\\App\\Services\\MailDeliveryService::text'],
    [$controller, 'App\\Services\\CronStatusService::record(\\App\\Core\\Database::pdo(), \'backup_report\''],
    [$controller, 'BackupReportHistoryService::record($historyPdo, $report);'],
    [$controller, "BackupReportHistoryService::record(\$historyPdo, \$report + ['mail_sent'=>true])"],
    [$controller, "BackupReportHistoryService::record(\$historyPdo, \$report + ['mail_sent'=>false])"],
    [$script, 'BACKUP_REPORT_URL'],
    [$script, 'notify_backup "$report_status"'],
    [$script, 'prefix=${BACKUP_PREFIX}'],
    [$script, 'YEARLY_RETENTION_DAYS'],
    [$script, 'upload_snapshot yearly'],
    [$script, 'purge_expired yearly'],
    [$script, 'X-Cron-Key: ${BACKUP_REPORT_TOKEN}'],
] as [$source, $needle]) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('backup reporting integration missing: '.$needle);
    }
}

echo 'backup reporting integration test passed
';
