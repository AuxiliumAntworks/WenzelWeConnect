<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferTypeStatisticsService;
use App\Services\OfferTypeComparisonService;
use InvalidArgumentException;

final class OfferTypeStatisticsController extends AbstractController
{
    public function index(): string
    {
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
