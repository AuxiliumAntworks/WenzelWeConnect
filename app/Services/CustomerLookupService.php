<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use Throwable;

final class CustomerLookupService
{
    public function openByPhone(): string
    {
        require_login();
        Auth::requirePermission('customers.view');
        $pdo = Database::pdo();
        $phone = trim((string)($_GET['phone'] ?? $_GET['tel'] ?? $_GET['number'] ?? ''));
        $matches = $phone !== '' ? \App\Services\CustomerPhoneSearchService::search($pdo, $phone) : [];
        $bestScore = (int)($matches[0]['score'] ?? 0);
        $bestCustomerId = (int)($matches[0]['customer_id'] ?? 0);
        $sameTopCustomers = [];
        foreach ($matches as $match) {
            if ((int)$match['score'] !== $bestScore) {
                break;
            }
            $sameTopCustomers[(int)$match['customer_id']] = true;
        }
        if ($bestCustomerId > 0 && $bestScore >= 80 && count($sameTopCustomers) === 1) {
            redirect('/system/customers/show?id='.$bestCustomerId.'&phone_lookup=1');
        }

        return (new \App\Views\ViewRenderer())->render('customers/open-by-phone', [
            'phone' => $phone,
            'matches' => $matches,
        ]);
    }

    public function search(): string
    {
        require_login();
        Auth::requirePermission('customers.view');
        header('Content-Type: application/json; charset=utf-8');
        $pdo = Database::pdo();
        if (!\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customers')) {
            return $this->json(['ok' => false, 'items' => []]);
        }

        $q = trim((string)($_GET['q'] ?? ''));
        $excludeId = max(0, (int)($_GET['exclude_id'] ?? 0));
        try { $context=\App\Tenancy\TenantCustomerRelation::context($pdo); }
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return $this->json(['ok'=>false,'items'=>[]]);}
        // Company relationships use shared identity fields only. Keep workspace/role checks above;
        // operational offer/lead pickers retain their separate tenant status restrictions.
        $columns = \App\Core\DatabaseSchema::cachedColumns($pdo, 'customers');
        $numberSelect = isset($columns['main_customer_number']) ? 'main_customer_number' : "'' AS main_customer_number";
        $citySelect = isset($columns['city']) ? 'city' : "'' AS city";
        $where = [];
        $params = [];
        if ($q !== '') {
            $searchParts = ['name LIKE :q_name'];
            $params[':q_name'] = '%'.$q.'%';
            // tl_match_code: TL-Matchcode durchsuchbar (Nutzerauftrag 19.11.2026, Migration 525).
            foreach (['main_customer_number'=>'number', 'city'=>'city', 'email'=>'email', 'tl_match_code'=>'match_code'] as $column => $parameter) {
                if (isset($columns[$column])) {
                    $searchParts[] = $column.' LIKE :q_'.$parameter;
                    $params[':q_'.$parameter] = '%'.$q.'%';
                }
            }
            if (\App\Core\DatabaseSchema::cachedTableExists($pdo, 'customer_external_ids')) {
                $searchParts[] = 'EXISTS (SELECT 1 FROM customer_external_ids cei WHERE cei.customer_id=customers.id AND cei.source="shippingnet" AND cei.is_active=1 AND (cei.source_customer_number LIKE :q_sn_customer OR cei.external_address_id LIKE :q_sn_address))';
                $params[':q_sn_customer'] = '%'.$q.'%';
                $params[':q_sn_address'] = '%'.$q.'%';
            }
            $where[] = '('.implode(' OR ', $searchParts).')';
        }
        if ($excludeId > 0) {
            $where[] = 'id<>:exclude_id';
            $params[':exclude_id'] = $excludeId;
        }

        try {
            $sql = 'SELECT id, name, '.$numberSelect.', '.$citySelect.' FROM customers'
                .($where ? ' WHERE '.implode(' AND ', $where) : '')
                .' ORDER BY name, id LIMIT 20';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $items = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $name = trim((string)($row['name'] ?? ''));
                $number = trim((string)($row['main_customer_number'] ?? ''));
                $city = trim((string)($row['city'] ?? ''));
                $parts = array_values(array_filter([$number, $city], static fn($value): bool => $value !== ''));
                $items[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'name' => $name,
                    'number' => $number,
                    'city' => $city,
                    'display' => $name.($parts ? ' · '.implode(' · ', $parts) : ''),
                    'subline' => $parts ? implode(' · ', $parts) : 'Unternehmen',
                ];
            }
            return $this->json(['ok' => true, 'items' => $items]);
        } catch (Throwable $e) {
            $reference = 'CUSTOMER-SEARCH-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log('['.$reference.'] Customer live search failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'items' => [], 'reference' => $reference]);
        }
    }

    /** @param array<string,mixed> $payload */
    private function json(array $payload): string
    {
        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
