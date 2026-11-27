<?php

declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class CustomerOfferAnalysisService
{
    private const PERIODS = [
        'year' => 'Gesamtjahr',
        'q1' => 'Q1',
        'q2' => 'Q2',
        'q3' => 'Q3',
        'q4' => 'Q4',
        'm01' => 'Jänner',
        'm02' => 'Februar',
        'm03' => 'März',
        'm04' => 'April',
        'm05' => 'Mai',
        'm06' => 'Juni',
        'm07' => 'Juli',
        'm08' => 'August',
        'm09' => 'September',
        'm10' => 'Oktober',
        'm11' => 'November',
        'm12' => 'Dezember',
    ];

    private const MODES = [
        'single' => 'Einzelzeitraum',
        'years' => 'Jahre vergleichen',
        'periods' => 'Zeiträume vergleichen',
    ];

    public function handle(): string
    {
        require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('offers.analytics');

        $pdo = Database::pdo();
        $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
        // Decision A1 (26.11.2026): in the tenant path only offers of the working tenant within the read rights,
        // governed by the tenant right "Auswertungen ansehen"; the previous path stays unchanged.
        $tenantScope = null;
        $context = \App\Tenancy\TenantCustomerRelation::context($pdo);
        if (is_array($context)) {
            $actor = (int)$context['actor'];$tenant = (int)$context['tenant'];
            if (!(new \App\Tenancy\OfferActionPermissionResolver($pdo))->resolve($actor, $tenant, 'action.offers.analytics.view')->permissionGranted) {
                http_response_code(403);
                return 'Keine Berechtigung für Angebotsauswertungen in diesem Mandanten.';
            }
            $tenantScope = \App\Tenancy\OfferReadFilter::forUser($actor, $tenant);
        }
        $customerStmt = $pdo->prepare('SELECT id,name,main_customer_number FROM customers WHERE id=:id');
        $customerStmt->execute([':id' => $customerId]);
        $customer = $customerStmt->fetch(PDO::FETCH_ASSOC);
        if (!$customer) {
            http_response_code(404);
            return $this->renderNotFound();
        }

        $offersReady = \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offers');
        $offers = $offersReady ? $this->loadOffers($pdo, $customerId, $tenantScope) : [];
        $currentYear = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('Y');
        $years = $this->availableYears($offers, $currentYear);
        $selection = self::selection($_GET, $years, $currentYear);
        $ranges = self::comparisonRanges($selection);
        $datasets = [];
        foreach ($ranges as $range) {
            $datasets[] = $this->aggregate($offers, $range);
        }

        $reasonLabels = [];
        foreach ($datasets as $dataset) {
            foreach (array_keys($dataset['reasons']) as $reason) {
                $reasonLabels[$reason] = true;
            }
        }
        $reasonLabels = array_keys($reasonLabels);
        natcasesort($reasonLabels);
        $reasonLabels = array_values($reasonLabels);

        return (new \App\Views\ViewRenderer())->render('customers/offer-analysis', compact(
            'customer', 'offersReady', 'years', 'selection', 'datasets', 'reasonLabels'
        ));
    }

    /** @param array<string,mixed> $input @param array<int,int> $years @return array<string,mixed> */
    public static function selection(array $input, array $years, int $currentYear): array
    {
        $year = (int)($input['year'] ?? $currentYear);
        if (!in_array($year, $years, true)) { $year = $currentYear; }
        $compareYear = (int)($input['compare_year'] ?? ($year - 1));
        if (!in_array($compareYear, $years, true)) { $compareYear = $year - 1; }
        $period = strtolower(trim((string)($input['period'] ?? 'year')));
        if (!isset(self::PERIODS[$period])) { $period = 'year'; }
        $comparePeriod = strtolower(trim((string)($input['compare_period'] ?? ($period === 'year' ? 'year' : self::previousPeriod($period)))));
        if (!isset(self::PERIODS[$comparePeriod])) { $comparePeriod = 'year'; }
        $mode = strtolower(trim((string)($input['mode'] ?? 'single')));
        if (!isset(self::MODES[$mode])) { $mode = 'single'; }

        return compact('year', 'compareYear', 'period', 'comparePeriod', 'mode') + [
            'periodOptions' => self::PERIODS,
            'modeOptions' => self::MODES,
        ];
    }

    /** @param array<string,mixed> $selection @return array<int,array<string,mixed>> */
    public static function comparisonRanges(array $selection): array
    {
        $first = self::range((int)$selection['year'], (string)$selection['period']);
        if ($selection['mode'] === 'years') {
            return [$first, self::range((int)$selection['compareYear'], (string)$selection['period'])];
        }
        if ($selection['mode'] === 'periods') {
            return [$first, self::range((int)$selection['compareYear'], (string)$selection['comparePeriod'])];
        }
        return [$first];
    }

    /** @return array{label:string,start:string,end:string,year:int,period:string} */
    public static function range(int $year, string $period): array
    {
        $period = isset(self::PERIODS[$period]) ? $period : 'year';
        $months = ['year' => [1, 1], 'q1' => [1, 4], 'q2' => [4, 7], 'q3' => [7, 10], 'q4' => [10, 1]];
        if (str_starts_with($period, 'm')) {
            $startMonth = (int)substr($period, 1);
            $endMonth = $startMonth === 12 ? 1 : $startMonth + 1;
        } else {
            [$startMonth, $endMonth] = $months[$period];
        }
        $endYear = $endMonth === 1 ? $year + 1 : $year;
        $label = $period === 'year' ? (string)$year : self::PERIODS[$period].' '.$year;
        return [
            'label' => $label,
            'start' => sprintf('%04d-%02d-01', $year, $startMonth),
            'end' => sprintf('%04d-%02d-01', $endYear, $endMonth),
            'year' => $year,
            'period' => $period,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    /** @param array{where:list<string>,params:array<string,mixed>}|null $tenantScope */
    private function loadOffers(PDO $pdo, int $customerId, ?array $tenantScope = null): array
    {
        $columns = ['o.id', 'o.status', 'o.offer_date', 'o.created_at'];
        foreach (['sent_at', 'accepted_at', 'rejected_at'] as $column) {
            if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', $column)) { $columns[] = 'o.'.$column; }
        }
        $reasonLabelReady = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'rejection_reason_label');
        $reasonJoinReady = \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'rejection_reason_id') && \App\Core\DatabaseSchema::cachedTableExists($pdo, 'offer_rejection_reasons');
        if ($reasonLabelReady && $reasonJoinReady) {
            $columns[] = "COALESCE(NULLIF(o.rejection_reason_label,''),rr.label) AS rejection_reason_label";
        } elseif ($reasonLabelReady) {
            $columns[] = 'o.rejection_reason_label';
        } elseif ($reasonJoinReady) {
            $columns[] = 'rr.label AS rejection_reason_label';
        } else {
            $columns[] = 'NULL AS rejection_reason_label';
        }
        $join = $reasonJoinReady ? ' LEFT JOIN offer_rejection_reasons rr ON rr.id=o.rejection_reason_id' : '';
        $where = 'o.customer_id=:customer_id';
        if (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at')) { $where .= ' AND o.hidden_at IS NULL'; }
        $params = [':customer_id' => $customerId];
        if ($tenantScope !== null) {
            $where .= ' AND '.implode(' AND ', $tenantScope['where']);
            $params += $tenantScope['params'];
        }
        // Nutzerentscheidung 26.11.2026 (gesonderte Korrektur): der bisherige Weg zählt nur Angebote des Bestandsmandanten.
        elseif (\App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id')) {
            $where .= ' AND (o.tenant_id=:legacy_tenant OR o.tenant_id IS NULL)';
            $params[':legacy_tenant'] = \App\Tenancy\TenantLegacyOwner::id($pdo);
        }
        $stmt = $pdo->prepare('SELECT '.implode(',', $columns).' FROM offers o'.$join.' WHERE '.$where.' ORDER BY o.id');
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param array<int,array<string,mixed>> $offers @return array<int,int> */
    private function availableYears(array $offers, int $currentYear): array
    {
        $years = [$currentYear => true, $currentYear - 1 => true];
        foreach ($offers as $offer) {
            $date = self::cohortDate($offer);
            if ($date !== null) { $years[(int)substr($date, 0, 4)] = true; }
        }
        $knownYears = array_map('intval', array_keys($years));
        $minimum = max(2000, min($knownYears) - 1);
        $maximum = min(2100, max($knownYears));
        for ($year = $minimum; $year <= $maximum; ++$year) { $years[$year] = true; }
        $result = array_map('intval', array_keys($years));
        rsort($result, SORT_NUMERIC);
        return $result;
    }

    /** @param array<int,array<string,mixed>> $offers @param array<string,mixed> $range @return array<string,mixed> */
    private function aggregate(array $offers, array $range): array
    {
        $total = $won = $lost = 0;
        $reasons = [];
        foreach ($offers as $offer) {
            if (!self::isSentCohort($offer)) { continue; }
            $date = self::cohortDate($offer);
            if ($date === null || $date < $range['start'] || $date >= $range['end']) { continue; }
            ++$total;
            $status = \App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft'));
            if ($status === 'accepted') { ++$won; }
            if ($status === 'rejected') {
                ++$lost;
                $reason = trim((string)($offer['rejection_reason_label'] ?? '')) ?: 'Ohne Grundangabe';
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
            }
        }
        arsort($reasons, SORT_NUMERIC);
        $decided = $won + $lost;
        return $range + [
            'total' => $total,
            'won' => $won,
            'lost' => $lost,
            'open' => max(0, $total - $decided),
            'decided' => $decided,
            'wonRate' => $total > 0 ? $won / $total * 100 : 0.0,
            'lostRate' => $total > 0 ? $lost / $total * 100 : 0.0,
            'wonDecisionRate' => $decided > 0 ? $won / $decided * 100 : 0.0,
            'reasons' => $reasons,
        ];
    }

    /** @param array<string,mixed> $offer */
    public static function isSentCohort(array $offer): bool
    {
        if (trim((string)($offer['sent_at'] ?? '')) !== '') { return true; }
        return in_array(\App\Services\OfferStatusService::key((string)($offer['status'] ?? 'draft')), [
            'sent', 'delivered', 'downloaded', 'viewed', 'change_requested', 'accepted', 'rejected',
        ], true);
    }

    /** @param array<string,mixed> $offer */
    public static function cohortDate(array $offer): ?string
    {
        foreach (['sent_at', 'accepted_at', 'rejected_at', 'offer_date', 'created_at'] as $column) {
            $value = trim((string)($offer[$column] ?? ''));
            if ($value !== '' && preg_match('/^\d{4}-\d{2}-\d{2}/', $value, $match)) { return $match[0]; }
        }
        return null;
    }

    private static function previousPeriod(string $period): string
    {
        if (str_starts_with($period, 'm') && isset(self::PERIODS[$period])) {
            $month = (int)substr($period, 1);
            return sprintf('m%02d', $month === 1 ? 12 : $month - 1);
        }
        return ['q2' => 'q1', 'q3' => 'q2', 'q4' => 'q3'][$period] ?? 'year';
    }

    private function renderNotFound(): string
    {
        ob_start();
        page_start('Angebotsauswertung', 'Das ausgewählte Unternehmen wurde nicht gefunden.');
        echo '<div class="uk-alert-danger" uk-alert>Unternehmen nicht gefunden.</div>';
        page_end();
        return (string)ob_get_clean();
    }
}
