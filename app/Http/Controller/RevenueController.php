<?php

namespace App\Http\Controller;

use App\Admin\RevenueModule;

final class RevenueController extends AbstractController
{
    public function handle(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/admin/revenue', PHP_URL_PATH) ?: '/admin/revenue';

        if (RevenueModule::handle($path)) {
            return '';
        }

        return '';
    }
}
