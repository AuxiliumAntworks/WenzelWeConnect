<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferTypeStatisticsService;
use App\Services\OfferTypeComparisonService;
use App\Services\OfferTypeExcelExportService;
use InvalidArgumentException;

final class OfferTypeStatisticsController extends AbstractController
{
    public function index(): string
    {
        if(!$this->tenantAccess(false))return '';
        \require_login();
        Auth::requirePermission('offers.view');
        Auth::requirePermission('offers.analytics');
        $report = null;
        $trend = null;
        $comparisonReport = null;
        $error = '';
        $options = OfferTypeStatisticsService::options(Database::pdo());
        try {
            $selection = OfferTypeStatisticsService::selection($_GET);
            $this->validateFilters($selection, $options);
            $comparison = OfferTypeComparisonService::selection($_GET, $selection);
            if ($comparison['mode'] !== 'none') {
                $comparisonReport = OfferTypeStatisticsService::report(Database::pdo(), $comparison['selection']);
            }
            $report = OfferTypeStatisticsService::report(Database::pdo(), $selection);
            $trend = OfferTypeStatisticsService::yearlyTrend(Database::pdo(), $selection);
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
            $report = $trend = $comparisonReport = null;
            $selection = OfferTypeStatisticsService::selection([]);
            $comparison = OfferTypeComparisonService::selection([], $selection);
        }
        $presets = OfferTypeStatisticsService::presets((int)substr($selection['from'], 0, 4));
        return $this->render('reports/offer-types', compact('selection','report','trend','error','options','presets','comparison','comparisonReport'));
    }
    public function offers(): string
    {
        if(!$this->tenantAccess(false))return '';
        \require_login();
        Auth::requirePermission('offers.view');
        Auth::requirePermission('offers.analytics');
        $result = null;
        $detail = null;
        $error = '';
        try {
            $selection = OfferTypeStatisticsService::selection($_GET);
            $this->validateFilters($selection, OfferTypeStatisticsService::options(Database::pdo()));
            $comparison = OfferTypeComparisonService::selection($_GET, $selection);
            $detail = OfferTypeStatisticsService::detailSelection($_GET);
            $result = OfferTypeStatisticsService::offers(Database::pdo(), $selection + $detail);
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            $error = $e->getMessage();
            $selection = OfferTypeStatisticsService::selection([]);
            $comparison = OfferTypeComparisonService::selection([], $selection);
        }
        $filterQuery = OfferTypeStatisticsService::filterQuery($selection, $comparison);
        return $this->render('reports/offer-type-details', compact('selection','filterQuery','detail','result','error'));
    }

    public function exportCustomers(): void { $this->exportExcel(false); }
    public function exportOffers(): void { $this->exportExcel(true); }

    private function exportExcel(bool $offers): void
    {
        if(!$this->tenantAccess(true))return;
        \require_login();
        Auth::requirePermission('offers.view');
        Auth::requirePermission('offers.analytics');
        try {
            $pdo = Database::pdo();
            if(\App\Tenancy\OfferReadMode::enabled()){
                $context=\App\Tenancy\TenantCustomerRelation::context($pdo);
                (new \App\Tenancy\TenantOfferAccess($pdo))->requireAction($context['actor'],$context['tenant'],'analytics.export');
            }
            $options = OfferTypeStatisticsService::options($pdo);
            $selection = OfferTypeStatisticsService::selection($_GET);
            $this->validateFilters($selection, $options);
            if ($offers) {
                $detail = OfferTypeStatisticsService::detailSelection(array_replace($_GET, ['page'=>1]));
                $path = OfferTypeExcelExportService::offers($pdo, $selection, $detail, $options);
                $name = 'angebote-'.$detail['category'].'-'.$detail['metric'];
            } else {
                $path = OfferTypeExcelExportService::customers($pdo, $selection, $options);
                $name = 'angebote-nach-kunde';
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: private, no-store');
            echo $e->getMessage();
            return;
        }
        try {
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$name.'-'.$selection['from'].'_'.$selection['to'].'.xlsx"');
            header('Content-Length: '.filesize($path));
            header('Cache-Control: private, no-store');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
        } finally { unlink($path); }
    }

    private function tenantAccess(bool $export): bool
    {
        if(!\App\Tenancy\OfferReadMode::enabled())return true;
        Auth::requireLogin();header('Cache-Control: no-store');
        try{
            $pdo=Database::pdo();$c=\App\Tenancy\TenantCustomerRelation::context($pdo);
            \App\Tenancy\TenantOfferReportScope::current($pdo);
            if($export)(new \App\Tenancy\TenantOfferAccess($pdo))->requireAction($c['actor'],$c['tenant'],'analytics.export');
            return true;
        }catch(\DomainException $e){http_response_code(403);echo 'Keine Berechtigung für diese Mandantenauswertung.';return false;}
        catch(\RuntimeException $e){if($e->getCode()!==403)throw $e;http_response_code(403);echo \e($e->getMessage());return false;}
    }

    private function validateFilters(array $selection, array $options): void
    {
        foreach (['created_by','customer_id'] as $field) {
            $selectedIds = $field === 'created_by' ? $selection[$field] : ($selection[$field] === '' ? [] : [$selection[$field]]);
            $availableIds = array_map('intval', array_column($options[$field], 'id'));
            foreach ($selectedIds as $id) {
                if (!in_array((int)$id, $availableIds, true)) {
                    throw new InvalidArgumentException('Der ausgewählte Sachbearbeiter oder Kunde ist nicht verfügbar.');
                }
            }
        }
    }

}
