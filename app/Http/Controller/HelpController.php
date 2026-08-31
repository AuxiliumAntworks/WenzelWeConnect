<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class HelpController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function context(): void { $this->service->handle('help-context'); }
    public function asset(): void { $this->service->handle('help-asset'); }
    public function article(): void { $this->service->handle('help-article'); }
    public function index(): void { $this->service->handle('help'); }
}
