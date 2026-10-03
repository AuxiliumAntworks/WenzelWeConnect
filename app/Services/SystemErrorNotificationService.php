<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\ServerErrorMonitor;
use PDO;
use RuntimeException;
use Throwable;

final class SystemErrorNotificationService
{
    public static function process(?PDO $pdo, ?string $directory = null, ?callable $transport = null): array
    {
        $directory=$directory ?? ServerErrorMonitor::directory();
        if (!is_dir($directory)) return ['ok'=>true,'sent'=>0,'failed'=>0];
        $recipients=self::recipients($pdo);$sent=0;$failed=0;
        $from=trim((string)($_ENV['SYSTEM_ERROR_MAIL_FROM'] ?? getenv('SYSTEM_ERROR_MAIL_FROM') ?: ''));
        if ($from==='' && $pdo) try { $from=OfferSettingStore::get($pdo,'offer_mail_from_email'); } catch (Throwable) { /* Keep reports pending when settings cannot be read. */ }
        foreach (glob($directory.'/*.json') ?: [] as $file) {
            if ($sent+$failed>=10) break;
            if (is_link($file) || is_link($file.'.lock')) continue;
            $handle=fopen($file.'.lock','c');if (!$handle) continue;
            try {
                if (!flock($handle,LOCK_EX|LOCK_NB)) continue;
                $entry=json_decode((string)file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
                if ($entry['status']==='sent' || (int)$entry['next_attempt']>time()) continue;
                try {
                    if (!$recipients) throw new RuntimeException('Keine aktiven Sysadmin-Empfänger oder Notfalladressen konfiguriert.');
                    if (!filter_var($from,FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Absender für Fehlerberichte fehlt.');
                    $report=$entry['report'];$report['occurrences']=$entry['occurrences'];
                    if (isset($entry['last_reference'])) $report['last_reference']=$entry['last_reference'];
                    if (isset($entry['last_seen'])) $report['last_seen']=$entry['last_seen'];
                    $subject='WeConnect Fehler '.(int)($report['http_status'] ?? 500).' · '.$report['reference'];
                    $body="Technischer Fehlerbericht\n\n".json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
                    if ($transport) $ok=$transport($recipients,$subject,$body,$from);
                    else $ok=SystemErrorMailService::send($pdo,$recipients,$subject,$body,$from);
                    if (!$ok) throw new RuntimeException('Versand nicht bestätigt.');
                    $entry['status']='sent';$entry['sent_at']=time();$entry['last_error']='';$sent++;
                } catch (Throwable $e) {
                    $entry['attempts']=(int)$entry['attempts']+1;$entry['status']='pending';
                    $entry['next_attempt']=time()+min(3600,60*(2**min(6,$entry['attempts']-1)));
                    $entry['last_error']=ServerErrorMonitor::redact($e->getMessage());$failed++;
                    error_log('Fehlerbericht-Versand: '.$entry['last_error']);
                }
                ServerErrorMonitor::writeEntry($file,$entry);
            } catch (Throwable $e) { error_log('Fehlerbericht-Queue: '.$e->getMessage());$failed++; }
            finally { flock($handle,LOCK_UN);fclose($handle); }
        }
        return ['ok'=>$failed===0,'sent'=>$sent,'failed'=>$failed];
    }
    public static function recipients(?PDO $pdo): array
    {
        $emails=[];
        if ($pdo) try {
            $emails=$pdo->query("SELECT DISTINCT u.email FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.status='active' AND (LOWER(r.code)='sysadmin' OR LOWER(r.name)='sysadmin')")->fetchAll(PDO::FETCH_COLUMN);
        } catch (Throwable $e) { error_log('Sysadmin-Empfänger konnten nicht gelesen werden: '.$e->getMessage()); }
        $extra=preg_split('/[;,\s]+/',(string)($_ENV['SYSTEM_ERROR_NOTIFICATION_EMAILS'] ?? getenv('SYSTEM_ERROR_NOTIFICATION_EMAILS') ?: ''),-1,PREG_SPLIT_NO_EMPTY) ?: [];
        return array_values(array_unique(array_filter(array_map('trim',[...$emails,...$extra]),static fn($email)=>filter_var($email,FILTER_VALIDATE_EMAIL)!==false)));
    }
}
