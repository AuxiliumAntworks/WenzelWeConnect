<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\DatabaseSchema;
use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

final class CustomerListService
{
    public static function data(PDO $pdo, array $input, bool $all = false, ?array $tenantContext=null): array
    {
        $tenantContext??=\App\Tenancy\TenantCustomerRelation::context($pdo);
        $tenant=$tenantContext['tenant']??null;
        $source=new \App\Tenancy\TenantCustomerQuerySource($tenant);
        $q = trim((string)($input['q'] ?? ''));
        $status = trim((string)($input['status'] ?? ''));
        $addressFilters = [];
        foreach (['zip'=>'PLZ', 'city'=>'Ort', 'country_code'=>'Land', 'region_id'=>'Bundesland'] as $field => $label) {
            if (isset($input[$field]) && !is_string($input[$field]) && !is_int($input[$field])) {
                throw new InvalidArgumentException('Bitte einen gültigen Wert für '.$label.' eingeben.');
            }
            $addressFilters[$field] = trim((string)($input[$field] ?? ''));
            if (mb_strlen($addressFilters[$field], 'UTF-8') > 255) {
                throw new InvalidArgumentException('Die Eingabe für '.$label.' ist zu lang.');
            }
        }
        $addressFilters['country_code'] = strtoupper($addressFilters['country_code']);
        if ($addressFilters['country_code'] !== '' && !preg_match('/^[A-Z]{2}$/D', $addressFilters['country_code'])) {
            throw new InvalidArgumentException('Bitte ein gültiges Land auswählen.');
        }
        if ($addressFilters['region_id'] !== '' && (!ctype_digit($addressFilters['region_id']) || strlen($addressFilters['region_id']) > 10 || (int)$addressFilters['region_id'] <= 0)) {
            throw new InvalidArgumentException('Bitte ein gültiges Bundesland auswählen.');
        }

        $tagIds = array_values(array_unique(array_filter(array_map('intval', (array)($input['tag_ids'] ?? [])), static fn (int $id): bool => $id > 0)));
        $legacyTagId = max(0, (int)($input['tag_id'] ?? 0));
        if ($legacyTagId > 0 && !in_array($legacyTagId, $tagIds, true)) { $tagIds[] = $legacyTagId; }
        $customerTagsReady = DatabaseSchema::tableExists($pdo, 'customer_tags') && DatabaseSchema::tableExists($pdo, 'customer_tag_assignments');
        $customerTags = $customerTagsReady ? (new CustomerTagService($pdo))->all() : [];
        // Revenue imports are currently unreliable; never use them to select customers.
        $revenueOnly = false;
        $revenueFilterAvailable = false;
        $salesContactId = trim((string)($input['sales_contact_id'] ?? ''));
        if ($salesContactId !== '' && (!ctype_digit($salesContactId) || strlen($salesContactId) > 10)) { throw new InvalidArgumentException('Bitte einen gültigen Kundenbetreuer auswählen.'); }
        if ($salesContactId !== '') { $salesContactId = (string)(int)$salesContactId; }
        $createdSince = trim((string)($input['created_since'] ?? ''));
        if ($createdSince !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $createdSince);
            if (!$date || $date->format('Y-m-d') !== $createdSince) { throw new InvalidArgumentException('Bitte einen gültigen Stichtag eingeben (JJJJ-MM-TT).'); }
        }
        // Filter „Adressabgleich“ (Adresspool Paket 4b, Entscheidung 16, Designfreigabe 23.11.2026).
        $addressCheckOptions = CustomerSourceListFilter::options($pdo);
        $addressCheck = trim((string)($input['address_check'] ?? ''));
        if ($addressCheck !== '' && !isset($addressCheckOptions[$addressCheck])) { throw new InvalidArgumentException('Bitte einen gültigen Adressabgleich auswählen.'); }
        $salesOptions = self::salesOptions($pdo, $tenant);
        $customerAlphabet = array_merge(range('A', 'Z'), ['Ä', 'Ö', 'Ü']);
        $initial = mb_strtoupper(trim((string)($input['initial'] ?? '')), 'UTF-8');
        if ($initial !== '#' && !in_array($initial, $customerAlphabet, true)) { $initial = ''; }
        $sort = trim((string)($input['sort'] ?? 'name'));
        $direction = strtolower(trim((string)($input['direction'] ?? 'asc'))) === 'desc' ? 'desc' : 'asc';
        $sortMap = [
            'name' => 'c.name',
            'system_numbers' => 'system_numbers',
            'city' => 'c.city',
            'status' => $source->field('status'),
            'sales' => 'sales_contact_name',
            'created_at' => 'c.created_at',
        ];
        if (!isset($sortMap[$sort])) { $sort = 'name'; }

        $from = ' FROM customers c'.$source->join()
            .' LEFT JOIN wenzel_contacts sales_contact ON sales_contact.id='.$source->field('default_sales_contact_id')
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
        foreach (['zip', 'city'] as $field) {
            if ($addressFilters[$field] === '') { continue; }
            $where[] = "c.".$field." LIKE :address_".$field." ESCAPE '!'";
            $params[':address_'.$field] = '%'.strtr($addressFilters[$field], ['!'=>'!!', '%'=>'!%', '_'=>'!_']).'%';
        }
        foreach (['country_code', 'region_id'] as $field) {
            if ($addressFilters[$field] === '') { continue; }
            $where[] = 'c.'.$field.'=:address_'.$field;
            $params[':address_'.$field] = $addressFilters[$field];
        }
        if ($status !== '') { $where[] = $source->field('status').'=:status'; $params[':status'] = $status; }
        if ($customerTagsReady && $tagIds !== []) {
            $tagPlaceholders = [];
            foreach ($tagIds as $tagIndex => $selectedTagId) {
                $placeholder = ':tag_filter_'.$tagIndex;
                $tagPlaceholders[] = $placeholder;
                $params[$placeholder] = $selectedTagId;
            }
            $where[] = '(SELECT COUNT(DISTINCT ctf.tag_id) FROM customer_tag_assignments ctf WHERE ctf.customer_id=c.id AND ctf.tag_id IN ('.implode(',', $tagPlaceholders).'))='.(int)count($tagIds);
        }
        if ($salesContactId !== '') {
            $where[] = 'COALESCE('.$source->field('default_sales_contact_id').',0)=:sales_contact_id';
            $params[':sales_contact_id'] = (int)$salesContactId;
        }
        if ($createdSince !== '') {
            $where[] = 'c.created_at>=:created_since';
            $params[':created_since'] = $createdSince.' 00:00:00';
        }
        if ($addressCheck !== '') {
            [$addressCheckSql, $addressCheckParams] = CustomerSourceListFilter::condition($pdo, $addressCheck, (new CustomerSourceLinks($pdo))->visibleTenants((int)\current_user_id()));
            $where[] = $addressCheckSql;
            $params += $addressCheckParams;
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
        $customerDefaultLength = UserViewPreferenceService::defaultLength(100, UserViewPreferenceService::CUSTOMERS);
        $customerPerPage = (int)($input['per_page'] ?? $customerDefaultLength);
        if (!in_array($customerPerPage, $customerPerPageOptions, true)) { $customerPerPage = $customerDefaultLength; }
        $customerPageCount = max(1, (int)ceil(max(0, $customerTotal) / $customerPerPage));
        $customerPage = min(max(1, (int)($input['page'] ?? 1)), $customerPageCount);
        $pagination = [
            'total' => $customerTotal,
            'per_page' => $customerPerPage,
            'page' => $customerPage,
            'pages' => $customerPageCount,
            'offset' => ($customerPage - 1) * $customerPerPage,
            'allowed' => $customerPerPageOptions,
        ];

        $sql = 'SELECT c.*, '.$source->projection().'MAX(sales_contact.name) AS sales_contact_name, CONCAT_WS(" | ",'
            .'NULLIF(GROUP_CONCAT(DISTINCT CASE WHEN cei.source_customer_number IS NOT NULL AND TRIM(cei.source_customer_number)<>"" THEN CONCAT("SN:",cei.source_customer_number) END ORDER BY cei.source_customer_number SEPARATOR " | "),""),'
            .'NULLIF(GROUP_CONCAT(DISTINCT CASE WHEN csn.system_code="TL" AND TRIM(csn.customer_number)<>"" THEN CONCAT("TL:",csn.customer_number) END ORDER BY csn.customer_number SEPARATOR " | "),"")) AS system_numbers'
            .($customerTagsReady ? ',GROUP_CONCAT(DISTINCT CONCAT(ct.id,"::",REPLACE(ct.name,"|"," "),"::",ct.color) ORDER BY ct.sort_order,ct.name SEPARATOR "|") AS customer_tag_data' : ',NULL AS customer_tag_data')
            .$from.$whereSql
            .' GROUP BY c.id ORDER BY '.$sortMap[$sort].' '.strtoupper($direction).',c.name ASC,c.id ASC'
            .($all ? '' : ' LIMIT '.(int)$pagination['per_page'].' OFFSET '.(int)$pagination['offset']);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $customers = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'addressFilters' => $addressFilters,
            'countryOptions' => CountryCatalogService::options($pdo, false),
            'regionOptions' => CountryRegionService::options($pdo),
            'tenantContext'=>$tenantContext,
            'salesContactId' => $salesContactId,
            'createdSince' => $createdSince,
            'addressCheck' => $addressCheck,
            'addressCheckOptions' => $addressCheckOptions,
            'salesOptions' => $salesOptions,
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
            'customerRevenueYearShort' => '',
            'customerRevenueYear' => 0,
            'customerRevenueOverview' => [],
            'customers' => $customers,
        ];
    }

    public static function salesOptions(PDO $pdo, ?int $tenant=null): array
    {
        if($tenant!==null)return (new \App\Tenancy\TenantCustomerRelation($pdo))->contactOptions($tenant,'sales');
        $where = 'EXISTS (SELECT 1 FROM customers c WHERE c.default_sales_contact_id=wc.id)';
        if (DatabaseSchema::hasColumn($pdo,'wenzel_contacts','is_sales')) {
            $where .= ' OR (wc.is_sales=1 AND wc.is_active=1)';
        }
        return $pdo->query('SELECT wc.id,wc.name,wc.is_active,'.PersonNameQueryService::columns($pdo,'wenzel_contacts','wc').' FROM wenzel_contacts wc WHERE ('.$where.')'.\App\Tenancy\TenantContactScope::optionPredicate($pdo).' ORDER BY wc.name,wc.id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
