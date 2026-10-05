<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Services\{PaginationService,TenderCatalogService,TenderCategoryService,TenderSignalFilterService};
use DomainException;
use InvalidArgumentException;
use PDO;

/** Data adapter for the existing tender cockpit; every query retains tenant authority. */
final class TenantTenderList
{
    public function __construct(private PDO $pdo) {}

    public function page(int $actor, int $tenant, array $input, bool $salesPotential = false): array
    {
        if (!(new TenantTenderWorkspace($this->pdo))->allowed($actor, $tenant)) {
            throw new DomainException('Kein Leserecht für Ausschreibungen.');
        }
        foreach (['q','status','category_code','signal','sort','customer_id','page','per_page'] as $key) {
            if (isset($input[$key]) && !is_string($input[$key]) && !is_int($input[$key])) {
                throw new InvalidArgumentException('Ungültiger Listenfilter.');
            }
        }
        $query = trim((string)($input['q'] ?? ''));
        if (mb_strlen($query) > 120) { throw new InvalidArgumentException('Suchtext zu lang.'); }
        $customerId = filter_var($input['customer_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
        if ($customerId === false) { throw new InvalidArgumentException('Ungültiges Unternehmen.'); }
        $statuses = TenderCatalogService::statuses(false);
        $status = trim((string)($input['status'] ?? ''));
        if ($status !== '' && $status !== '_all' && !isset($statuses[$status])) { $status = ''; }
        $categoryFilter = TenderCategoryService::filter($input['category_code'] ?? '');
        $signalFilter = TenderSignalFilterService::filter($input['signal'] ?? '');
        $category = $categoryFilter['value'];
        $signal = $signalFilter['value'];
        if ($signal === 'grey' && $status === '') { $status = '_all'; }
        $sortOptions = [
            'created_desc'=>'Erstellt – neueste zuerst', 'created_asc'=>'Erstellt – älteste zuerst',
            'deadline_asc'=>'Frist – früheste zuerst', 'deadline_desc'=>'Frist – späteste zuerst',
            'customer_asc'=>'Kunde – A bis Z', 'title_asc'=>'Titel – A bis Z',
        ];
        $sort = (string)($input['sort'] ?? 'created_desc');
        if (!isset($sortOptions[$sort])) { $sort = 'created_desc'; }
        $orderBy = match ($sort) {
            'created_asc'=>'t.created_at ASC,t.id ASC',
            'deadline_asc'=>'CASE WHEN t.submission_deadline IS NULL THEN 1 ELSE 0 END,t.submission_deadline ASC,t.created_at DESC,t.id DESC',
            'deadline_desc'=>'CASE WHEN t.submission_deadline IS NULL THEN 1 ELSE 0 END,t.submission_deadline DESC,t.created_at DESC,t.id DESC',
            'customer_asc'=>'c.name ASC,t.created_at DESC,t.id DESC',
            'title_asc'=>'t.title ASC,t.created_at DESC,t.id DESC',
            default=>'t.created_at DESC,t.id DESC',
        };
        $scope = TenantScopeReadFilter::forUser($actor, $tenant, 'tenders');
        $where = ['t.tenant_id=:tenant', $scope['where'], TenantTenderTrash::activeSql($this->pdo)];
        $params = [':tenant'=>$tenant] + $scope['params'];
        if ($query !== '') {
            $numberMatch = preg_match('/^#?\s*([0-9]{1,20})$/D', $query, $number) === 1;
            $numberSql = $numberMatch ? ' OR t.id=:q_tender_id' : '';
            if ($numberMatch) { $params[':q_tender_id'] = $number[1]; }
            $where[] = "(t.title LIKE :q_title ESCAPE '!' OR c.name LIKE :q_customer ESCAPE '!' OR c.main_customer_number LIKE :q_number ESCAPE '!'$numberSql)";
            $term = '%'.strtr($query, ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $params += [':q_title'=>$term, ':q_customer'=>$term, ':q_number'=>$term];
        }
        if ($status !== '' && $status !== '_all') {
            $where[] = 't.status_code=:status'; $params[':status'] = $status;
        } elseif ($status !== '_all') {
            $where[] = 't.status_code<>:hidden_won_status'; $params[':hidden_won_status'] = 'won';
        }
        if ($customerId > 0) { $where[] = 't.customer_id=:customer'; $params[':customer'] = $customerId; }
        foreach ([$categoryFilter, $signalFilter] as $filter) {
            if ($filter['sql'] !== '') { $where[] = $filter['sql']; $params += $filter['params']; }
        }
        $from = ' FROM tenders t JOIN customers c ON c.id=t.customer_id';
        $whereSql = ' WHERE '.implode(' AND ', $where);
        $count = $this->pdo->prepare('SELECT COUNT(*)'.$from.$whereSql);
        $count->execute($params);
        $total = (int)$count->fetchColumn();
        $pagination = PaginationService::state($input, $total);
        // Explicit projection: never read portal passwords, credentials or message contents.
        $fields = 't.id,t.title,t.status_code,t.category_code,t.created_at,t.submission_deadline,c.name AS customer_name,
            u.name AS owner_name,pc.name AS processor_name,sc.name AS sales_name,
            (SELECT COUNT(DISTINCT CASE WHEN d.document_group="request" THEN CONCAT("request|",LOWER(TRIM(d.original_name)),"|",d.size_bytes,"|",COALESCE(d.created_at,"")) ELSE CONCAT("document|",d.id) END) FROM tender_documents d WHERE d.tender_id=t.id) AS doc_count,
            (SELECT COUNT(*) FROM tender_price_requests r WHERE r.tender_id=t.id) AS request_count,
            (SELECT COUNT(*) FROM tender_price_requests r WHERE r.tender_id=t.id AND r.status_code NOT IN ("accepted","declined","done","not_usable")) AS open_request_count';
        if ($salesPotential) { $fields .= ',t.expected_revenue,t.expected_revenue_period,t.closing_probability'; }
        $list = $this->pdo->prepare('SELECT '.$fields.$from.'
            LEFT JOIN users u ON u.id=t.owner_user_id
            LEFT JOIN wenzel_contacts pc ON pc.id=t.processor_contact_id
            LEFT JOIN wenzel_contacts sc ON sc.id=t.sales_contact_id'
            .$whereSql.' ORDER BY '.$orderBy.' LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $list->execute($params);
        $rows = $list->fetchAll(PDO::FETCH_ASSOC);
        return compact('rows','query','status','category','signal','sort','sortOptions','statuses','customerId','total','pagination');
    }
}
