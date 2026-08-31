<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class DataMaintenanceController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function monthlyVatReport(): void { $this->service->handle('monthly-vat-report'); }
    public function address0BmdImport(): void { $this->service->handle('address0-bmd-import-process'); }
    public function address0ImportTest(): void { $this->service->handle('address0-import-test'); }
    public function customerDataCompare(): void { $this->service->handle('customer-data-compare'); }
    public function mssqlQueueWorker(): void { $this->service->handle('mssql-contacts-queue-worker'); }
}
