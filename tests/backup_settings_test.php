<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Services/BackupSettingsService.php';

use App\Services\BackupSettingsService;

$fail = static function (string $message): never {
    throw new RuntimeException($message);
};
$root = sys_get_temp_dir().'/weconnect-backup-settings-'.bin2hex(random_bytes(6));
mkdir($root, 0700, true);
$path = $root.'/.backup.env';
file_put_contents($path, <<<'ENV'
# geschützt
RCLONE_REMOTE=Onedrive
RCLONE_BASE_PATH=WeConnect-Backup
BACKUP_TIMEZONE=CET-1CEST,M3.5.0,M10.5.0/3
BACKUP_REPORT_URL=https://weconnect.wenzel-logistics.com/cron/backup-report
DAILY_RETENTION_DAYS=14
WEEKLY_RETENTION_DAYS=56
MONTHLY_RETENTION_DAYS=370
YEARLY_RETENTION_DAYS=3650
DB_EXCLUDED_TABLES=change_logs,audit_logs
KEEP_LOCAL_AFTER_UPLOAD=false
DB_PASSWORD=must-stay-untouched
ENV
);

try {
    $service = new BackupSettingsService($root);
    foreach ([0600, 0644, 0640, 0666, 0400, 0700, 0600] as $mode) {
        chmod($path, $mode);
        $permissions = $service->configPermissions();
        if ($permissions !== ['mode'=>sprintf('%03o', $mode), 'secure'=>$mode === 0600]) {
            $fail('Nur exakt Modus 600 darf grün angezeigt werden; Stat-Cache muss aktualisiert werden.');
        }
    }
    $loaded = $service->load();
    if (($loaded['RCLONE_REMOTE'] ?? '') !== 'Onedrive' || ($loaded['YEARLY_RETENTION_DAYS'] ?? '') !== '3650') {
        $fail('Backup-Konfiguration wird nicht korrekt gelesen.');
    }
    $result = $service->save([
        'RCLONE_REMOTE'=>'Onedrive',
        'RCLONE_BASE_PATH'=>'WeConnect-Backup',
        'BACKUP_TIMEZONE'=>'CET-1CEST,M3.5.0,M10.5.0/3',
        'BACKUP_REPORT_URL'=>'https://weconnect.wenzel-logistics.com/cron/backup-report',
        'DAILY_RETENTION_DAYS'=>'21',
        'WEEKLY_RETENTION_DAYS'=>'70',
        'MONTHLY_RETENTION_DAYS'=>'400',
        'YEARLY_RETENTION_DAYS'=>'3650',
        'DB_EXCLUDED_TABLES'=>'change_logs, audit_logs',
        'KEEP_LOCAL_AFTER_UPLOAD'=>'1',
    ]);
    if (($result['after']['DAILY_RETENTION_DAYS'] ?? '') !== '21' || ($result['after']['KEEP_LOCAL_AFTER_UPLOAD'] ?? '') !== 'true') {
        $fail('Erlaubte Backup-Einstellungen werden nicht gespeichert.');
    }
    $contents = (string)file_get_contents($path);
    if (!str_contains($contents, 'DB_PASSWORD=must-stay-untouched') || !str_contains($contents, '# geschützt')) {
        $fail('Nicht verwaltete oder kommentierte Konfiguration wurde verändert.');
    }
    if (!str_contains($contents, 'DB_EXCLUDED_TABLES=change_logs,audit_logs')) {
        $fail('Tabellenliste wird nicht normalisiert.');
    }

    $rejected = false;
    try {
        $service->save([
            'RCLONE_REMOTE'=>'Onedrive:',
            'RCLONE_BASE_PATH'=>'../unsafe',
            'BACKUP_TIMEZONE'=>'UTC',
            'BACKUP_REPORT_URL'=>'http://example.com/report?token=x',
            'DAILY_RETENTION_DAYS'=>'14', 'WEEKLY_RETENTION_DAYS'=>'56',
            'MONTHLY_RETENTION_DAYS'=>'370', 'YEARLY_RETENTION_DAYS'=>'3650',
        ]);
    } catch (RuntimeException) {
        $rejected = true;
    }
    if (!$rejected) {
        $fail('Unsichere Backup-Konfiguration wurde nicht abgewiesen.');
    }

    $routes = (string)file_get_contents(dirname(__DIR__).'/app/Http/routes.php');
    $layout = (string)file_get_contents(dirname(__DIR__).'/app/Admin/Layout.php');
    $view = (string)file_get_contents(dirname(__DIR__).'/app/Views/settings/backups.php');
    foreach ([
        [$routes, "get('/system/settings/backups', [BackupSettingsController::class, 'index'], Router::SUPERADMIN)"],
        [$routes, "post('/system/settings/backups', [BackupSettingsController::class, 'index'], Router::SUPERADMIN)"],
        [$layout, "'/system/settings/backups', 'Backups'"],
        [$view, 'So funktioniert das Backup'],
        [$view, 'JJJJMM_TTHHMMSS_backup-database.zip'],
        [$view, 'weconnect@wenzel-logistics.com'],
    ] as [$source, $needle]) {
        if (!str_contains($source, $needle)) {
            $fail('Backup-Einstellungsintegration fehlt: '.$needle);
        }
    }
    unlink($path);
    if ($service->configPermissions() !== ['mode'=>null, 'secure'=>false]) {
        $fail('Fehlende Konfiguration muss rot angezeigt werden.');
    }
    mkdir($path, 0600);
    if ($service->configPermissions()['secure']) { $fail('Verzeichnisse dürfen nicht grün erscheinen.'); }
    rmdir($path);
    $target = $root.'/target';
    file_put_contents($target, ''); chmod($target, 0600); symlink($target, $path);
    try {
        if ($service->configPermissions()['secure']) { $fail('Symlinks dürfen nicht grün erscheinen.'); }
    } finally { unlink($path); unlink($target); }
} finally {
    @unlink($path);
    @rmdir($root);
}

echo "backup settings test passed\n";
