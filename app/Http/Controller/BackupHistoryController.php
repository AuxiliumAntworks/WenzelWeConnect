<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Core\Database;
use App\Services\BackupReportHistoryService;
use App\Services\CronStatusService;
use Throwable;

final class BackupHistoryController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            exit('Die Backup-Protokolle sind ausschließlich für Superadmins verfügbar.');
        }
        $backupHistoryError = '';
        $historyPage = ['rows'=>[], 'total'=>0, 'page'=>1, 'pages'=>1];
        try {
            $pdo = Database::pdo();
            $historyPage = BackupReportHistoryService::page($pdo, CronStatusService::read($pdo, 'backup_report'), (int)($_GET['page'] ?? 1));
        } catch (Throwable $error) {
            error_log('Backup-Protokolle konnten nicht geladen werden: '.$error->getMessage());
            $backupHistoryError = 'Die Backup-Protokolle konnten nicht geladen werden.';
        }
        $backupHistory = $historyPage['rows'];
        return $this->render('settings/backup-logs', get_defined_vars());
    }
}
