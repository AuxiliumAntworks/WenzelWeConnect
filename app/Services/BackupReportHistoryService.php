<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class BackupReportHistoryService
{
    public static function record(PDO $pdo, array $report, bool $preserveExisting = false): void
    {
        try {
            $pdo->exec('CREATE TABLE IF NOT EXISTS backup_report_history (
                run_id VARCHAR(32) NOT NULL, mode VARCHAR(16) NOT NULL,
                backup_status VARCHAR(16) NOT NULL, backup_prefix VARCHAR(32) NOT NULL,
                exit_code INTEGER NULL, error_line INTEGER NULL,
                mail_sent INTEGER NULL, recorded_at DATETIME NOT NULL,
                PRIMARY KEY (run_id,mode)
            )');
            $sql = 'INSERT INTO backup_report_history (run_id,mode,backup_status,backup_prefix,exit_code,error_line,mail_sent,recorded_at) VALUES (:run,:mode,:status,:prefix,:code,:line,:sent,:recorded)';
            $fields = ['backup_status','backup_prefix','exit_code','error_line','mail_sent','recorded_at'];
            $sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
            $sql .= $sqlite ? ' ON CONFLICT(run_id,mode) DO UPDATE SET ' : ' ON DUPLICATE KEY UPDATE ';
            $sql .= $preserveExisting ? 'run_id=run_id' : implode(',', array_map(static fn($field) => $field.'='.($sqlite ? 'excluded.'.$field : 'VALUES('.$field.')'), $fields));
            $pdo->prepare($sql)->execute([
                ':run'=>(string)$report['run'], ':mode'=>(string)$report['mode'],
                ':status'=>(string)$report['backup_status'], ':prefix'=>(string)($report['prefix'] ?? ''),
                ':code'=>isset($report['exit_code']) ? (int)$report['exit_code'] : null, ':line'=>isset($report['error_line']) ? (int)$report['error_line'] : null,
                ':sent'=>isset($report['mail_sent']) ? (int)(bool)$report['mail_sent'] : null,
                ':recorded'=>(string)($report['recorded_at'] ?? date('Y-m-d H:i:s')),
            ]);
        } catch (Throwable $error) {
            error_log('Backup-Protokoll konnte nicht gespeichert werden: '.$error->getMessage());
        }
    }

    /** @return array{rows:array,total:int,page:int,pages:int} */
    public static function page(?PDO $pdo, array $lastReport = [], int $page = 1): array
    {
        $total = $pdo && DatabaseSchema::tableExists($pdo, 'backup_report_history')
            ? (int)$pdo->query('SELECT COUNT(*) FROM backup_report_history')->fetchColumn() : 0;
        if ($total === 0) {
            $rows = [];
            $run = (string)($lastReport['run'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}$/', $run)) {
                $rows[] = ['run_id'=>$run, 'mode'=>$lastReport['mode'] ?? 'onedrive', 'backup_status'=>$lastReport['backup_status'] ?? '', 'backup_prefix'=>'', 'exit_code'=>null, 'error_line'=>null, 'mail_sent'=>isset($lastReport['mail_sent']) ? (int)(bool)$lastReport['mail_sent'] : null];
            }
            return ['rows'=>$rows, 'total'=>count($rows), 'page'=>1, 'pages'=>1];
        }
        $pages = (int)ceil($total / 50);
        $page = max(1, min($pages, $page));
        $stmt = $pdo->prepare('SELECT * FROM backup_report_history ORDER BY run_id DESC,mode LIMIT 50 OFFSET '.(($page - 1) * 50));
        $stmt->execute();
        return ['rows'=>$stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'total'=>$total, 'page'=>$page, 'pages'=>$pages];
    }
}
