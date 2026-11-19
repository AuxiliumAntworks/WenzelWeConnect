<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\Address0ImportAnalysisService;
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
}
