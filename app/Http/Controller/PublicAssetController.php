<?php

namespace App\Http\Controller;

use App\Services\PublicAssetService;

final class PublicAssetController
{
    private PublicAssetService $service;
    public function __construct() { $this->service = new PublicAssetService(); }
    public function robots(): void { $this->service->robots(); }
    public function font(): void { $this->service->font(); }
}
