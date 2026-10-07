<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\{LeadReadFilter, OfferReadMode};
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

final class LeadStatisticsService
{
    public function __construct(private PDO $pdo) {}

    public static function period(array $query, ?DateTimeImmutable $today = null): array
    {
        $timezone = new DateTimeZone('Europe/Vienna');
        $today = ($today ?? new DateTimeImmutable('now', $timezone))->setTimezone($timezone);
        $dates = [];
        foreach (['from'=>$today->format('Y-m-01'), 'to'=>$today->format('Y-m-d')] as $key=>$default) {
            $raw = $query[$key] ?? $default;
            $date = is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $raw)
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $raw, $timezone) : false;
            if (!$date || $date->format('Y-m-d') !== $raw || $raw < '1000-01-01' || $raw > '9999-12-30') {
                throw new InvalidArgumentException('Bitte ein gültiges Von- und Bis-Datum angeben.');
            }
            $dates[$key] = $date;
        }
        if ($dates['from'] > $dates['to']) {
            throw new InvalidArgumentException('Das Bis-Datum darf nicht vor dem Von-Datum liegen.');
        }
        return ['from'=>$dates['from']->format('Y-m-d'), 'to'=>$dates['to']->format('Y-m-d'),
            'start'=>$dates['from']->format('Y-m-d H:i:s'),
            'end'=>$dates['to']->modify('+1 day')->format('Y-m-d H:i:s')];
    }

    /** One database aggregate over the complete readable set; no list pagination or history joins. */
    public function report(array $query, ?array $context = null): array
    {
        $period = self::period($query);
        $scope = $this->scope($context);
        $type = self::typeExpression();
        $sql = 'SELECT counts.*,u.name,'.PersonNameQueryService::columns($this->pdo, 'users', 'u').
            ' FROM (SELECT COALESCE(l.responsible_user_id,0) AS employee_id,'.$type.' AS type_code,COUNT(*) AS lead_count
             FROM leads l JOIN customers c ON c.id=l.customer_id
             WHERE ('.$scope['where'].') AND COALESCE(l.start_at,l.created_at)>=:report_from
               AND COALESCE(l.start_at,l.created_at)<:report_until
             GROUP BY COALESCE(l.responsible_user_id,0),'.$type.') counts
             LEFT JOIN users u ON u.id=counts.employee_id';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($scope['params'] + [':report_from'=>$period['start'], ':report_until'=>$period['end']]);
        $types = array_fill_keys(array_keys(LeadCatalogService::types(true)), 0);
        $employees = [];
        $total = 0;
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)$row['employee_id'];
            $code = (string)$row['type_code'];
            $count = (int)$row['lead_count'];
            $employees[$id] ??= ['id'=>$id, 'name'=>$id === 0 ? 'Nicht zugewiesen' : (PersonNameService::admin($row) ?: 'Mitarbeiter #'.$id), 'total'=>0, 'types'=>[]];
            $employees[$id]['total'] += $count;
            $employees[$id]['types'][$code] = $count;
            $types[$code] = ($types[$code] ?? 0) + $count;
            $total += $count;
        }
        uasort($employees, static fn(array $a, array $b): int => $b['total'] <=> $a['total'] ?: strnatcasecmp($a['name'], $b['name']) ?: $a['id'] <=> $b['id']);
        foreach ($employees as &$employee) {
            $employee['types'] = array_replace(array_intersect_key($types, $employee['types']), $employee['types']);
        }
        unset($employee);
        return ['period'=>$period, 'total'=>$total, 'types'=>$types, 'employees'=>array_values($employees)];
    }
    /** Same date, visibility and type predicates as the matrix; one row per company. */
    public function companies(array $query, ?array $context = null): array
    {
        $period = self::period($query);
        $employee = null;
        if (array_key_exists('employee', $query)) {
            $value = $query['employee'];
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^(0|[1-9][0-9]*)$/D', (string)$value)
                || filter_var($value, FILTER_VALIDATE_INT) === false) {
                throw new InvalidArgumentException('Ungültiger Mitarbeiterfilter.');
            }
            $employee = (int)$value;
        }
        $type = $query['type'] ?? null;
        if ($type !== null && (!is_string($type) || $type === '' || mb_strlen($type) > 120 || str_contains($type, "\0"))) {
            throw new InvalidArgumentException('Ungültige Lead-Art.');
        }
        $scope = $this->scope($context);
        $where = '('.$scope['where'].') AND COALESCE(l.start_at,l.created_at)>=:report_from AND COALESCE(l.start_at,l.created_at)<:report_until';
        $params = $scope['params'] + [':report_from'=>$period['start'], ':report_until'=>$period['end']];
        if ($employee !== null) {
            $where .= ' AND COALESCE(l.responsible_user_id,0)=:report_employee';
            $params[':report_employee'] = $employee;
        }
        $employeeWhere = $where;
        if ($type !== null) {
            $where .= ' AND '.self::typeExpression().'=:report_type';
            $params[':report_type'] = $type;
        }
        $statement = $this->pdo->prepare('SELECT counts.*,c.name AS customer_name,c.main_customer_number,u.name,'.PersonNameQueryService::columns($this->pdo, 'users', 'u').'
            FROM (SELECT l.customer_id,COUNT(*) AS lead_count,MAX(COALESCE(l.start_at,l.created_at)) AS last_at
                  FROM leads l JOIN customers c ON c.id=l.customer_id WHERE '.$where.' GROUP BY l.customer_id) counts
            JOIN customers c ON c.id=counts.customer_id
            LEFT JOIN users u ON u.id=:label_employee
            ORDER BY c.name,counts.customer_id');
        foreach ($params + [':label_employee'=>$employee ?? 0] as $key=>$value) {
            $statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->execute();
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $employeeLabel = $employee === null ? 'Alle Mitarbeiter' : ($employee === 0 ? 'Nicht zugewiesen' : 'Mitarbeiter #'.$employee);
        if ($employee > 0 && $rows) $employeeLabel = PersonNameService::admin($rows[0]) ?: $employeeLabel;
        if ($employee > 0 && !$rows) {
            // A zero cell may still name its employee, but only through other readable leads in this period.
            $labelStatement = $this->pdo->prepare('SELECT u.name,'.PersonNameQueryService::columns($this->pdo, 'users', 'u').' FROM leads l JOIN customers c ON c.id=l.customer_id LEFT JOIN users u ON u.id=l.responsible_user_id WHERE '.$employeeWhere.' LIMIT 1');
            foreach (array_diff_key($params, [':report_type'=>true]) as $key=>$value) {
                $labelStatement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $labelStatement->execute();
            $labelRow = $labelStatement->fetch(PDO::FETCH_ASSOC);
            if ($labelRow) $employeeLabel = PersonNameService::admin($labelRow) ?: $employeeLabel;
        }
        foreach ($rows as &$row) {
            $row['customer_id'] = (int)$row['customer_id'];
            $row['lead_count'] = (int)$row['lead_count'];
            unset($row['name'], $row['first_name'], $row['last_name']);
        }
        unset($row);
        return ['period'=>$period, 'employee'=>$employee, 'employee_label'=>$employeeLabel, 'type'=>$type,
            'rows'=>$rows, 'company_count'=>count($rows), 'total'=>array_sum(array_column($rows, 'lead_count'))];
    }

    private function scope(?array $context): array
    {
        if (\App\Tenancy\LeadTenantMode::enabled()) {
            if (!$context) throw new \RuntimeException('Lead-Mandantenbezug fehlt.',403);
            return (new \App\Tenancy\LeadRecordAccess($this->pdo,(int)$context['actor'],(int)$context['tenant']))->filter();
        }
        if (OfferReadMode::enabled()) {
            if (!$context || (int)($context['actor'] ?? 0) < 1 || (int)($context['tenant'] ?? 0) < 1) {
                throw new \DomainException('Mandantenkontext fehlt.');
            }
            return LeadReadFilter::forUser((int)$context['actor'], (int)$context['tenant']);
        }
        return ['where'=>DatabaseSchema::hasColumn($this->pdo, 'leads', 'deleted_at') ? 'l.deleted_at IS NULL' : '1=1', 'params'=>[]];
    }

    private static function typeExpression(): string
    {
        return "CASE WHEN l.source='offer_mail' THEN 'offer_sent' ELSE COALESCE(NULLIF(l.lead_type_code,''),'unknown') END";
    }

}
