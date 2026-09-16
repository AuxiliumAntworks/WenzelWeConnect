<?php
namespace App\Services;
use PDO;
use Throwable;

final class MonthlyVatSettingsPageService
{
    public static function data(PDO $pdo, array $input): array {
        $monthlyVatReady = MonthlyVatCheckService::isReady($pdo);
        $activeRunId = (int)($input['run'] ?? 0);
        $activeRun = $activeRunId > 0 ? MonthlyVatCheckService::runData($pdo,$activeRunId) : null;
        $progress = $activeRun && (string)($activeRun['status'] ?? '') === 'running' ? MonthlyVatCheckService::progress($pdo,$activeRunId) : [];
        $runs = MonthlyVatCheckService::runs($pdo,24);
        $vatActiveOnly = MonthlyVatCustomerPolicyService::activeOnly($pdo);
    $users=[];try{$stmt=$pdo->query("SELECT id,name,email FROM users WHERE status='active' ORDER BY name,email");$users=$stmt?($stmt->fetchAll(PDO::FETCH_ASSOC)?:[]):[];}catch(Throwable){}
    $selected=json_decode(\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_report_user_ids','[]'),true);$selected=is_array($selected)?array_map('intval',$selected):[];
    $enabled=\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_enabled','0')==='1';$day=max(1,min(28,(int)\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_day','1')));
    $cronBatchLimit=max(1,min(20,(int)\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_cron_batch_limit','2')));
    $cronWindowStart=preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_cron_window_start','00:00'))?\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_cron_window_start','00:00'):'00:00';
    $cronWindowEnd=preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_cron_window_end','05:00'))?\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_cron_window_end','05:00'):'05:00';
    $extra=\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_report_extra_emails','');if(function_exists('editorjs_is_json')&&editorjs_is_json($extra))$extra=trim((string)\App\Services\MailEditorService::plain($extra));
    $subject=\App\Services\SettingsReader::offer($pdo, 'monthly_vat_check_report_subject','Monatliche UID-/VAT-Prüfung {month}: {status}');
    $hmrcConfig=\App\Services\HmrcVatConfigService::load($pdo);$hmrcEnabled=!empty($hmrcConfig['enabled']);$hmrcEnvironment=(string)($hmrcConfig['environment']??'sandbox');$hmrcClientId=(string)($hmrcConfig['client_id']??'');$hmrcSecretConfigured=trim((string)\App\Services\SettingsReader::offer($pdo, 'hmrc_vat_client_secret_encrypted',''))!=='';
        return compact('users', 'selected', 'enabled', 'day', 'cronBatchLimit', 'cronWindowStart', 'cronWindowEnd', 'extra', 'subject', 'hmrcConfig', 'hmrcEnabled', 'hmrcEnvironment', 'hmrcClientId', 'hmrcSecretConfigured', 'monthlyVatReady', 'activeRunId', 'activeRun', 'progress', 'runs', 'vatActiveOnly');
    }
}
