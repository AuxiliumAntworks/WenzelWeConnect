<?php

namespace App\Http\Controller;

final class DashboardController extends AbstractController
{
    public function index(): void
    {
        \wenzel_admin_dashboard_dispatch();
    }
}
