<?php

namespace App\Http\Controller;

use App\Services\RouteHandlerService;

final class ImprovementSuggestionController
{
    private RouteHandlerService $service;
    public function __construct() { $this->service = new RouteHandlerService(); }
    public function create(): void { $this->service->handle('improvement-suggestion-create'); }
    public function screenshot(): void { $this->service->handle('improvement-suggestion-screenshot'); }
}
