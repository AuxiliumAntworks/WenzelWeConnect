<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use RuntimeException;
use Throwable;

final class MonthlyVatCheckActionService
{
    public function run(): void
    {
        require_login();
        $this->requireSuperadmin('starten');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect('/system/settings/monthly-vat-check');
        }
        csrf_check();
        try {
            $planKey = $_POST['plan_key'] ?? '';
            if (!is_string($planKey)) throw new RuntimeException('Ungültiger Prüfplan.');
            $result = MonthlyVatCheckService::startManualRun(Database::pdo(), (int) (current_user_id() ?: 0), $planKey !== '' ? $planKey : null);
            $runId = (int) ($result['run_id'] ?? 0);
            $query = $runId > 0 ? '?run='.$runId.'&started=1'.(!empty($result['resumed']) ? '&resumed=1' : '') : '?error='.urlencode('Prüflauf konnte nicht angelegt werden.');
            redirect('/system/settings/monthly-vat-check'.$query);
        } catch (Throwable $exception) {
            redirect('/system/settings/monthly-vat-check?error='.urlencode($exception->getMessage()));
        }
    }

    public function cancel(): void
    {
        require_login();
        $this->requireSuperadmin('abbrechen');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }
        csrf_check();
        try {
            $pdo = Database::pdo();
            $userId = current_user_id();
            if (($_POST['scope'] ?? '') === 'all') {
                $count = MonthlyVatCancellationService::cancelAll($pdo, $userId);
                redirect('/system/settings/monthly-vat-check?queue_cancelled='.$count);
            }
            $runId = filter_var($_POST['run_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($runId === false) throw new RuntimeException('Prüflauf-ID fehlt.');
            MonthlyVatCancellationService::cancel($pdo, $runId, $userId);
            redirect('/system/vat-checks/report?id='.$runId);
        } catch (Throwable $exception) {
            redirect('/system/settings/monthly-vat-check?error='.rawurlencode($exception->getMessage()));
        }
    }

    public function process(): void
    {
        require_login();
        $this->requireSuperadmin('verarbeiten');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            exit('Method Not Allowed');
        }
        csrf_check();
        @ini_set('display_errors', '0');
        @ini_set('html_errors', '0');
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        $runId = (int) ($_POST['run_id'] ?? 0);
        $userId = (int) (current_user_id() ?: 0);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            if ($runId <= 0) {
                throw new RuntimeException('Prüflauf-ID fehlt.');
            }
            echo json_encode(MonthlyVatCheckService::processBatch(Database::pdo(), $runId, 1, $userId), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $exception) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'run_id' => $runId, 'done' => true, 'message' => $exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        exit;
    }

    public function resend(): void
    {
        require_login();
        $this->requireSuperadmin('Prüfberichte versenden');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect('/system/vat-checks');
        }
        csrf_check();
        $runId = (int) ($_POST['run_id'] ?? 0);
        try {
            $result = MonthlyVatCheckService::resendReport(Database::pdo(), $runId);
            $suffix = !empty($result['ok']) ? 'mail_sent=1' : 'error='.urlencode((string) ($result['message'] ?? 'Bericht konnte nicht versendet werden.'));
            redirect('/system/vat-checks/report?id='.$runId.'&'.$suffix);
        } catch (Throwable $exception) {
            redirect('/system/vat-checks/report?id='.$runId.'&error='.urlencode($exception->getMessage()));
        }
    }

    public function correctAddress(): void
    {
        require_login();
        if (!current_user_is_superadmin()) {
            http_response_code(403);
            exit('Nur Superadmins dürfen Kundenadressen aus VIES korrigieren.');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect('/system/vat-checks');
        }
        csrf_check();
        $pdo = Database::pdo();
        $rowId = (int) ($_POST['row_id'] ?? 0);
        $targetType = trim((string) ($_POST['target_type'] ?? ''));
        $filter = trim((string) ($_POST['return_filter'] ?? 'correction'));
        $page = max(1, (int) ($_POST['return_page'] ?? 1));
        $runId = 0;
        try {
            $before = MonthlyVatCheckService::rowData($pdo, $rowId);
            $runId = (int) ($before['run_id'] ?? 0);
            $result = MonthlyVatCheckService::correctAddress($pdo, $rowId, $targetType, (int) (current_user_id() ?: 0));
            \App\Core\Audit::log('monthly_vat_check.address.corrected', current_user_id(), 'monthly_vat_check_rows', $rowId, [
                'run_id' => (int) ($result['run_id'] ?? $runId),
                'customer_id' => (int) ($result['customer_id'] ?? 0),
                'correction_type' => (string) ($result['correction_type'] ?? $targetType),
                'address_id' => (int) ($result['address_id'] ?? 0),
                'old_address' => $result['old_address'] ?? null,
                'new_address' => $result['new_address'] ?? null,
            ]);
            redirect('/system/vat-checks/report?id='.$runId.'&filter='.rawurlencode($filter).'&page='.$page.'&corrected=1&message='.rawurlencode((string) ($result['message'] ?? 'Adresse wurde korrigiert.')));
        } catch (Throwable $exception) {
            if ($runId <= 0) {
                $row = MonthlyVatCheckService::rowData($pdo, $rowId);
                $runId = (int) ($row['run_id'] ?? 0);
            }
            redirect('/system/vat-checks/report?id='.$runId.'&filter='.rawurlencode($filter).'&page='.$page.'&error='.urlencode($exception->getMessage()));
        }
    }

    public function csv(): void
    {
        require_login();
        if (!current_user_is_superadmin()) {
            http_response_code(403);
            exit('Nicht berechtigt.');
        }
        $pdo = Database::pdo();
        $runId = (int) ($_GET['id'] ?? 0);
        $run = MonthlyVatCheckService::runData($pdo, $runId);
        if (!$run) {
            http_response_code(404);
            exit('Prüfbericht nicht gefunden.');
        }
        $filename = 'uid-pruefbericht-'.str_replace('-', '', (string) $run['run_month']).'-'.$runId.'.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'.str_replace('"', '', $filename).'"');
        header('Cache-Control: private, no-store');
        echo MonthlyVatCheckService::csvForRun($pdo, $runId);
        exit;
    }

    public function testHmrc(): void
    {
        require_login();
        if (!current_user_is_superadmin()) {
            http_response_code(403);
            exit('Diese Funktion ist nur für Superadmins verfügbar.');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect('/system/settings/monthly-vat-check');
        }
        csrf_check();
        $pdo = Database::pdo();
        $vrn = trim((string) ($_POST['hmrc_test_vrn'] ?? ''));
        if ($vrn === '') {
            redirect('/system/settings/monthly-vat-check?error='.urlencode('Bitte eine britische VAT ID für den Verbindungstest eingeben.'));
        }
        try {
            $result = \App\Services\HmrcVatService::check($pdo, $vrn, 'GB');
            \App\Core\Audit::log('hmrc.vat_connection.tested', current_user_id(), 'offer_settings', 'hmrc_vat', [
                'uid' => (string) ($result['uid'] ?? $vrn),
                'ok' => !empty($result['ok']),
                'valid' => !empty($result['valid']),
                'http_code' => (int) ($result['http_code'] ?? 0),
                'environment' => (string) (\App\Services\HmrcVatConfigService::load($pdo)['environment'] ?? ''),
            ]);
            $message = trim((string) ($result['message'] ?? 'HMRC-Test abgeschlossen.'));
            if (!empty($result['valid']) && trim((string) ($result['name'] ?? '')) !== '') {
                $message .= ' Unternehmen: '.trim((string) $result['name']).'.';
            }
            redirect('/system/settings/monthly-vat-check?hmrc_test='.(!empty($result['ok']) ? '1' : '0').'&hmrc_message='.urlencode($message));
        } catch (Throwable $exception) {
            redirect('/system/settings/monthly-vat-check?hmrc_test=0&hmrc_message='.urlencode($exception->getMessage()));
        }
    }

    private function requireSuperadmin(string $action): void
    {
        if (!current_user_is_superadmin()) {
            http_response_code(403);
            exit('Nur Superadmins dürfen die systemweite UID-Prüfung '.$action.'.');
        }
    }
}
