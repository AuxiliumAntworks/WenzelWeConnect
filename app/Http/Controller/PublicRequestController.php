<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class PublicRequestController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function uidCheck(): void { $this->service->handle('public-request-uid-check'); }
    public function form(): void { $this->service->handle('public-request'); }
}
