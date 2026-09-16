<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use PDO;
use Throwable;

final class DashboardGreetingController extends AbstractController
{
    public function index(): string
    {
        \require_login();
        Auth::requirePermission('settings.dashboard');
        \App\Http\OfferModuleAccess::requireReady();

        $pdo = Database::pdo();
        $error = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            \csrf_check();

            try {
                $this->redirect(\App\Services\DashboardGreetingSettingsService::save($pdo, $_POST, \current_user_id()));
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }
        }

        return $this->render('settings/dashboard-greetings', \App\Services\DashboardGreetingSettingsService::data($pdo, $_GET, $error));
    }
}
