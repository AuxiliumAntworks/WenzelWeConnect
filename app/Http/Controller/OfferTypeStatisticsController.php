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
            foreach (['created_by','customer_id'] as $field) {
                if ($selection[$field] !== '' && !in_array((int)$selection[$field], array_map('intval', array_column($options[$field], 'id')), true)) {
                    throw new InvalidArgumentException('Der ausgewählte Sachbearbeiter oder Kunde ist nicht verfügbar.');
                }
            }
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
}
