<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/** Current outcomes grouped by offer date and enabled document block kinds. */
final class OfferTypeStatisticsService
{
    public const CATEGORIES = [
        'freight_spot'=>'Tagespreisofferte', 'sea_freight'=>'Seefracht',
        'intermodal_route'=>'Intermodal', 'warehouse_logistics'=>'Lagerlogistik',
        'general'=>'Allgemein / Straße',
    ];
    public const STATUSES = ['accepted'=>'Angenommen', 'rejected'=>'Abgelehnt', 'open'=>'Offen', 'expired'=>'Abgelaufen', 'cancelled'=>'Storniert', 'other'=>'Sonstige / archiviert'];

    public static function presets(?int $selectedYear = null): array
    {
        $year = (int)(new DateTimeImmutable('today', new DateTimeZone('Europe/Vienna')))->format('Y');
        $selectedYear ??= $year;
        $ranges = [
            'previous_year'=>['Vorjahr', $year - 1, '01-01', '12-31', 'year'],
            'current_year'=>['Aktuelles Jahr', $year, '01-01', '12-31', 'year'],
            'full_year'=>['Ganzes Jahr', $selectedYear, '01-01', '12-31', 'year'],
            'q1'=>['Q1', $selectedYear, '01-01', '03-31', 'quarter'],
            'q2'=>['Q2', $selectedYear, '04-01', '06-30', 'quarter'],
            'q3'=>['Q3', $selectedYear, '07-01', '09-30', 'quarter'],
            'q4'=>['Q4', $selectedYear, '10-01', '12-31', 'quarter'],
            'h1'=>['1. HJ', $selectedYear, '01-01', '06-30', 'custom'],
            'h2'=>['2. HJ', $selectedYear, '07-01', '12-31', 'custom'],
        ];
        $presets = [];
        foreach ($ranges as $key=>[$label, $rangeYear, $from, $to, $period]) {
            $presets[$key] = ['label'=>$label, 'from'=>$rangeYear.'-'.$from, 'to'=>$rangeYear.'-'.$to, 'period'=>$period];
        }
        return $presets;
    }

    public static function selection(array $input): array
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Vienna'));
        if (array_key_exists('preset', $input)) {
            $key = $input['preset'];
            if (!is_string($key) || !isset(self::presets()[$key])) {
                throw new InvalidArgumentException('Bitte eine gültige Zeitraum-Vorauswahl wählen.');
            }
            $baseInput = $input;
            unset($baseInput['preset']);
            $yearButton = in_array($key, ['previous_year','current_year'], true);
            try {
                $base = self::selection($baseInput);
            } catch (InvalidArgumentException $e) {
                if (!$yearButton) { throw $e; }
                $base = self::selection([]);
            }
            $selectedYear = (int)substr($base['from'], 0, 4);
            $presets = self::presets($selectedYear);
            $quarters = $base['quarters'];
            if (preg_match('/^q([1-4])$/D', $key, $match)) {
                $quarter = (int)$match[1];
                $quarters = in_array($quarter, $quarters, true)
                    ? array_values(array_diff($quarters, [$quarter])) : [...$quarters, $quarter];
                $range = ['period'=>$quarters ? 'quarters' : 'year', 'from'=>$selectedYear.'-01-01', 'quarters'=>$quarters];
            } elseif (in_array($key, ['h1','h2'], true)) {
                $range = ['period'=>'quarters', 'from'=>$selectedYear.'-01-01', 'quarters'=>$key === 'h1' ? [1,2] : [3,4]];
            } elseif ($yearButton && $quarters) {
                $targetYear = (int)substr($presets[$key]['from'], 0, 4);
                $range = ['period'=>'quarters', 'from'=>$targetYear.'-01-01', 'quarters'=>$quarters];
            } else {
                $range = $presets[$key] + ['quarters'=>[]];
            }
            $input = array_replace($input, $range);
        }

        $period = $input['period'] ?? (isset($input['from']) || isset($input['to']) ? 'custom' : 'year');
        if (!is_string($period) || !in_array($period, ['custom','month','quarter','quarters','year'], true)) {
            throw new InvalidArgumentException('Bitte einen gültigen Zeitraumtyp auswählen.');
        }
        $quarters = [];
        if ($period === 'quarters') {
            $rawQuarters = $input['quarters'] ?? [];
            if (!is_array($rawQuarters) || count($rawQuarters) > 4) {
                throw new InvalidArgumentException('Bitte gültige Quartale auswählen.');
            }
            foreach ($rawQuarters as $quarter) {
                if ((!is_int($quarter) && !is_string($quarter)) || !in_array((string)$quarter, ['1','2','3','4'], true)) {
                    throw new InvalidArgumentException('Bitte gültige Quartale auswählen.');
                }
                $quarters[] = (int)$quarter;
            }
            $quarters = array_values(array_unique($quarters));
            sort($quarters);
            if (!$quarters) { $period = 'year'; }
        }
        $dates = CommercialStatusAnalysisService::selection('offers', [
            'from'=>$input['from'] ?? $today->format('Y-01-01'),
            'to'=>$period === 'custom' ? ($input['to'] ?? $today->format('Y-12-31')) : ($input['from'] ?? $today->format('Y-01-01')),
        ]);
        $from = new DateTimeImmutable($dates['from']);
        if ($period === 'quarters') {
            $year = $from->format('Y');
            $firstMonth = 1 + 3 * ($quarters[0] - 1);
            $lastMonth = 1 + 3 * ($quarters[count($quarters) - 1] - 1);
            $from = $from->setDate((int)$year, $firstMonth, 1);
            $end = $from->setDate((int)$year, $lastMonth, 1)->modify('+3 months');
            $dates = CommercialStatusAnalysisService::selection('offers', ['from'=>$from->format('Y-m-d'), 'to'=>$end->modify('-1 day')->format('Y-m-d')]);
        } elseif ($period !== 'custom') {
            $month = (int)$from->format('n');
            $startMonth = match ($period) { 'year'=>1, 'quarter'=>1 + 3 * intdiv($month - 1, 3), default=>$month };
            $from = $from->setDate((int)$from->format('Y'), $startMonth, 1);
            $end = $from->modify(match ($period) { 'year'=>'+1 year', 'quarter'=>'+3 months', default=>'+1 month' });
            $dates = CommercialStatusAnalysisService::selection('offers', ['from'=>$from->format('Y-m-d'), 'to'=>$end->modify('-1 day')->format('Y-m-d')]);
        }
        if ($period === 'quarter') { $quarters = [1 + intdiv((int)$from->format('n') - 1, 3)]; }
        // Bound chart size and reporting work while permitting multi-year comparisons.
        if (new DateTimeImmutable($dates['end']) > $from->modify('+10 years')) {
            throw new InvalidArgumentException('Bitte höchstens zehn Jahre pro Auswertung auswählen.');
        }
        $selection = ['period'=>$period, 'from'=>$dates['from'], 'to'=>$dates['to'], 'end'=>$dates['end'], 'quarters'=>$quarters];
        $selection['ranges'] = [['from'=>$dates['from'], 'end'=>$dates['end']]];
        if ($quarters) {
            $selection['ranges'] = [];
            foreach ($quarters as $quarter) {
                $start = $from->setDate((int)$from->format('Y'), 1 + 3 * ($quarter - 1), 1);
                $selection['ranges'][] = ['from'=>$start->format('Y-m-d'), 'end'=>$start->modify('+3 months')->format('Y-m-d')];
            }
        }
        $creators = $input['created_by'] ?? [];
        if ($creators === '') { $creators = []; }
        if (!is_array($creators)) { $creators = [$creators]; }
        if (count($creators) > 1000) { throw new InvalidArgumentException('Zu viele Sachbearbeiter ausgewählt.'); }
        $selection['created_by'] = [];
        foreach ($creators as $creator) {
            $selection['created_by'][] = self::filterId($creator);
        }
        $selection['created_by'] = array_values(array_unique($selection['created_by']));
        sort($selection['created_by'], SORT_NUMERIC);
        $customer = $input['customer_id'] ?? '';
        $selection['customer_id'] = $customer === '' ? '' : self::filterId($customer);
        return $selection;
    }

    private static function filterId(mixed $value): string
    {
        if ((!is_string($value) && !is_int($value)) || !ctype_digit((string)$value) || (int)$value < 1 || strlen((string)$value) > 10) {
            throw new InvalidArgumentException('Bitte gültige Sachbearbeiter- und Kundenfilter auswählen.');
        }
        return (string)(int)$value;
    }

    public static function periodLabel(array $selection): string
    {
        return $selection['quarters']
            ? implode(' + ', array_map(static fn(int $quarter): string => 'Q'.$quarter, $selection['quarters'])).' / '.substr($selection['from'], 0, 4)
            : $selection['from'].' – '.$selection['to'];
    }

    public static function options(PDO $pdo): array
    {
        $scope=\App\Tenancy\TenantOfferReportScope::current($pdo);
        if($scope!==null){
            $where=implode(' AND ',$scope['where']);$result=[];
            foreach(['created_by'=>['users','created_by'],'customer_id'=>['customers','customer_id']] as $key=>[$table,$column]){
                $s=$pdo->prepare('SELECT DISTINCT resource.id,resource.name FROM '.$table.' resource JOIN offers o ON o.'.$column.'=resource.id WHERE '.$where.' ORDER BY resource.name,resource.id');
                $s->execute($scope['params']);$result[$key]=$s->fetchAll(PDO::FETCH_ASSOC);
            }
            return $result;
        }
        // Include inactive people and customers if they still have offers.
        return [
            'created_by'=>$pdo->query('SELECT DISTINCT u.id,u.name FROM users u JOIN offers o ON o.created_by=u.id ORDER BY u.name,u.id')->fetchAll(PDO::FETCH_ASSOC),
            'customer_id'=>$pdo->query('SELECT DISTINCT c.id,c.name FROM customers c JOIN offers o ON o.customer_id=c.id ORDER BY c.name,c.id')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    public static function report(PDO $pdo, array $input): array
    {
        $selection = self::selection($input);
        $report = ['total'=>0, 'assignments'=>0, 'multiple'=>0, 'totals'=>self::emptyCounts(), 'categories'=>[], 'months'=>[], 'customers'=>[]];
        foreach (self::CATEGORIES as $key=>$label) { $report['categories'][$key] = self::emptyCounts() + ['label'=>$label, 'reasons'=>[]]; }
        $month = (new DateTimeImmutable($selection['from']))->modify('first day of this month');
        while ($month->format('Y-m-d') < $selection['end']) {
            $report['months'][$month->format('Y-m')] = array_fill_keys(array_keys(self::CATEGORIES), self::emptyCounts());
            $month = $month->modify('+1 month');
        }
        foreach (self::classifiedOffers($pdo, $selection) as $classified) {
            self::addOffer($report, $classified['offer'], $classified['kinds']);
        }
        foreach ($report['categories'] as &$category) { arsort($category['reasons']); }
        unset($category);
        uasort($report['customers'], static fn(array $a, array $b): int => strnatcasecmp($a['label'], $b['label']) ?: ($a['id'] <=> $b['id']));
        return $report;
    }

    /** Shared cohort and classifier ensure drill-down rows reconcile with every count. */
    private static function classifiedOffers(PDO $pdo, array $selection, bool $includeDetails = false): iterable
    {
        $dateConditions = [];
        $params = [];
        foreach ($selection['ranges'] as $index=>$range) {
            $dateConditions[] = "(o.offer_date >= :start_$index AND o.offer_date < :end_$index)";
            $params[':start_'.$index] = $range['from'];
            $params[':end_'.$index] = $range['end'];
        }
        $where = '('.implode(' OR ', $dateConditions).')';
        $scope=\App\Tenancy\TenantOfferReportScope::current($pdo);
        if($scope!==null){$where.=' AND '.implode(' AND ',$scope['where']);$params+=$scope['params'];}
        if (DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at')) { $where .= ' AND o.hidden_at IS NULL'; }
        if ($selection['customer_id'] !== '') {
            $where .= ' AND o.customer_id=:customer_id';
            $params[':customer_id'] = (int)$selection['customer_id'];
        }
        if ($selection['created_by']) {
            $placeholders = [];
            foreach ($selection['created_by'] as $index=>$creator) {
                $placeholder = ':creator_'.$index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = (int)$creator;
            }
            $where .= ' AND o.created_by IN ('.implode(',', $placeholders).')';
        }
        // Select only classification metadata; never fetch large block contents or data_json.
        // The library aliases and group fallback match OfferShowDataService.
        $order = $includeDetails ? 'o.offer_date DESC,o.id DESC,b.id' : 'o.id,b.id';
        $detailSelect = $includeDetails ? ',o.offer_number,o.valid_until,o.title AS offer_title,owner.name AS creator_name' : '';
        $detailJoin = $includeDetails ? ' LEFT JOIN users owner ON owner.id=o.created_by' : '';
        $query = $pdo->prepare("SELECT o.id,o.offer_date,o.status,o.sent_at,o.customer_id,c.name AS customer_name,c.zip AS customer_zip,c.city AS customer_city,
            COALESCE(NULLIF(o.rejection_reason_label,''),r.label,'Ohne Angabe') AS reason,
            b.block_code,b.title,COALESCE(NULLIF(b.group_code,''),NULLIF(l.group_code,'')) AS group_code,
            l.code AS library_code,l.name AS library_name,l.block_type,l.config_json,l.group_code AS library_group_code $detailSelect
            FROM offers o
            LEFT JOIN customers c ON c.id=o.customer_id
            LEFT JOIN offer_rejection_reasons r ON r.id=o.rejection_reason_id
            LEFT JOIN offer_block_instances b ON b.offer_id=o.id AND b.is_enabled=1
            LEFT JOIN offer_blocks l ON l.id=b.block_id
            $detailJoin
            WHERE $where ORDER BY $order");
        $query->execute($params);
        $offer = null;
        $kinds = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            if ($offer !== null && (int)$offer['id'] !== (int)$row['id']) {
                yield ['offer'=>$offer, 'kinds'=>$kinds ?: ['general'=>true]];
                $kinds = [];
            }
            $offer = $row;
            $kind = OfferBlockEditorRegistry::kind($row);
            if (isset(self::CATEGORIES[$kind])) { $kinds[$kind] = true; }
        }
        if ($offer !== null) { yield ['offer'=>$offer, 'kinds'=>$kinds ?: ['general'=>true]]; }
    }

    public static function detailSelection(array $input): array
    {
        $category = $input['category'] ?? '';
        $metric = $input['metric'] ?? 'total';
        if (!is_string($category) || !isset(self::CATEGORIES[$category])
            || !is_string($metric) || !isset((['total'=>'Erstellt','sent'=>'Versendet'] + self::STATUSES)[$metric])) {
            throw new InvalidArgumentException('Bitte eine gültige Kategorie und Kennzahl auswählen.');
        }
        $page = $input['page'] ?? '1';
        if ((!is_string($page) && !is_int($page)) || !ctype_digit((string)$page) || (int)$page < 1 || (int)$page > 100000 || strlen((string)$page) > 6) {
            throw new InvalidArgumentException('Bitte eine gültige Seite auswählen.');
        }
        return ['category'=>$category, 'metric'=>$metric, 'page'=>(int)$page];
    }

    public static function offers(PDO $pdo, array $input): array
    {
        $selection = self::selection($input);
        $detail = self::detailSelection($input);
        $result = ['offers'=>[], 'total'=>0, 'page'=>$detail['page'], 'page_size'=>50];
        $offset = ($detail['page'] - 1) * $result['page_size'];
        foreach (self::matchingOffers($pdo, $input) as $offer) {
            if ($result['total'] >= $offset && count($result['offers']) < $result['page_size']) {
                $result['offers'][] = $offer;
            }
            ++$result['total'];
        }
        $result['pages'] = max(1, (int)ceil($result['total'] / $result['page_size']));
        return $result;
    }

    /** All matching offers, in list order; exports deliberately ignore pagination. */
    public static function matchingOffers(PDO $pdo, array $input): iterable
    {
        $selection = self::selection($input);
        $detail = self::detailSelection(array_replace($input, ['page'=>1]));
        foreach (self::classifiedOffers($pdo, $selection, true) as $classified) {
            $offer = $classified['offer'];
            $bucket = self::statusBucket((string)$offer['status']);
            $sent = $offer['sent_at'] !== null && trim((string)$offer['sent_at']) !== '';
            if (!isset($classified['kinds'][$detail['category']])
                || ($detail['metric'] === 'sent' && !$sent)
                || (!in_array($detail['metric'], ['total','sent'], true) && $bucket !== $detail['metric'])) {
                continue;
            }
            $offer['category_labels'] = array_map(static fn(string $kind): string => self::CATEGORIES[$kind], array_keys($classified['kinds']));
            $offer['status_label'] = self::STATUSES[$bucket];
            $validUntil = substr((string)($offer['valid_until'] ?? ''), 0, 10);
            $date = preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $validUntil) ? DateTimeImmutable::createFromFormat('!Y-m-d', $validUntil) : false;
            $offer['valid_until'] = $date && $date->format('Y-m-d') === $validUntil ? $validUntil : null;
            yield $offer;
        }
    }

    public static function filterQuery(array $selection, array $comparison): array
    {
        return array_intersect_key($selection, array_flip(['period','from','to','quarters','created_by','customer_id']))
            + ['compare'=>$comparison['mode'], 'compare_from'=>$comparison['selection']['from'], 'compare_to'=>$comparison['selection']['to']];
    }

    private static function statusBucket(string $status): string
    {
        $status = OfferStatusService::key($status);
        $knownOpen = ['draft','prepared','created','review','approval_pending','approved','sent','delivered','downloaded','viewed','change_requested','calculation'];
        return isset(self::STATUSES[$status]) ? $status : (in_array($status, $knownOpen, true) ? 'open' : 'other');
    }

    /** Always show the complete calendar year of the selected start date. */
    public static function yearlyTrend(PDO $pdo, array $input): array
    {
        $selection = self::selection($input);
        $year = substr($selection['from'], 0, 4);
        $annual = self::report($pdo, array_replace($selection, [
            'period'=>'year', 'from'=>$year.'-01-01', 'to'=>$year.'-12-31',
        ]));
        return ['year'=>$year, 'months'=>$annual['months']];
    }

    public static function rate(array $counts, bool $sent = false): ?float
    {
        $denominator = $sent ? $counts['sent'] : $counts['accepted'] + $counts['rejected'];
        return $denominator > 0 ? 100 * $counts['accepted'] / $denominator : null;
    }

    private static function emptyCounts(): array
    {
        return ['total'=>0, 'sent'=>0] + array_fill_keys(array_keys(self::STATUSES), 0);
    }

    private static function addOffer(array &$report, array $offer, array $kinds): void
    {
        $kinds = $kinds ?: ['general'=>true];
        $bucket = self::statusBucket((string)$offer['status']);
        $sent = $offer['sent_at'] !== null && trim((string)$offer['sent_at']) !== '';
        $increment = static function(array &$counts) use ($bucket, $sent): void {
            ++$counts['total']; ++$counts[$bucket]; $counts['sent'] += (int)$sent;
        };
        ++$report['total'];
        $report['assignments'] += count($kinds);
        $report['multiple'] += (int)(count($kinds) > 1);
        $increment($report['totals']);
        $customerId = (int)$offer['customer_id'];
        $report['customers'][$customerId] ??= [
            'id'=>$customerId,
            'label'=>trim((string)$offer['customer_name']) ?: ($customerId > 0 ? 'Kunde #'.$customerId.' (nicht verfügbar)' : 'Ohne Kunde'),
            'zip'=>(string)($offer['customer_zip'] ?? ''), 'city'=>(string)($offer['customer_city'] ?? ''),
            'total'=>0, 'categories'=>array_fill_keys(array_keys(self::CATEGORIES), 0),
        ];
        ++$report['customers'][$customerId]['total'];
        foreach (array_keys($kinds) as $kind) {
            ++$report['customers'][$customerId]['categories'][$kind];
            $increment($report['categories'][$kind]);
            $increment($report['months'][substr((string)$offer['offer_date'], 0, 7)][$kind]);
            if ($bucket === 'rejected') {
                $reason = trim((string)$offer['reason']) ?: 'Ohne Angabe';
                $report['categories'][$kind]['reasons'][$reason] = ($report['categories'][$kind]['reasons'][$reason] ?? 0) + 1;
            }
        }
    }
}
