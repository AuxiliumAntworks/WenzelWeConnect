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

    /**
     * Nutzerentscheidung 28.11.2026 (GM-5, 11.2, alle Mandanten): Ausschreibungsauswertung im Mandantenweg mit demselben
     * Umfang wie die Mandanten-Ausschreibungsliste (Mandant, Leserecht „Ausschreibungen“, Papierkorb). Kundenbetreuer-Filter
     * wie bei der Angebots-Statusauswertung (D7). null = kein Arbeitsmandant oder Mandanten-Ausschreibungen aus (bisheriger Weg).
     * @return array{where:list<string>,params:array<string,mixed>,tenant:int,legacy_owner:bool,sales_ids:list<int>,sales_options:list<array>}|null
     */
    private function tenderScope(\PDO $pdo): ?array
    {
        if (\App\Tenancy\TenantRequestContext::current() === null || !\App\Tenancy\TenantTenderMode::enabled()) return null;
        if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new \DomainException('Auswertung im Ansichtswechsel gesperrt.');
        $context = \App\Tenancy\TenantCustomerRelation::tenderContext($pdo);
        $tenant = (int)$context['tenant'];
        $read = \App\Tenancy\TenantScopeReadFilter::forUser((int)$context['actor'], $tenant, 'tenders', 'tender_report_');
        $legacyOwner = \App\Tenancy\TenantLegacyOwner::id($pdo) === $tenant;
        $options = $legacyOwner ? \App\Services\CustomerListService::salesOptions($pdo) : \App\Services\CustomerListService::salesOptions($pdo, $tenant);
        return ['where'=>['t.tenant_id=:tender_report_tenant', $read['where'], \App\Tenancy\TenantTenderTrash::activeSql($pdo)],
            'params'=>[':tender_report_tenant'=>$tenant] + $read['params'], 'tenant'=>$tenant, 'legacy_owner'=>$legacyOwner,
            'sales_ids'=>array_map(static fn(array $row): int => (int)$row['id'], $options), 'sales_options'=>$options];
    }

    private function exportTenders(bool $customers): void
    {
        \require_login();
        Auth::requirePermission('tenders.view');
        Auth::requirePermission('tenders.analytics');
        try {
            $pdo = Database::pdo();
            try { $tenderScope = $this->tenderScope($pdo); }
            catch (\DomainException|\RuntimeException $e) { http_response_code(403); header('Cache-Control: private, no-store'); echo 'Keine Berechtigung für diese Mandantenauswertung.'; return; }
            $path = \App\Services\TenderCategoryExportService::create($pdo, $_GET, $customers, $tenderScope);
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
        } elseif ($kind === 'tenders' && \App\Tenancy\TenantRequestContext::current() !== null && \App\Tenancy\TenantTenderMode::enabled()) {
            header('Cache-Control: no-store');
            try { $tenantScope = $this->tenderScope($pdo); }
            catch (\DomainException|\RuntimeException) { http_response_code(403); return 'Keine Berechtigung für diese Mandantenauswertung.'; }
            $salesOptions = \App\Services\PersonNameService::sorted($tenantScope['sales_options']);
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
