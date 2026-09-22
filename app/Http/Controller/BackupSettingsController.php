<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Audit;
use App\Services\BackupSettingsService;
use Throwable;

final class BackupSettingsController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            exit('Die Backup-Einstellungen sind ausschließlich für Superadmins verfügbar.');
        }

        $service = new BackupSettingsService(dirname(__DIR__, 3));
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();
            try {
                $result = $service->save($_POST);
                Audit::log('settings.backup.updated', \current_user_id(), 'settings', 'backup', [
                    'changed_keys'=>$result['changed'],
                ]);
                $this->redirect('/system/settings/backups?saved=1');
            } catch (Throwable $exception) {
                error_log('Backup-Einstellungen konnten nicht gespeichert werden: '.$exception->getMessage());
                $_SESSION['backup_settings_error'] = $exception->getMessage();
                $this->redirect('/system/settings/backups?error=save');
            }
        }

        $config = [];
        $configError = '';
        try {
            $config = $service->load();
        } catch (Throwable $exception) {
            $configError = $exception->getMessage();
        }
        $saveError = trim((string)($_SESSION['backup_settings_error'] ?? ''));
        unset($_SESSION['backup_settings_error']);
        $configPath = $service->configPath();
        $configPermissions = $service->configPermissions();
        $configWritable = is_file($configPath) && is_writable($configPath) && !is_link($configPath);
        $lastReport = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'backup_report');

        return $this->render('settings/backups', get_defined_vars());
    }
}
