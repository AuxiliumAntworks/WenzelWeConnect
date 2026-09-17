<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Env;
use Throwable;

final class BackupReportController
{
    private const RECIPIENT = 'weconnect@wenzel-logistics.com';
    private const TOKEN_CONTEXT = '|weconnect-backup-report-v1';

    public function send(): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $appKey = trim((string) Env::get('APP_KEY', ''));
        $provided = \App\Services\CronAccessService::provided($_GET, $_SERVER);
        $expected = $appKey !== '' ? hash('sha256', $appKey.self::TOKEN_CONTEXT) : '';
        if ($expected === '' || $provided === '' || !hash_equals($expected, $provided)) {
            $this->respond(403, ['ok'=>false, 'error'=>'forbidden']);
        }

        $status = trim((string) ($_GET['status'] ?? ''));
        $run = trim((string) ($_GET['run'] ?? ''));
        $mode = trim((string) ($_GET['mode'] ?? 'onedrive'));
        $backupPrefix = trim((string) ($_GET['prefix'] ?? ''));
        $exitCode = max(0, min(255, (int) ($_GET['code'] ?? 0)));
        $line = max(0, (int) ($_GET['line'] ?? 0));

        if (!in_array($status, ['success', 'failure'], true)
            || !preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}$/', $run)
            || !preg_match('/^\d{6}_\d{8}$/', $backupPrefix)
            || !in_array($mode, ['onedrive', 'local'], true)) {
            $this->respond(422, ['ok'=>false, 'error'=>'invalid_report']);
        }

        $historyPdo = \App\Core\Database::optionalPdo();
        $report = ['run'=>$run, 'mode'=>$mode, 'backup_status'=>$status, 'prefix'=>$backupPrefix, 'exit_code'=>$exitCode, 'error_line'=>$line];
        $previous = \App\Services\CronStatusService::read(\App\Core\Database::optionalPdo(), 'backup_report');
        if (($previous['run'] ?? '') === $run && ($previous['backup_status'] ?? '') === $status && !empty($previous['mail_sent'])) {
            $this->respond(200, ['ok'=>true, 'duplicate'=>true]);
        }

        if ($historyPdo) {
            $previousHistory = $previous;
            if (!empty($previousHistory['run']) && $previousHistory['run'] !== $run) {
                \App\Services\BackupReportHistoryService::record($historyPdo, $previousHistory + ['mode'=>'onedrive'], true);
            }
            \App\Services\BackupReportHistoryService::record($historyPdo, $report);
        }

        $success = $status === 'success';
        $displayDate = substr($backupPrefix, 7, 2).'.'.substr($backupPrefix, 4, 2).'.'.substr($backupPrefix, 0, 4)
            .' '.substr($backupPrefix, 9, 2).':'.substr($backupPrefix, 11, 2).':'.substr($backupPrefix, 13, 2);
        $subject = '[WeConnect Backup] '.($success ? 'Erfolgreich' : 'FEHLER').' – '.$displayDate;
        $target = $mode === 'local' ? 'lokales Backup-Verzeichnis' : 'OneDrive';
        $body = '<p>Das WeConnect-Backup wurde <strong>'.($success ? 'erfolgreich abgeschlossen' : 'mit einem Fehler beendet').'</strong>.</p>'
            .'<p><strong>Lauf:</strong> '.htmlspecialchars($run, ENT_QUOTES, 'UTF-8').'<br>'
            .'<strong>Ziel:</strong> '.htmlspecialchars($target, ENT_QUOTES, 'UTF-8').'<br>'
            .'<strong>Dateien:</strong><br>'
            .htmlspecialchars($backupPrefix.'_backup-files.zip', ENT_QUOTES, 'UTF-8').'<br>'
            .htmlspecialchars($backupPrefix.'_backup-database.zip', ENT_QUOTES, 'UTF-8').'<br>'
            .htmlspecialchars($backupPrefix.'_backup-report.txt', ENT_QUOTES, 'UTF-8').'<br>'
            .htmlspecialchars($backupPrefix.'_backup-sha.txt', ENT_QUOTES, 'UTF-8').'</p>';
        if (!$success) {
            $body .= '<p><strong>Exit-Code:</strong> '.$exitCode.'<br><strong>Skriptzeile:</strong> '.$line.'</p>';
        }

        $fromEmail = trim((string) \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_email', 'weconnect@wenzel-logistics.com'));
        $fromName = trim((string) \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_from_name', 'Wenzel WeConnect Backup'));
        $replyTo = trim((string) \App\Services\SettingsReader::offer(\App\Core\Database::optionalPdo(), 'offer_mail_reply_to', ''));

        try {
            $sent = \App\Services\MailDeliveryService::text(self::RECIPIENT, $subject, $body, $fromEmail, $fromName, $replyTo, '', '', true);
            if (!$sent) {
                throw new \RuntimeException('Der konfigurierte Mailtransport hat die Nachricht nicht angenommen.');
            }
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'backup_report', [
                'status'=>'ok', 'backup_status'=>$status, 'run'=>$run, 'mode'=>$mode,
                'mail_sent'=>true, 'recipient'=>self::RECIPIENT,
            ]);
            if ($historyPdo) { \App\Services\BackupReportHistoryService::record($historyPdo, $report + ['mail_sent'=>true]); }
            $this->respond(200, ['ok'=>true, 'mail_sent'=>true]);
        } catch (Throwable $exception) {
            \App\Services\CronStatusService::record(\App\Core\Database::pdo(), 'backup_report', [
                'status'=>'error', 'backup_status'=>$status, 'run'=>$run, 'mode'=>$mode,
                'mail_sent'=>false, 'error'=>$exception->getMessage(),
            ]);
            if ($historyPdo) { \App\Services\BackupReportHistoryService::record($historyPdo, $report + ['mail_sent'=>false]); }
            $this->respond(502, ['ok'=>false, 'error'=>'mail_failed']);
        }
    }

    /** @param array<string,mixed> $payload */
    private function respond(int $status, array $payload): never
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
