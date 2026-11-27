<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\AuditedPDO;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use Throwable;

final class RevenueReportingService
{
    public const SOURCES = ['shippingnet'=>'Shipping.net', 'translogica'=>'Translogica'];

    public static function isReady(PDO $pdo): bool
    {
        foreach (['customer_external_ids','revenue_import_files','revenue_facts'] as $table) {
            try {
                if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, $table)) { return false; }
            } catch (Throwable) { return false; }
        }
        return true;
    }

    public static function normalizeSource(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/[^a-z0-9]+/', '', $value) ?: '';
        if (in_array($value, ['shippingnet','shipping','sn'], true)) { return 'shippingnet'; }
        if (in_array($value, ['translogica','translogic','tl'], true)) { return 'translogica'; }
        return '';
    }

    public static function sourceLabel(string $source): string
    {
        return self::SOURCES[$source] ?? ($source !== '' ? $source : 'Unbekannt');
    }

    public static function customerGroupIds(PDO $pdo, int $customerId): array
    {
        if ($customerId <= 0) { return []; }
        $root = $customerId;
        $seen = [];
        for ($i=0;$i<30;$i++) {
            if (isset($seen[$root])) { break; }
            $seen[$root] = true;
            $stmt = $pdo->prepare('SELECT parent_customer_id FROM customers WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$root]);
            $parent = (int)($stmt->fetchColumn() ?: 0);
            if ($parent <= 0) { break; }
            $root = $parent;
        }
        $ids = [$root]; $frontier = [$root];
        for ($depth=0;$depth<30 && $frontier;$depth++) {
            $ph = implode(',', array_fill(0,count($frontier),'?'));
            $stmt = $pdo->prepare('SELECT id FROM customers WHERE parent_customer_id IN ('.$ph.')');
            $stmt->execute(array_values($frontier));
            $next = [];
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
                $id=(int)$id; if ($id>0 && !in_array($id,$ids,true)) { $ids[]=$id; $next[]=$id; }
            }
            $frontier=$next;
        }
        return $ids;
    }

    public static function periodRange(
        string $preset,
        ?string $from = null,
        ?string $to = null,
        ?int $year = null,
        ?int $month = null,
        ?int $quarter = null,
        ?int $week = null
    ): array {
        $tz = new DateTimeZone('Europe/Vienna');
        $now = new DateTimeImmutable('now', $tz);
        $allowedPresets = ['week', 'month', 'quarter', 'halfyear', 'year', 'custom'];
        $preset = in_array(trim($preset), $allowedPresets, true) ? trim($preset) : 'year';

        $parseDate = static function (?string $value) use ($tz): ?DateTimeImmutable {
            $value = trim((string)$value);
            if ($value === '') { return null; }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $tz);
            $errors = DateTimeImmutable::getLastErrors();
            if (!$date || (is_array($errors) && ((int)$errors['warning_count'] > 0 || (int)$errors['error_count'] > 0))) { return null; }
            return $date;
        };

        $fromDate = $parseDate($from);
        $toDate = $parseDate($to);
        $anchor = $fromDate ?? $toDate ?? $now;

        $calendarYear = ($year !== null && $year >= 1900 && $year <= 2200)
            ? $year
            : (int)$anchor->format('Y');
        $isoYear = ($year !== null && $year >= 1900 && $year <= 2200)
            ? $year
            : (int)$anchor->format('o');
        $selectedMonth = ($month !== null && $month >= 1 && $month <= 12)
            ? $month
            : (int)$anchor->format('n');
        $selectedQuarter = ($quarter !== null && $quarter >= 1 && $quarter <= 4)
            ? $quarter
            : (int)ceil((int)$anchor->format('n') / 3);
        $selectedWeek = ($week !== null && $week >= 1 && $week <= 53)
            ? $week
            : (int)$anchor->format('W');

        if ($preset === 'week') {
            $maxWeek = (int)(new DateTimeImmutable($isoYear . '-12-28', $tz))->format('W');
            $selectedWeek = min(max(1, $selectedWeek), $maxWeek);
            $start = $now->setISODate($isoYear, $selectedWeek, 1)->setTime(0, 0);
            $end = $start->modify('+6 days');
            $calendarYear = $isoYear;
        } elseif ($preset === 'month') {
            $start = $now->setDate($calendarYear, $selectedMonth, 1)->setTime(0, 0);
            $end = $start->modify('last day of this month');
        } elseif ($preset === 'quarter') {
            $quarterStartMonth = (($selectedQuarter - 1) * 3) + 1;
            $start = $now->setDate($calendarYear, $quarterStartMonth, 1)->setTime(0, 0);
            $end = $start->modify('+2 months')->modify('last day of this month');
        } elseif ($preset === 'halfyear') {
            $halfyearStartMonth = (int)$anchor->format('n') <= 6 ? 1 : 7;
            $start = $anchor->setDate((int)$anchor->format('Y'), $halfyearStartMonth, 1)->setTime(0, 0);
            $end = $start->modify('+5 months')->modify('last day of this month');
            $calendarYear = (int)$start->format('Y');
        } elseif ($preset === 'custom' && $fromDate && $toDate) {
            $start = $fromDate;
            $end = $toDate;
            $calendarYear = (int)$start->format('Y');
        } elseif ($preset === 'year') {
            $start = $now->setDate($calendarYear, 1, 1)->setTime(0, 0);
            $end = $now->setDate($calendarYear, 12, 31)->setTime(0, 0);
        } else {
            $preset = 'year';
            $calendarYear = (int)$now->format('Y');
            $start = $now->setDate($calendarYear, 1, 1)->setTime(0, 0);
            $end = $now->setDate($calendarYear, 12, 31)->setTime(0, 0);
        }

        if ($end < $start) { [$start, $end] = [$end, $start]; }

        return [
            'preset' => $preset,
            'year' => $preset === 'week' ? $isoYear : $calendarYear,
            'month' => $selectedMonth,
            'quarter' => $selectedQuarter,
            'week' => $selectedWeek,
            'from' => $start->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
            'granularity' => $preset === 'week' ? 'week' : 'month',
        ];
    }

    public static function availableYears(PDO $pdo, array $filters = []): array
    {
        unset($filters['from'], $filters['to'], $filters['granularity']);
        [$where, $params] = self::buildWhere($filters);
        $stmt = $pdo->prepare(
            'SELECT DISTINCT YEAR(rf.period_month) AS revenue_year '
            . 'FROM revenue_facts rf WHERE ' . $where . ' AND rf.period_month IS NOT NULL '
            . 'ORDER BY revenue_year DESC'
        );
        $stmt->execute($params);
        $years = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) ?: [] as $value) {
            $year = (int)$value;
            if ($year >= 1900 && $year <= 2200) { $years[] = $year; }
        }
        return array_values(array_unique($years));
    }

    public static function adaptiveChartSeries(array $byMonth, string $from, string $to): array
    {
        try {
            $fromDate = new \DateTimeImmutable(substr($from, 0, 7).'-01');
            $toDate = new \DateTimeImmutable(substr($to, 0, 7).'-01');
        } catch (\Throwable) {
            $fromDate = new \DateTimeImmutable('first day of this month');
            $toDate = $fromDate;
        }
        if ($toDate < $fromDate) { [$fromDate, $toDate] = [$toDate, $fromDate]; }

        $monthCount = (((int)$toDate->format('Y') - (int)$fromDate->format('Y')) * 12)
            + (int)$toDate->format('n') - (int)$fromDate->format('n') + 1;
        $monthCount = max(1, min($monthCount, 1200));
        $granularity = $monthCount <= 18 ? 'month' : ($monthCount <= 48 ? 'quarter' : 'year');
        $granularityLabel = match ($granularity) {
            'quarter' => 'Quartalsweise',
            'year' => 'Jährliche',
            default => 'Monatliche',
        };

        $rowsByMonth = [];
        foreach ($byMonth as $row) {
            $key = substr((string)($row['group_key'] ?? ''), 0, 7);
            if (preg_match('/^\d{4}-\d{2}$/', $key)) { $rowsByMonth[$key] = $row; }
        }

        $shortMonths = [1=>'Jän',2=>'Feb',3=>'Mär',4=>'Apr',5=>'Mai',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Dez'];
        $buckets = [];
        $bucketOrder = [];
        $cursor = $fromDate;
        for ($index = 0; $index < $monthCount; $index++) {
            $year = (int)$cursor->format('Y');
            $month = (int)$cursor->format('n');
            $quarter = (int)ceil($month / 3);
            $bucketKey = match ($granularity) {
                'quarter' => sprintf('%04d-Q%d', $year, $quarter),
                'year' => (string)$year,
                default => $cursor->format('Y-m'),
            };
            if (!isset($buckets[$bucketKey])) {
                $label = match ($granularity) {
                    'quarter' => 'Q'.$quarter.' '.$year,
                    'year' => (string)$year,
                    default => $monthCount <= 12 ? $shortMonths[$month] : $shortMonths[$month].' '.substr((string)$year, -2),
                };
                $buckets[$bucketKey] = ['label'=>$label,'revenue'=>0.0,'margin'=>0.0];
                $bucketOrder[] = $bucketKey;
            }
            $row = $rowsByMonth[$cursor->format('Y-m')] ?? [];
            $buckets[$bucketKey]['revenue'] += (float)($row['revenue'] ?? 0);
            $buckets[$bucketKey]['margin'] += (float)($row['contribution_margin'] ?? 0);
            $cursor = $cursor->modify('+1 month');
        }

        $labels = [];
        $revenue = [];
        $margin = [];
        foreach ($bucketOrder as $bucketKey) {
            $labels[] = (string)$buckets[$bucketKey]['label'];
            $revenue[] = round((float)$buckets[$bucketKey]['revenue'], 2);
            $margin[] = round((float)$buckets[$bucketKey]['margin'], 2);
        }

        return [
            'labels'=>$labels,
            'revenue'=>$revenue,
            'margin'=>$margin,
            'granularity'=>$granularity,
            'granularity_label'=>$granularityLabel,
            'bucket_count'=>count($labels),
        ];
    }

    public static function aggregate(PDO $pdo, array $filters = [], string $groupBy = 'source'): array
    {
        [$where,$params] = self::buildWhere($filters);
        $groupSql = match ($groupBy) {
            'month' => 'DATE_FORMAT(rf.period_month,"%Y-%m-01")',
            'customer' => 'rf.customer_id',
            'address' => 'CONCAT(COALESCE(rf.customer_id,0),":",COALESCE(rf.customer_address_id,0),":",rf.source,":",CASE WHEN rf.source IN ("shippingnet","translogica") THEN COALESCE(rf.source_customer_number,"") ELSE COALESCE(rf.external_address_id,"") END)',
            'team' => 'COALESCE(NULLIF(rf.source_team,""),"—")',
            'dispatcher' => 'COALESCE(NULLIF(rf.source_dispatcher,""),"—")',
            default => 'rf.source',
        };
        $selectLabel = match ($groupBy) {
            'month' => $groupSql . ' AS group_key',
            'customer' => 'rf.customer_id AS group_key, MAX(c.name) AS group_label',
            'address' => $groupSql . ' AS group_key, MAX(CASE WHEN rf.customer_address_id IS NULL AND rf.customer_id IS NOT NULL THEN CONCAT("Hauptadresse · ",COALESCE(c.name,rf.source_customer_name,"Unternehmen")) ELSE COALESCE(ca.label,ca.name,c.name,rf.source_customer_name,"Nicht zugeordnet") END) AS group_label, MAX(rf.external_address_id) AS external_address_id, MAX(rf.source_customer_number) AS source_customer_number, MAX(rf.source) AS source',
            'team' => $groupSql . ' AS group_key',
            'dispatcher' => $groupSql . ' AS group_key',
            default => 'rf.source AS group_key',
        };
        $joins = ' LEFT JOIN customers c ON c.id=rf.customer_id LEFT JOIN customer_addresses ca ON ca.id=rf.customer_address_id';
        $sql = 'SELECT '.$selectLabel.', COUNT(*) AS booking_count, SUM(rf.revenue) AS revenue, SUM(rf.costs) AS costs, SUM(rf.contribution_margin) AS contribution_margin FROM revenue_facts rf'.$joins.' WHERE '.$where.' GROUP BY '.$groupSql.' ORDER BY ' . ($groupBy==='month' ? 'group_key' : 'revenue DESC');
        $stmt=$pdo->prepare($sql); $stmt->execute($params); $rows=$stmt->fetchAll() ?: [];
        foreach ($rows as &$row) {
            $rev=(float)$row['revenue']; $db=(float)$row['contribution_margin'];
            $row['contribution_margin_percent']=$rev!=0.0?$db/$rev*100:null;
        }
        unset($row);
        return $rows;
    }

    public static function totals(PDO $pdo, array $filters = []): array
    {
        [$where,$params]=self::buildWhere($filters);
        $stmt=$pdo->prepare('SELECT COUNT(*) AS booking_count,SUM(revenue) AS revenue,SUM(costs) AS costs,SUM(contribution_margin) AS contribution_margin,SUM(CASE WHEN customer_id IS NULL THEN 1 ELSE 0 END) AS unmatched_count,SUM(CASE WHEN quality_flags_json IS NOT NULL AND quality_flags_json<>"[]" THEN 1 ELSE 0 END) AS warning_count FROM revenue_facts rf WHERE '.$where);
        $stmt->execute($params); $row=$stmt->fetch() ?: [];
        $row=array_merge(['booking_count'=>0,'revenue'=>0,'costs'=>0,'contribution_margin'=>0,'unmatched_count'=>0,'warning_count'=>0],$row);
        $row['contribution_margin_percent']=(float)$row['revenue']!==0.0?(float)$row['contribution_margin']/(float)$row['revenue']*100:null;
        return $row;
    }

    public static function bookings(PDO $pdo, array $filters, int $limit, int $offset): array
    {
        [$where,$params]=self::buildWhere($filters);
        $sql='SELECT rf.*,c.name AS customer_name,ca.label AS address_label,ca.name AS address_name,rif.original_filename FROM revenue_facts rf LEFT JOIN customers c ON c.id=rf.customer_id LEFT JOIN customer_addresses ca ON ca.id=rf.customer_address_id LEFT JOIN revenue_import_files rif ON rif.id=rf.import_file_id WHERE '.$where.' ORDER BY rf.period_month DESC,rf.id DESC LIMIT '.max(1,$limit).' OFFSET '.max(0,$offset);
        $stmt=$pdo->prepare($sql); $stmt->execute($params); return $stmt->fetchAll() ?: [];
    }

    public static function bookingCount(PDO $pdo, array $filters): int
    {
        [$where,$params]=self::buildWhere($filters); $stmt=$pdo->prepare('SELECT COUNT(*) FROM revenue_facts rf WHERE '.$where); $stmt->execute($params); return (int)$stmt->fetchColumn();
    }

    public static function unmatchedGroups(PDO $pdo, string $source = '', int $limit = 500, ?array $tenantScope = null): array
    {
        $params=[]; $where='rf.customer_id IS NULL';
        if ($tenantScope !== null) { $where.=' AND '.$tenantScope['where']; $params+=$tenantScope['params']; }
        if ($source!=='') { $where.=' AND rf.source=:source'; $params[':source']=$source; }
        $groupKey = "CASE WHEN rf.source IN ('shippingnet','translogica') THEN UPPER(REPLACE(TRIM(rf.source_customer_number),' ','')) ELSE rf.external_address_id END";
        $stmt=$pdo->prepare('SELECT rf.source,MAX(rf.external_address_id) AS external_address_id,MAX(rf.source_customer_number) AS source_customer_number,MAX(rf.source_customer_name) AS source_customer_name,GROUP_CONCAT(DISTINCT NULLIF(rf.source_team,"") ORDER BY rf.source_team SEPARATOR ", ") AS teams,COUNT(*) AS booking_count,MIN(rf.period_month) AS first_period,MAX(rf.period_month) AS last_period,SUM(rf.revenue) AS revenue,SUM(rf.costs) AS costs,SUM(rf.contribution_margin) AS contribution_margin FROM revenue_facts rf WHERE '.$where.' GROUP BY rf.source,'.$groupKey.' ORDER BY revenue DESC LIMIT '.max(1,$limit));
        $stmt->execute($params); $rows=$stmt->fetchAll() ?: [];
        foreach($rows as &$row){$rev=(float)$row['revenue'];$db=(float)$row['contribution_margin'];$row['contribution_margin_percent']=$rev!=0.0?$db/$rev*100:null;} unset($row); return $rows;
    }

    private static function buildWhere(array $filters): array
    {
        $where=['1=1'];$params=[];
        // Tenant scope from App\Tenancy\TenantRevenueAccess (alias rf, unique placeholders).
        if (isset($filters['tenant_scope']) && is_array($filters['tenant_scope'])) {$where[]=$filters['tenant_scope']['where'];$params+=$filters['tenant_scope']['params'];}
        $weekly = (($filters['granularity'] ?? '') === 'week');
        if ($weekly) {
            $from = (string)($filters['from'] ?? '');
            $to = (string)($filters['to'] ?? '');
            if ($from !== '' && $to !== '') {
                $fromDate = new DateTimeImmutable($from);
                $toDate = new DateTimeImmutable($to);
                $params[':from_service'] = $from;
                $params[':to_service'] = $to;
                $params[':from_yearweek'] = (int)$fromDate->format('o') * 100 + (int)$fromDate->format('W');
                $params[':to_yearweek'] = (int)$toDate->format('o') * 100 + (int)$toDate->format('W');
                $where[] = '((rf.service_date IS NOT NULL AND rf.service_date>=:from_service AND rf.service_date<=:to_service) OR (rf.service_date IS NULL AND rf.calendar_week IS NOT NULL AND (YEAR(rf.period_month)*100+rf.calendar_week)>=:from_yearweek AND (YEAR(rf.period_month)*100+rf.calendar_week)<=:to_yearweek))';
            } else {
                $where[] = '(rf.service_date IS NOT NULL OR rf.calendar_week IS NOT NULL)';
            }
        } else {
            if (!empty($filters['from'])) {$where[]='rf.period_month>=:from';$params[':from']=$filters['from'];}
            if (!empty($filters['to'])) {$where[]='rf.period_month<=:to';$params[':to']=$filters['to'];}
        }
        $source=self::normalizeSource((string)($filters['source']??'')); if($source!==''){$where[]='rf.source=:source';$params[':source']=$source;}
        // Customer page tenant path (decision U1, 26.11.2026): one block per currency, never summed across currencies.
        if (isset($filters['currency_code']) && is_string($filters['currency_code']) && $filters['currency_code']!=='') {$where[]='rf.currency_code=:currency_code';$params[':currency_code']=$filters['currency_code'];}
        if (!empty($filters['customer_id'])) {$where[]='rf.customer_id=:customer_id';$params[':customer_id']=(int)$filters['customer_id'];}
        if (!empty($filters['customer_ids']) && is_array($filters['customer_ids'])) {
            $ids=array_values(array_filter(array_map('intval',$filters['customer_ids']),static fn($id)=>$id>0));
            if($ids){$ph=[];foreach($ids as $i=>$id){$key=':cid'.$i;$ph[]=$key;$params[$key]=$id;}$where[]='rf.customer_id IN ('.implode(',',$ph).')';}
        }
        if (isset($filters['customer_address_id']) && $filters['customer_address_id']!=='') {$where[]='COALESCE(rf.customer_address_id,0)=:address_id';$params[':address_id']=(int)$filters['customer_address_id'];}
        if (!empty($filters['team'])) {$where[]='rf.source_team=:team';$params[':team']=$filters['team'];}
        if (!empty($filters['dispatcher'])) {$where[]='rf.source_dispatcher=:dispatcher';$params[':dispatcher']=$filters['dispatcher'];}
        if (!empty($filters['external_address_id'])) {$where[]='rf.external_address_id=:external_address_id';$params[':external_address_id']=$filters['external_address_id'];}
        if (!empty($filters['import_file_id'])) {$where[]='rf.import_file_id=:import_file_id';$params[':import_file_id']=(int)$filters['import_file_id'];}
        if (!empty($filters['q'])) {
            $where[]='(rf.external_revenue_id LIKE :q_revenue OR rf.external_address_id LIKE :q_address OR rf.source_customer_number LIKE :q_number OR rf.source_customer_name LIKE :q_name OR rf.source_team LIKE :q_team OR rf.source_dispatcher LIKE :q_dispatcher)';
            $like='%'.$filters['q'].'%';
            $params[':q_revenue']=$like;$params[':q_address']=$like;$params[':q_number']=$like;$params[':q_name']=$like;$params[':q_team']=$like;$params[':q_dispatcher']=$like;
        }
        if (!empty($filters['unmatched'])) {$where[]='rf.customer_id IS NULL';}
        if (!empty($filters['warnings'])) {$where[]='rf.quality_flags_json IS NOT NULL AND rf.quality_flags_json<>"[]"';}
        return [implode(' AND ',$where),$params];
    }
}
