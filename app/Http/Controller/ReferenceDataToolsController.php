<?php

namespace App\Http\Controller;

use App\Core\Database;
use App\Services\DashboardReferenceDataService;

final class ReferenceDataToolsController extends AbstractController
{
    public function fuelTable(): string
    {
        \require_login();

        $canRefresh = \current_user_is_superadmin();
        $fuelData = DashboardReferenceDataService::fuelPrices(
            Database::pdo(),
            isset($_GET['refresh']) && $canRefresh
        );

        return $this->render('tools/fuel-table', [
            'fuelData' => $fuelData,
            'canRefresh' => $canRefresh,
        ]);
    }

    public function exchangeRates(): string
    {
        \require_login();

        $canRefresh = \current_user_is_superadmin();
        $rateData = DashboardReferenceDataService::exchangeRates(
            Database::pdo(),
            isset($_GET['refresh']) && $canRefresh
        );

        return $this->render('tools/exchange-rates', [
            'rateData' => $rateData,
            'canRefresh' => $canRefresh,
        ]);
    }
}
