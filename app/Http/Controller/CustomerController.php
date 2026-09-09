<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\RevenueService;
use App\Services\CustomerFormService;
use App\Services\CustomerShowService;
use App\Services\CustomerTagService;
use App\Services\CustomerActionService;
use App\Services\CustomerLookupService;
use App\Services\CustomerLogoService;
use App\Services\CustomerOfferAnalysisService;
use App\Services\LoadSecuringService;
use App\Services\UserPreferenceService;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class CustomerController extends AbstractController
{
    public function show(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        $pdo = Database::pdo();
        $id = (int)($_GET['id'] ?? 0);
        $permissions = [];
        foreach (['customers.edit', 'newsletters.manage', 'tenders.view', 'revenue.view'] as $permission) { $permissions[$permission] = Auth::can($permission); }
        try { $data = (new CustomerShowService())->pageData($pdo, $id, $_GET, $_SESSION, $permissions, \App\Services\SalesAssignmentPolicy::canManage()); }
        catch (\RuntimeException $error) { if ($error->getCode() === 404) { http_response_code(404); return $error->getMessage(); } throw $error; }
        // Routen vor der Darstellung über die Kunden-ID laden.
        ob_start();
        try { \App\Views\RouteDistanceRenderer::customerSection(\App\Services\RouteDistanceService::routesForCustomer($pdo, $id, 100), $id, Auth::can('customers.edit')); $data['customerRoutesHtml'] = (string)ob_get_clean(); }
        catch (\Throwable $error) { ob_end_clean(); throw $error; }
        $c = $data['c'];
        if (!empty($c['customer_logo_path'])) {
            $GLOBALS['wenzel_page_header_aside_html'] = '<div class="w-page-header-logo"><img src="'.\e(\customer_logo_url((int)$c['id'])).'" alt="'.\e((string)($c['name'] ?? 'Firmenlogo')).'"></div>';
        }
        return $this->render('customers/show', $data);
    }

    public function offerAnalysis(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');
        Auth::requirePermission('offers.analytics');

        return (new CustomerOfferAnalysisService())->handle();
    }

    public function edit(): string
    {
        \require_login();
        Auth::requirePermission('customers.edit');

        return $this->form();
    }

    public function create(): string
    {
        \require_login();
        Auth::requirePermission('customers.edit');

        return $this->form();
    }

    private function form(): string
    {
        $method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'POST') { \csrf_check(); }
        $pdo = Database::pdo();
        try {
            $result = (new CustomerFormService())->process($pdo, (int)($_GET['id'] ?? 0), $_GET, $_POST, $_FILES, $_SESSION, $method, \current_user_id(), \App\Services\SalesAssignmentPolicy::canManage(), Auth::can('newsletters.manage'), $_SERVER);
        } catch (\RuntimeException $error) {
            if ($error->getCode() === 403) { http_response_code(403); return $error->getMessage(); }
            throw $error;
        }
        if (isset($result['redirect'])) { $this->redirect($result['redirect']); }
        $data = $result['data'];
        $customer = $data['customer'];
        $data['countrySelectHtml'] = \App\Views\CountrySelectRenderer::select(\App\Services\CountryCatalogService::options($pdo), 'country_code', (string)($customer['country_code'] ?? 'AT'), true);
        $data['regionSelectHtml'] = \App\Views\CountryRegionRenderer::select(\App\Services\CountryRegionService::options($pdo), 'region_id', (string)($customer['country_code'] ?? 'AT'), (int)($customer['region_id'] ?? 0));
        return $this->render('customers/form', $data);
    }

    public function checkVat(): void
    {
        \App\Auth\Auth::requireLogin();
        \App\Auth\Auth::requirePermission('customers.edit');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { \App\Http\VatJsonResponse::send(['ok'=>false, 'valid'=>false, 'message'=>'Ungültige Anfrage.']); }
        \csrf_check();
        \App\Http\VatJsonResponse::send(\App\Services\CustomerVatCheckService::check(\App\Core\Database::pdo(), $_POST, \current_user_id()));
    }

    public function saveDefaultOfferContacts(): void
    {
        \require_login(); Auth::requirePermission('customers.edit'); \csrf_check();
        $id=(int)($_POST['customer_id']??0);
        try {
            \App\Services\CustomerOfferContactService::save(Database::pdo(),$id,$_POST,\App\Services\SalesAssignmentPolicy::canManage(),\current_user_id());
        } catch (\Throwable $error) {
            error_log('Customer offer contacts save failed: '.$error->getMessage());
            $_SESSION['customer_offer_contacts_error']='Die Zuständigkeit konnte nicht gespeichert werden. Bitte die aktiven Ansprechpartner prüfen.';
            $this->redirect('/admin/customers/show?id='.$id.'#customer-offer-contact-defaults');
        }
        $this->redirect('/admin/customers/show?id='.$id.'&saved=1#customer-offer-contact-defaults');
    }

    public function generateRequestAccess(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); csrf_check();
    $customerId=(int)($_POST['customer_id'] ?? 0);
    try {
        \App\Services\CustomerAccessConfigurationService::generate(Database::pdo(), $customerId, $_POST, \current_user_id());
        redirect('/admin/customers/edit?id='.$customerId.'&access_generated=1#customer-request-access');
    } catch (\Throwable $e) {
        if ($e->getCode() === 404) { http_response_code(404); exit('Kunde nicht gefunden.'); }
        $ref='REQUEST-ACCESS-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)),0,8);
        error_log($ref.' generate failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
        redirect('/admin/customers/edit?id='.$customerId.'&access_error=generate&ref='.rawurlencode($ref).'#customer-request-access');
    }
    }

    public function updateRequestAccess(): void
    {
    require_login(); Auth::requirePermission('customers.edit'); csrf_check();
    $customerId=(int)($_POST['customer_id'] ?? 0);
    try {
        \App\Services\CustomerAccessConfigurationService::update(Database::pdo(), $customerId, $_POST, \current_user_id());
        redirect('/admin/customers/edit?id='.$customerId.'&access_saved=1#customer-request-access');
    } catch (\Throwable $e) {
        if ($e->getCode() === 404) { http_response_code(404); exit('Kunde nicht gefunden.'); }
        $ref='REQUEST-ACCESS-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)),0,8);
        error_log($ref.' update failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
        redirect('/admin/customers/edit?id='.$customerId.'&access_error=update&ref='.rawurlencode($ref).'#customer-request-access');
    }
    }

    public function generatePriceList(): void
    {
        (new CustomerActionService())->generatePriceList();
    }

    public function activatePriceList(): void
    {
        (new CustomerActionService())->activatePriceList();
    }

    public function configureFormPriceList(): void
    {
        (new CustomerActionService())->configureFormPriceList();
    }

    public function openByPhone(): string
    {
        return (new CustomerLookupService())->openByPhone();
    }

    public function search(): string
    {
        return (new CustomerLookupService())->search();
    }

    public function logo(): never
    {
        (new CustomerLogoService())->stream();
    }

    public function loadSecuringImage(): never
    {
        \require_login();
        $image = LoadSecuringService::image(Database::pdo(), (int)($_GET['id'] ?? 0));
        if (!$image) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: '.(string)$image['mime_type']);
        header('Content-Length: '.(string)filesize((string)$image['absolute_path']));
        header('Content-Disposition: inline; filename="'.rawurlencode((string)$image['original_name']).'"');
        readfile((string)$image['absolute_path']);
        exit;
    }

    public function index(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();

        $q = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $tagIds = array_values(array_unique(array_filter(array_map('intval', (array)($_GET['tag_ids'] ?? [])), static fn (int $id): bool => $id > 0)));
        $legacyTagId = max(0, (int)($_GET['tag_id'] ?? 0));
        if ($legacyTagId > 0 && !in_array($legacyTagId, $tagIds, true)) { $tagIds[] = $legacyTagId; }
        $customerTagsReady = \db_table_exists($pdo, 'customer_tags') && \db_table_exists($pdo, 'customer_tag_assignments');
        $customerTags = $customerTagsReady ? (new CustomerTagService($pdo))->all() : [];
        $revenueOnly = UserPreferenceService::boolean($pdo, (int)(\current_user_id() ?? 0), UserPreferenceService::CUSTOMER_REVENUE_ONLY);
        if (array_key_exists('revenue_only', $_GET)) {
            $requestedRevenueOnly = $_GET['revenue_only'];
            if (is_array($requestedRevenueOnly)) {
                $requestedRevenueOnly = end($requestedRevenueOnly);
            }
            $revenueOnly = trim((string)$requestedRevenueOnly) !== '0';
        }
        $revenueFilterAvailable = Auth::can('revenue.view') && RevenueService::isReady($pdo);
        $revenueFilterActive = $revenueOnly && $revenueFilterAvailable;
        $customerAlphabet = array_merge(range('A', 'Z'), ['Ä', 'Ö', 'Ü']);
        $initial = mb_strtoupper(trim((string)($_GET['initial'] ?? '')), 'UTF-8');
        if ($initial !== '#' && !in_array($initial, $customerAlphabet, true)) { $initial = ''; }
        $sort = trim((string)($_GET['sort'] ?? 'name'));
        $direction = strtolower(trim((string)($_GET['direction'] ?? 'asc'))) === 'desc' ? 'desc' : 'asc';
        $sortMap = [
            'name' => 'c.name',
            'system_numbers' => 'system_numbers',
            'city' => 'c.city',
            'status' => 'c.status',
        ];
        if (!isset($sortMap[$sort])) { $sort = 'name'; }

        $from = ' FROM customers c'
            .' LEFT JOIN customer_system_numbers csn ON csn.customer_id=c.id AND csn.system_code="TL"'
            .' LEFT JOIN customer_external_ids cei ON cei.customer_id=c.id AND cei.source="shippingnet" AND cei.is_active=1'
            .($customerTagsReady ? ' LEFT JOIN customer_tag_assignments cta ON cta.customer_id=c.id LEFT JOIN customer_tags ct ON ct.id=cta.tag_id' : '');
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(c.name LIKE :q_name OR c.main_customer_number LIKE :q_main OR c.uid_number LIKE :q_uid OR c.city LIKE :q_city OR csn.customer_number LIKE :q_system OR cei.source_customer_number LIKE :q_sn_customer OR cei.external_address_id LIKE :q_sn_address'.($customerTagsReady ? ' OR ct.name LIKE :q_tag' : '').')';
            $like = '%'.$q.'%';
            foreach ([':q_name',':q_main',':q_uid',':q_city',':q_system',':q_sn_customer',':q_sn_address'] as $parameter) { $params[$parameter] = $like; }
            if ($customerTagsReady) { $params[':q_tag'] = $like; }
        }
        if ($status !== '') { $where[] = 'c.status=:status'; $params[':status'] = $status; }
        if ($customerTagsReady && $tagIds !== []) {
            $tagPlaceholders = [];
            foreach ($tagIds as $tagIndex => $selectedTagId) {
                $placeholder = ':tag_filter_'.$tagIndex;
                $tagPlaceholders[] = $placeholder;
                $params[$placeholder] = $selectedTagId;
            }
            $where[] = '(SELECT COUNT(DISTINCT ctf.tag_id) FROM customer_tag_assignments ctf WHERE ctf.customer_id=c.id AND ctf.tag_id IN ('.implode(',', $tagPlaceholders).'))='.(int)count($tagIds);
        }
        if ($revenueFilterActive) {
            $where[] = 'ABS(COALESCE((SELECT SUM(rf_revenue.revenue) FROM revenue_facts rf_revenue WHERE rf_revenue.customer_id=c.id AND rf_revenue.source IN ("shippingnet","translogica")),0)) > 0.0001';
        }
        if ($initial !== '') {
            if ($initial === '#') {
                $alphabetHex = implode(',', array_map(static fn(string $letter): string => "HEX('".$letter."')", $customerAlphabet));
                $where[] = 'HEX(UPPER(LEFT(TRIM(c.name),1))) NOT IN ('.$alphabetHex.')';
            } else {
                $where[] = 'HEX(UPPER(LEFT(TRIM(c.name),1)))=HEX(:initial)';
                $params[':initial'] = $initial;
            }
        }
        $whereSql = $where ? ' WHERE '.implode(' AND ', $where) : '';
        $countStmt = $pdo->prepare('SELECT COUNT(DISTINCT c.id)'.$from.$whereSql);
        $countStmt->execute($params);
        $customerTotal = (int)($countStmt->fetchColumn() ?: 0);
        $customerPerPageOptions = [100, 250, 500];
        $customerPerPage = (int)($_GET['per_page'] ?? 100);
        if (!in_array($customerPerPage, $customerPerPageOptions, true)) { $customerPerPage = 100; }
        $customerPageCount = max(1, (int)ceil(max(0, $customerTotal) / $customerPerPage));
        $customerPage = min(max(1, (int)($_GET['page'] ?? 1)), $customerPageCount);
        $pagination = [
            'total' => $customerTotal,
            'per_page' => $customerPerPage,
            'page' => $customerPage,
            'pages' => $customerPageCount,
            'offset' => ($customerPage - 1) * $customerPerPage,
            'allowed' => $customerPerPageOptions,
        ];

        $sql = 'SELECT c.*, CONCAT_WS(" | ",'
            .'NULLIF(GROUP_CONCAT(DISTINCT CASE WHEN cei.source_customer_number IS NOT NULL AND TRIM(cei.source_customer_number)<>"" THEN CONCAT("SN:",cei.source_customer_number) END ORDER BY cei.source_customer_number SEPARATOR " | "),""),'
            .'NULLIF(GROUP_CONCAT(DISTINCT CASE WHEN csn.system_code="TL" AND TRIM(csn.customer_number)<>"" THEN CONCAT("TL:",csn.customer_number) END ORDER BY csn.customer_number SEPARATOR " | "),"")) AS system_numbers'
            .($customerTagsReady ? ',GROUP_CONCAT(DISTINCT CONCAT(ct.id,"::",REPLACE(ct.name,"|"," "),"::",ct.color) ORDER BY ct.sort_order,ct.name SEPARATOR "|") AS customer_tag_data' : ',NULL AS customer_tag_data')
            .$from.$whereSql
            .' GROUP BY c.id ORDER BY '.$sortMap[$sort].' '.strtoupper($direction).',c.name ASC'
            .' LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset'];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $customerRevenueYear = (int)(new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna')))->format('Y');
        $customerRevenueOverview = $this->revenueOverview($pdo, $customers, $customerRevenueYear, $revenueFilterAvailable);

        return $this->render('customers/index', [
            'canViewCreationLog' => \current_user_is_superadmin(),
            'q' => $q,
            'status' => $status,
            'tagIds' => $tagIds,
            'customerTags' => $customerTags,
            'customerTagsReady' => $customerTagsReady,
            'revenueOnly' => $revenueOnly,
            'revenueFilterAvailable' => $revenueFilterAvailable,
            'initial' => $initial,
            'sort' => $sort,
            'direction' => $direction,
            'pagination' => $pagination,
            'customerAlphabet' => $customerAlphabet,
            'customerRevenueOverviewVisible' => $revenueFilterAvailable,
            'customerRevenueYearShort' => substr((string)$customerRevenueYear, -2),
            'customerRevenueYear' => $customerRevenueYear,
            'customerRevenueOverview' => $customerRevenueOverview,
            'customers' => $customers,
        ]);
    }

    /** @param array<int,array<string,mixed>> $customers @return array<int,array{current_year:float,total:float}> */
    private function revenueOverview(PDO $pdo, array $customers, int $year, bool $visible): array
    {
        if (!$visible || !$customers) { return []; }
        $customerIds = array_values(array_unique(array_filter(array_map(static fn(array $customer): int => (int)($customer['id'] ?? 0), $customers))));
        if (!$customerIds) { return []; }
        $cacheKey = 'customer_revenue_overview_v1';
        $now = time();
        if (!isset($_SESSION[$cacheKey]) || !is_array($_SESSION[$cacheKey])) { $_SESSION[$cacheKey] = []; }
        $cache = &$_SESSION[$cacheKey];
        $overview = [];
        $missing = [];
        foreach ($customerIds as $customerId) {
            $entry = $cache[$year.':'.$customerId] ?? null;
            if (is_array($entry) && ($now - (int)($entry['cached_at'] ?? 0)) < 300) {
                $overview[$customerId] = ['current_year'=>(float)($entry['current_year'] ?? 0), 'total'=>(float)($entry['total'] ?? 0)];
            } else { $missing[] = $customerId; }
        }
        if ($missing) {
            $placeholders = implode(',', array_fill(0, count($missing), '?'));
            $stmt = $pdo->prepare('SELECT customer_id,COALESCE(SUM(CASE WHEN period_month>=? AND period_month<? THEN revenue ELSE 0 END),0) AS revenue_current_year,COALESCE(SUM(revenue),0) AS revenue_total FROM revenue_facts WHERE source IN ("shippingnet","translogica") AND customer_id IN ('.$placeholders.') GROUP BY customer_id');
            $stmt->execute(array_merge([sprintf('%04d-01-01',$year),sprintf('%04d-01-01',$year+1)],$missing));
            $loaded = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $loaded[(int)$row['customer_id']] = ['current_year'=>(float)$row['revenue_current_year'], 'total'=>(float)$row['revenue_total']];
            }
            foreach ($missing as $customerId) {
                $values = $loaded[$customerId] ?? ['current_year'=>0.0,'total'=>0.0];
                $overview[$customerId] = $values;
                $cache[$year.':'.$customerId] = $values + ['cached_at'=>$now];
            }
            if (count($cache) > 500) {
                uasort($cache, static fn(array $a,array $b): int => (int)($a['cached_at'] ?? 0) <=> (int)($b['cached_at'] ?? 0));
                $cache = array_slice($cache, -500, null, true);
            }
        }
        unset($cache);
        return $overview;
    }
}
