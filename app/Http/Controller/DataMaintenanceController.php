<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\Address0ImportAnalysisService;
use App\Services\MssqlAddressJobService;
use Throwable;
use RuntimeException;

final class DataMaintenanceController extends AbstractController
{
    public function monthlyVatReport(): void
    {
        \App\Auth\Auth::requireLogin();
        if (!\current_user_is_superadmin()) { http_response_code(403); echo 'Nicht berechtigt.'; return; }
        try { $data = \App\Services\MonthlyVatReportPageService::data(\App\Core\Database::pdo(), $_GET); }
        catch (\RuntimeException $e) { if ($e->getCode() !== 404) { throw $e; } http_response_code(404); echo \e($e->getMessage()); return; }
        echo $this->render('system/monthly-vat-report', $data);
    }
    public function address0BmdImport(): void
    {
    require_login(); Auth::requirePermission('settings.view');
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok'=>false, 'message'=>'Methode nicht erlaubt.'], JSON_UNESCAPED_UNICODE);
        return;
    }
    try {
        csrf_check();
        $runId = (int)($_POST['run_id'] ?? 0);
        if ($runId <= 0) {
            throw new RuntimeException('BMD-Importlauf fehlt.');
        }
        $result = Address0ImportAnalysisService::processBmdUidImportBatch(Database::pdo(), $runId, 500, (int)(current_user_id() ?: 0));
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok'=>false, 'message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    return;

    }
    public function customerDataCompare(): void
    {
        Auth::requireLogin();
        if (!\current_user_is_superadmin()) {
            http_response_code(403);
            echo $this->render('system/customer-data-compare-denied');
            return;
        }
        $q = trim((string)($_GET['q'] ?? ''));
        $comparison = null;
        $error = '';
        if ($q !== '') {
            try { $comparison = \App\External\MssqlContacts::lookupCompanyComparison(Database::pdo(), $q, 25); }
            catch (Throwable $e) { $error = $e->getMessage(); }
        }
        echo $this->render('system/customer-data-compare', compact('q', 'comparison', 'error'));
    }
    public function mssqlQueueWorker(): void
    {
    require_login(); Auth::requirePermission('settings.view');
    header('Content-Type: application/json; charset=utf-8');
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok'=>false,'error'=>'method_not_allowed']);
        return;
    }
    csrf_check();
    try {
        $result = MssqlAddressJobService::processNext(Database::pdo(), 5);
        $watchJobId = (int)($_POST['watch_job_id'] ?? 0);
        if ($watchJobId > 0) { $result['watched_job'] = MssqlAddressJobService::status(Database::pdo(), $watchJobId); }
        echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok'=>false,'status'=>'error','error'=>$e->getMessage()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    return;

    }
}
