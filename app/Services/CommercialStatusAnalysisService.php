<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

/** Current outcomes of a date cohort; deliberately not a status-event report. */
final class CommercialStatusAnalysisService
{
    public static function configuration(string $kind): array
    {
        return match ($kind) {
            'offers' => ['title'=>'Angebotsauswertung', 'noun'=>'Angebote', 'dates'=>['offer_date'=>'Angebotsdatum']],
            'tenders' => ['title'=>'Ausschreibungsauswertung', 'noun'=>'Ausschreibungen', 'dates'=>['created_at'=>'Erstellungsdatum', 'submission_deadline'=>'Abgabefrist']],
            default => throw new InvalidArgumentException('Unbekannte Auswertung.'),
        };
    }

    public static function selection(string $kind, array $input): array
    {
        $config = self::configuration($kind);
        $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Vienna'));
        $from = $input['from'] ?? $today->format('Y-01-01');
        $to = $input['to'] ?? $today->format('Y-m-d');
        foreach ([$from, $to] as $value) {
            if (!is_string($value) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)) {
                throw new InvalidArgumentException('Bitte einen gültigen Zeitraum angeben.');
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value || $value > '9998-12-31') {
                throw new InvalidArgumentException('Bitte einen gültigen Zeitraum angeben.');
            }
        }
        if ($from > $to) { throw new InvalidArgumentException('„Von“ darf nicht nach „Bis“ liegen.'); }
        $basis = $input['date_basis'] ?? array_key_first($config['dates']);
        if (!is_string($basis) || !isset($config['dates'][$basis])) {
            throw new InvalidArgumentException('Ungültige Datumsgrundlage.');
        }
        $salesId = $input['sales_contact_id'] ?? '';
        if ((!is_string($salesId) && !is_int($salesId)) || ($salesId !== '' && (!ctype_digit((string)$salesId) || (int)$salesId < 1 || strlen((string)$salesId) > 10))) {
            throw new InvalidArgumentException('Bitte einen gültigen Kundenbetreuer auswählen.');
        }
        $category = $kind === 'tenders' ? ($input['category_code'] ?? '') : '';
        if ($category !== '_none') { TenderCategoryService::validate($category); }
        return ['category_code'=>$category ?? '', 'from'=>$from, 'to'=>$to, 'end'=>(new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d'), 'date_basis'=>$basis, 'sales_contact_id'=>$salesId === '' ? '' : (string)(int)$salesId];
    }

    /**
     * @param array{where:list<string>,params:array<string,mixed>,tenant:int,legacy_owner:bool,sales_ids:list<int>}|null $tenantScope
     *        Paket C-II-d d2 (decision D7, 25.11.2026): offers of the working tenant only (TenantOfferReportScope, alias o);
     *        sales contact filter from the tenant's customer relation (legacy owner: customer master data as before).
     */
    public static function report(PDO $pdo, string $kind, array $selection, ?array $tenantScope = null): array
    {
        // Validate again at the query boundary; table and column names only come from allowlists.
        $selection = self::selection($kind, $selection);
        $date = $selection['date_basis'];
        $statusColumn = $kind === 'offers' ? 'status' : 'status_code';
        $visible = $kind === 'offers' && \App\Core\DatabaseSchema::hasColumn($pdo, 'offers', 'hidden_at') ? 't.hidden_at IS NULL' : '1=1';
        $scopeParams = [];
        if ($selection['sales_contact_id'] !== '') {
            $salesId = (int)$selection['sales_contact_id'];
            $ids = $tenantScope !== null ? $tenantScope['sales_ids'] : array_map(static fn(array $row): int => (int)$row['id'], CustomerListService::salesOptions($pdo));
            if (!in_array($salesId, $ids, true)) { throw new InvalidArgumentException('Der gewählte Kundenbetreuer ist nicht verfügbar.'); }
            if ($tenantScope !== null && !$tenantScope['legacy_owner']) {
                $visible .= ' AND EXISTS (SELECT 1 FROM customer_tenant_relations analysis_r WHERE analysis_r.customer_id=t.customer_id AND analysis_r.tenant_id=:analysis_sales_tenant AND analysis_r.default_sales_contact_id=:analysis_sales_id)';
                $scopeParams[':analysis_sales_tenant'] = $tenantScope['tenant'];
            } else {
                $visible .= ' AND c.default_sales_contact_id=:analysis_sales_id';
            }
            $scopeParams[':analysis_sales_id'] = $salesId;
        }
        if ($kind === 'offers' && $tenantScope !== null) {
            // Same visibility as the tenant offer reports ("Angebote nach Typ"); one semi-join on the primary key.
            $visible .= ' AND t.id IN (SELECT o.id FROM offers o WHERE '.implode(' AND ', $tenantScope['where']).')';
            $scopeParams += $tenantScope['params'];
        }
        if ($kind === 'tenders' && $tenantScope !== null) {
            // Nutzerentscheidung 28.11.2026 (GM-5, 11.2): same visibility as the tenant tender list (alias t).
            $visible .= ' AND '.implode(' AND ', $tenantScope['where']);
            $scopeParams += $tenantScope['params'];
        }
        if ($kind === 'tenders' && $tenantScope === null && ($tenderContext = \App\Tenancy\TenantRequestContext::current()) !== null) {
            // 28.11.2026 (GM-5, alle Mandanten): Ausschreibungsauswertung und ihre Exporte zählen nur Ausschreibungen des
            // Arbeitsmandanten (vorher auch fremde Mandanten, sichtbar für den Bestandsmandanten).
            $visible .= ' AND t.tenant_id=:analysis_tender_tenant';
            $scopeParams[':analysis_tender_tenant'] = (int)$tenderContext['tenant'];
        }
        if ($kind === 'tenders' && $selection['category_code'] !== '') {
            $categoryFilter = TenderCategoryService::filter($selection['category_code']);
            $visible .= ' AND '.$categoryFilter['sql'];
            $scopeParams += $categoryFilter['params'];
        }
        $categorySelect = $kind === 'tenders' ? ',t.category_code,c.zip AS customer_zip,c.city AS customer_city' : '';
        $categoryGroup = $kind === 'tenders' ? ',t.category_code,c.zip,c.city' : '';
        $labels = self::labels($pdo, $kind);
        $statement = $pdo->prepare("SELECT t.customer_id, c.name AS customer_name, SUBSTR(t.$date,1,7) AS month, t.$statusColumn AS status, COUNT(*) AS amount $categorySelect
            FROM $kind t LEFT JOIN customers c ON c.id=t.customer_id
            WHERE $visible AND t.$date >= :start AND t.$date < :end
            GROUP BY t.customer_id,c.name,SUBSTR(t.$date,1,7),t.$statusColumn $categoryGroup");
        $statement->execute([':start'=>$selection['from'], ':end'=>$selection['end']] + $scopeParams);
        $result = ['total'=>0, 'counts'=>array_fill_keys(array_keys($labels), 0), 'customers'=>[], 'months'=>[]];
        $result['categories'] = [];
        if ($kind === 'tenders') {
            foreach (TenderCategoryService::labels() + ['_none'=>'Ohne Kategorie'] as $key=>$label) {
                $result['categories'][$key] = ['label'=>$label, 'total'=>0, 'counts'=>[]];
            }
        }
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            $raw = trim((string)$row['status']);
            $key = $kind === 'offers' ? OfferStatusService::key($raw) : TenderCatalogService::statusKey($raw);
            $key = $key ?: '_unknown';
            $labels[$key] ??= $raw !== '' ? $raw : 'Ohne Status';
            $count = (int)$row['amount'];
            $result['total'] += $count;
            $result['counts'][$key] = ($result['counts'][$key] ?? 0) + $count;
            $customer = (int)$row['customer_id'];
            $result['customers'][$customer] ??= ['id'=>$customer, 'label'=>trim((string)$row['customer_name']) ?: ($customer > 0 ? 'Kunde #'.$customer : 'Ohne Kunde'), 'total'=>0, 'counts'=>[]];
            if ($kind === 'tenders') {
                $category = isset(TenderCategoryService::labels()[$row['category_code'] ?? '']) ? $row['category_code'] : '_none';
                $result['categories'][$category]['total'] += $count;
                $result['categories'][$category]['counts'][$key] = ($result['categories'][$category]['counts'][$key] ?? 0) + $count;
                $result['customers'][$customer]['zip'] = (string)($row['customer_zip'] ?? '');
                $result['customers'][$customer]['city'] = (string)($row['customer_city'] ?? '');
                $result['customers'][$customer]['categories'][$category] = ($result['customers'][$customer]['categories'][$category] ?? 0) + $count;
            }
            $month = (string)$row['month'];
            $result['months'][$month] ??= ['label'=>substr($month,5,2).'.'.substr($month,0,4), 'total'=>0, 'counts'=>[]];
            foreach (['customers'=>$customer, 'months'=>$month] as $group=>$id) {
                $result[$group][$id]['total'] += $count;
                $result[$group][$id]['counts'][$key] = ($result[$group][$id]['counts'][$key] ?? 0) + $count;
            }
        }
        ksort($result['months']);
        uasort($result['customers'], static fn(array $a,array $b): int => strnatcasecmp($a['label'], $b['label']));
        $missing = $pdo->prepare("SELECT COUNT(*) FROM $kind t LEFT JOIN customers c ON c.id=t.customer_id WHERE $visible AND (t.$date IS NULL OR t.$date < '1000-01-01')");
        $missing->execute($scopeParams);
        $result['missing_date'] = (int)$missing->fetchColumn();
        $result['labels'] = $labels;
        return $result;
    }

    private static function labels(PDO $pdo, string $kind): array
    {
        $labels = [];
        if ($kind === 'offers') {
            foreach (OfferStatusService::defaults() as $status) { $labels[$status[0]] = $status[1]; }
            $labels['calculation'] = 'Kalkulation';
            $table = 'offer_statuses'; $key = 'status_key'; $label = 'label';
        } else {
            foreach (TenderCatalogService::statusDefaults() as $code=>$status) { $labels[$code] = $status['name']; }
            $table = 'tender_statuses'; $key = 'code'; $label = 'name';
        }
        // Include inactive statuses so historical records remain legible. No schema writes on reporting requests.
        if (\App\Core\DatabaseSchema::cachedTableExists($pdo, $table)) {
            foreach ($pdo->query("SELECT $key AS code,$label AS label FROM $table ORDER BY sort_order,$label")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $code = $kind === 'offers' ? OfferStatusService::key((string)$row['code']) : TenderCatalogService::statusKey((string)$row['code']);
                if ($code !== '' && trim((string)$row['label']) !== '') { $labels[$code] = $code === 'review' ? 'In Prüfung' : (string)$row['label']; }
            }
        }
        return $labels;
    }
}
