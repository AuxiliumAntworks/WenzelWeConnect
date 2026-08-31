<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class SystemRuntimeController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function debugMode(): void { $this->service->handle('debug-mode'); }
    public function buildCheck(): void { $this->service->handle('build-check'); }
    public function impersonate(): void { $this->service->handle('impersonate'); }
    public function stopImpersonation(): void { $this->service->handle('impersonate-stop'); }
}
