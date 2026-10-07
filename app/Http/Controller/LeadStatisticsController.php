<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\LeadStatisticsService;
use App\Tenancy\{OfferReadMode, TenantCustomerRelation};

final class LeadStatisticsController extends AbstractController
{
    public function index(): string
    {
        return $this->page(false);
    }

    public function companies(): string
    {
        return $this->page(true);
    }

    private function page(bool $companies): string
    {
        Auth::requireLogin();
        Auth::requirePermission('customers.view');
        header('Cache-Control: no-store');
        $context = null;
        $pdo = Database::pdo();
        if (\App\Tenancy\LeadTenantMode::enabled() || OfferReadMode::enabled()) {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                http_response_code(403);
                return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';
            }
            try {
                $context = \App\Tenancy\LeadRequestContext::context($pdo) ?? TenantCustomerRelation::context($pdo);
            } catch (\RuntimeException $error) {
                if ($error->getCode() !== 403) throw $error;
                http_response_code(403);
                return \e($error->getMessage());
            }
        }
        $error = '';
        $report = null;
        $defaults = LeadStatisticsService::period([]);
        $filters = [];
        foreach (['from', 'to'] as $key) {
            $filters[$key] = is_string($_GET[$key] ?? null) ? $_GET[$key] : $defaults[$key];
        }
        try {
            $service = new LeadStatisticsService($pdo);
            $report = $companies ? $service->companies($_GET, $context) : $service->report($_GET, $context);
        } catch (\InvalidArgumentException $exception) {
            http_response_code(422);
            $error = $exception->getMessage();
        }
        return $this->render($companies ? 'leads/statistics-companies' : 'leads/statistics', ['report'=>$report, 'filters'=>$filters, 'error'=>$error, 'tenant'=>$context['tenant'] ?? null]);
    }
}
