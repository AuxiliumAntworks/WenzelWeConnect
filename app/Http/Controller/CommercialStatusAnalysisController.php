<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\CommercialStatusAnalysisService;
use InvalidArgumentException;

final class CommercialStatusAnalysisController extends AbstractController
{
    public function offers(): string { return $this->show('offers'); }
    public function tenders(): string { return $this->show('tenders'); }

    public function exportTenderCustomers(): void { $this->exportTenders(true); }
    public function exportTenderCategories(): void { $this->exportTenders(false); }

    private function exportTenders(bool $customers): void
    {
        \require_login();
        Auth::requirePermission('tenders.view');
        Auth::requirePermission('tenders.analytics');
        try {
            $path = \App\Services\TenderCategoryExportService::create(Database::pdo(), $_GET, $customers);
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: private, no-store');
            echo $error->getMessage();
            return;
        }
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="ausschreibungen-'.($customers ? 'kunden' : 'kategorien').'.xlsx"');
            header('Content-Length: '.filesize($path));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
        } finally { unlink($path); }
    }

    private function show(string $kind): string
    {
        \require_login();
        Auth::requirePermission($kind.'.view');
        Auth::requirePermission($kind.'.analytics');
        $config = CommercialStatusAnalysisService::configuration($kind);
        $pdo = Database::pdo();
        $tenantScope = null;
        if ($kind === 'offers' && \App\Tenancy\OfferReadMode::enabled()) {
            // Paket C-II-d d2 (decision D7): tenant offer mode, same access rule as "Angebote nach Typ".
            header('Cache-Control: no-store');
            try {
                $scope = \App\Tenancy\TenantOfferReportScope::current($pdo);
                $tenant = (int)\App\Tenancy\TenantCustomerRelation::context($pdo)['tenant'];
            } catch (\DomainException) { http_response_code(403); return 'Keine Berechtigung für diese Mandantenauswertung.'; }
            catch (\RuntimeException $e) { if ($e->getCode() !== 403) throw $e; http_response_code(403); return \e($e->getMessage()); }
            $legacyOwner = \App\Tenancy\TenantLegacyOwner::id($pdo) === $tenant;
            $options = $legacyOwner ? \App\Services\CustomerListService::salesOptions($pdo) : \App\Services\CustomerListService::salesOptions($pdo, $tenant);
            $tenantScope = ($scope ?? ['where'=>['1=0'],'params'=>[]]) + ['tenant'=>$tenant, 'legacy_owner'=>$legacyOwner,
                'sales_ids'=>array_map(static fn(array $row): int => (int)$row['id'], $options)];
            $salesOptions = \App\Services\PersonNameService::sorted($options);
        } else {
            $salesOptions = \App\Services\PersonNameService::sorted(\App\Services\CustomerListService::salesOptions($pdo));
        }
        $report = null;
        $error = '';
        try {
            $selection = CommercialStatusAnalysisService::selection($kind, $_GET);
            $report = CommercialStatusAnalysisService::report($pdo, $kind, $selection, $tenantScope);
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
            $selection = CommercialStatusAnalysisService::selection($kind, []);
        }
        return $this->render('reports/commercial-status', compact('kind', 'config', 'selection', 'report', 'error', 'salesOptions'));
    }
}
