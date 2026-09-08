<?php
declare(strict_types=1);

namespace App\Services;

use App\Auth\Auth;
use App\Core\Database;
use Throwable;

final class OfferLookupService
{
    public function customers(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        require_offers_ready();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            $pdo = Database::pdo();
            $columns = db_table_columns($pdo, 'customers', true);
            $q = trim((string)($_GET['q'] ?? ''));
            $select = ['id', 'name'];
            foreach (['main_customer_number','city','zip','street','country_code','default_processor_contact_id','default_sales_contact_id','address_quality_status','address_quality_reason','address_quality_source'] as $column) {
                $select[] = isset($columns[$column]) ? '`'.$column.'`' : (($column === 'default_processor_contact_id' || $column === 'default_sales_contact_id') ? '0 AS `'.$column.'`' : "'' AS `{$column}`");
            }
            $where = [];
            $params = [];
            $terms = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($terms as $index => $term) {
                $parts = ['name LIKE :customer_name_'.$index];
                $params[':customer_name_'.$index] = '%'.$term.'%';
                foreach (['main_customer_number','city','zip','uid_number','email'] as $column) {
                    if (!isset($columns[$column])) { continue; }
                    $placeholder = ':customer_'.$column.'_'.$index;
                    $parts[] = '`'.$column.'` LIKE '.$placeholder;
                    $params[$placeholder] = '%'.$term.'%';
                }
                $where[] = '('.implode(' OR ', $parts).')';
            }
            if (isset($columns['status'])) {
                $where[] = '(status IS NULL OR status<>"archived")';
            }
            $sql = 'SELECT '.implode(', ', $select).' FROM customers'.($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY name, id LIMIT 20';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $items = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $name = trim((string)($row['name'] ?? ''));
                $number = trim((string)($row['main_customer_number'] ?? ''));
                $city = trim((string)($row['city'] ?? ''));
                $zip = trim((string)($row['zip'] ?? ''));
                $place = trim($zip.' '.$city);
                $qualityStatus = trim((string)($row['address_quality_status'] ?? ''));
                $qualityReason = trim((string)($row['address_quality_reason'] ?? ''));
                $qualityWarning = $qualityStatus !== '' ? 'ACHTUNG Adresse pruefen'.($qualityReason !== '' ? ': '.$qualityReason : '') : '';
                $meta = array_values(array_filter([$number, $place], static fn($value): bool => trim((string)$value) !== ''));
                $items[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'name' => $name,
                    'number' => $number,
                    'city' => $city,
                    'zip' => $zip,
                    'place' => $place,
                    'display' => $name,
                    'subline' => ($qualityWarning !== '' ? $qualityWarning.' · ' : '').($meta ? implode(' · ', $meta) : 'Unternehmen'),
                    'internal_note' => '',
                    'default_processor_contact_id' => (int)($row['default_processor_contact_id'] ?? 0),
                    'default_sales_contact_id' => (int)($row['default_sales_contact_id'] ?? 0),
                    'address_quality_status' => $qualityStatus,
                    'address_quality_reason' => $qualityReason,
                    'address_quality_source' => trim((string)($row['address_quality_source'] ?? '')),
                    'address_quality_warning' => $qualityWarning,
                ];
            }
            echo json_encode(['ok'=>true,'items'=>$items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            $reference = 'OFFER-CUSTOMER-SEARCH-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log('['.$reference.'] Offer customer search failed: '.$e->getMessage());
            http_response_code(500);
            echo json_encode(['ok'=>false,'items'=>[],'reference'=>$reference], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    public function addresses(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        require_offers_ready();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            $pdo = Database::pdo();
            $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
            $items = [];
            foreach (\App\Services\CustomerAddressService::branches($pdo, $customerId) as $row) {
                $label = trim((string)($row['label'] ?: $row['name'] ?: ('Niederlassung #'.(int)$row['id'])));
                $place = trim((string)($row['street'] ?? '').', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')), ' ,');
                $items[] = [
                    'id'=>(int)$row['id'],
                    'customer_id'=>(int)$row['customer_id'],
                    'label'=>$label,
                    'address'=>$place,
                    'display'=>$label.($place !== '' ? ' · '.$place : ''),
                    'is_default'=>(int)($row['is_default'] ?? 0),
                ];
            }
            echo json_encode(['ok'=>true,'items'=>$items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            error_log('Offer address search failed: '.$e->getMessage());
            http_response_code(500);
            echo json_encode(['ok'=>false,'items'=>[]], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    public function contacts(): void
    {
        require_login();
        Auth::requirePermission('offers.edit');
        require_offers_ready();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        try {
            $pdo = Database::pdo();
            $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
            $q = trim((string)($_GET['q'] ?? ''));
            if ($customerId <= 0 && mb_strlen($q, 'UTF-8') < 2) {
                echo json_encode(['ok'=>true,'items'=>[]], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $columns = db_table_columns($pdo, 'customer_contacts', true);
            $customerColumns = db_table_columns($pdo, 'customers', true);
            $select = ['cc.id', 'cc.customer_id'];
            $select[] = isset($columns['customer_address_id']) ? 'cc.customer_address_id' : 'NULL AS customer_address_id';
            $select[] = isset($columns['customer_address_id']) ? 'ca.label AS branch_label' : 'NULL AS branch_label';
            foreach (['title','first_name','last_name','position','department','email','phone','mobile','status','is_primary','is_offer_contact'] as $column) {
                if (isset($columns[$column])) { $select[] = 'cc.`'.$column.'`'; }
                else { $select[] = in_array($column, ['is_primary','is_offer_contact'], true) ? '0 AS `'.$column.'`' : "'' AS `{$column}`"; }
            }
            $select[] = isset($customerColumns['name']) ? 'c.name AS customer_name' : "'' AS customer_name";
            foreach (['main_customer_number','city','zip','default_processor_contact_id','default_sales_contact_id'] as $column) {
                if (isset($customerColumns[$column])) {
                    $select[] = 'c.`'.$column.'` AS customer_'.$column;
                } else {
                    $select[] = in_array($column, ['default_processor_contact_id','default_sales_contact_id'], true)
                        ? '0 AS customer_'.$column
                        : "'' AS customer_{$column}";
                }
            }
            $where = [];
            $params = [];
            if ($customerId > 0) {
                $where[] = 'cc.customer_id=:customer_id';
                $params[':customer_id'] = $customerId;
            }
            if (isset($columns['status'])) { $where[] = '(cc.status IS NULL OR cc.status="" OR cc.status="active")'; }
            $searchColumns = [];
            foreach (['title','first_name','last_name','position','department','email','phone','mobile'] as $column) {
                if (isset($columns[$column])) { $searchColumns[] = 'COALESCE(cc.`'.$column.'`,"")'; }
            }
            foreach (['name','main_customer_number','city'] as $column) {
                if (isset($customerColumns[$column])) { $searchColumns[] = 'COALESCE(c.`'.$column.'`,"")'; }
            }
            $terms = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($terms as $index => $term) {
                if (!$searchColumns) { break; }
                $placeholder = ':contact_term_'.$index;
                $where[] = 'CONCAT_WS(" ", '.implode(', ', $searchColumns).') LIKE '.$placeholder;
                $params[$placeholder] = '%'.$term.'%';
            }
            $order = [];
            if ($customerId <= 0 && isset($customerColumns['name'])) { $order[] = 'c.name'; }
            if (isset($columns['is_offer_contact'])) { $order[] = 'cc.is_offer_contact DESC'; }
            if (isset($columns['is_primary'])) { $order[] = 'cc.is_primary DESC'; }
            if (isset($columns['last_name'])) { $order[] = 'cc.last_name'; }
            if (isset($columns['first_name'])) { $order[] = 'cc.first_name'; }
            $order[] = 'cc.id';
            $sql = 'SELECT '.implode(', ', $select).' FROM customer_contacts cc LEFT JOIN customers c ON c.id=cc.customer_id'
                .(isset($columns['customer_address_id']) ? ' LEFT JOIN customer_addresses ca ON ca.id=cc.customer_address_id AND ca.customer_id=cc.customer_id AND ca.address_type="branch"' : '')
                .($where ? ' WHERE '.implode(' AND ', $where) : '')
                .' ORDER BY '.implode(', ', $order).' LIMIT 20';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $items = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $name = trim(((string)($row['title'] ?? '') !== '' ? (string)$row['title'].' ' : '').(string)($row['first_name'] ?? '').' '.(string)($row['last_name'] ?? ''));
                $email = trim((string)($row['email'] ?? ''));
                if ($name === '') { $name = $email !== '' ? $email : 'Kontakt #'.(int)($row['id'] ?? 0); }
                $position = trim((string)($row['position'] ?? ''));
                $department = trim((string)($row['department'] ?? ''));
                $role = implode(' · ', array_values(array_filter([$position, $department], static fn($value): bool => $value !== '')));
                $phone = trim((string)($row['mobile'] ?? '')) !== '' ? trim((string)$row['mobile']) : trim((string)($row['phone'] ?? ''));
                $customerName = trim((string)($row['customer_name'] ?? ''));
                $customerNumber = trim((string)($row['customer_main_customer_number'] ?? ''));
                $customerCity = trim((string)($row['customer_city'] ?? ''));
                $customerZip = trim((string)($row['customer_zip'] ?? ''));
                $customerPlace = trim($customerZip.' '.$customerCity);
                $branchLabel = trim((string)($row['branch_label'] ?? ''));
                $meta = array_values(array_filter([$role, $branchLabel !== '' ? 'Niederlassung: '.$branchLabel : '', $email, $phone, $customerId <= 0 ? $customerName : ''], static fn($value): bool => $value !== ''));
                $items[] = [
                    'id'=>(int)($row['id'] ?? 0),
                    'customer_id'=>(int)($row['customer_id'] ?? 0),
                    'customer_address_id'=>(int)($row['customer_address_id'] ?? 0),
                    'branch_label'=>$branchLabel,
                    'customer_name'=>$customerName,
                    'customer_number'=>$customerNumber,
                    'customer_city'=>$customerCity,
                    'customer_place'=>$customerPlace,
                    'customer_internal_note'=>'',
                    'default_processor_contact_id'=>(int)($row['customer_default_processor_contact_id'] ?? 0),
                    'default_sales_contact_id'=>(int)($row['customer_default_sales_contact_id'] ?? 0),
                    'name'=>$name,
                    'role'=>$role,
                    'email'=>$email,
                    'phone'=>$phone,
                    'subline'=>$meta ? implode(' · ', $meta) : 'Ansprechpartner',
                    'is_primary'=>(int)($row['is_primary'] ?? 0),
                    'is_offer_contact'=>(int)($row['is_offer_contact'] ?? 0),
                ];
            }
            echo json_encode(['ok'=>true,'items'=>$items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (Throwable $e) {
            $reference = 'OFFER-CONTACT-SEARCH-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
            error_log('['.$reference.'] Offer contact search failed: '.$e->getMessage());
            http_response_code(500);
            echo json_encode(['ok'=>false,'items'=>[],'reference'=>$reference], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }
}

