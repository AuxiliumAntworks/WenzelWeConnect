<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class DataMaintenanceController extends AbstractController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function monthlyVatReport(): void
    {
        \App\Auth\Auth::requireLogin();
        if (!\current_user_is_superadmin()) { http_response_code(403); echo 'Nicht berechtigt.'; return; }
        try { $data = \App\Services\MonthlyVatReportPageService::data(\App\Core\Database::pdo(), $_GET); }
        catch (\RuntimeException $e) { if ($e->getCode() !== 404) { throw $e; } http_response_code(404); echo \e($e->getMessage()); return; }
        echo $this->render('system/monthly-vat-report', $data);
    }
    public function address0BmdImport(): void { $this->service->handle('address0-bmd-import-process'); }
    public function customerDataCompare(): void { $this->service->handle('customer-data-compare'); }
    public function mssqlQueueWorker(): void { $this->service->handle('mssql-contacts-queue-worker'); }
}
