<?php

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use PDO;
use Throwable;

final class LeadLookupController extends AbstractController
{
    public function customerSearch(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        try {
            $pdo = Database::pdo();
            $context=(\App\Tenancy\LeadRequestContext::context($pdo) ?? \App\Tenancy\TenantCustomerRelation::context($pdo));
            if($context!==null)return $this->json(['ok'=>true,'items'=>(new \App\Tenancy\TenantCustomerSearch($pdo))->search($context['tenant'],is_string($_GET['q']??null)?$_GET['q']:'')]);
            $columns = $this->tableColumns($pdo, 'customers');
            $q = trim((string)($_GET['q'] ?? ''));
            $select = ['id', 'name'];
            foreach (['main_customer_number', 'city', 'zip', 'street', 'country_code'] as $column) {
                $select[] = isset($columns[$column]) ? '`'.$column.'`' : "'' AS `{$column}`";
            }

            $where = [];
            $params = [];
            foreach (preg_split('/[\s,]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $index => $term) {
                $parts = ['name LIKE :lead_customer_name_'.$index];
                $params[':lead_customer_name_'.$index] = '%'.$term.'%';
                foreach (['main_customer_number', 'city', 'zip', 'uid_number', 'email'] as $column) {
                    if (!isset($columns[$column])) {
                        continue;
                    }
                    $placeholder = ':lead_customer_'.$column.'_'.$index;
                    $parts[] = '`'.$column.'` LIKE '.$placeholder;
                    $params[$placeholder] = '%'.$term.'%';
                }
                $where[] = '('.implode(' OR ', $parts).')';
            }
            if (isset($columns['status'])) {
                $where[] = '(status IS NULL OR status<>"archived")';
            }

            $sql = 'SELECT '.implode(', ', $select).' FROM customers'.($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY name,id LIMIT 20';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $items = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $name = trim((string)($row['name'] ?? ''));
                $number = trim((string)($row['main_customer_number'] ?? ''));
                $place = trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? ''));
                $items[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'name' => $name,
                    'number' => $number,
                    'city' => trim((string)($row['city'] ?? '')),
                    'place' => $place,
                    'subline' => implode(' · ', array_values(array_filter([$number, $place], static fn($value): bool => trim((string)$value) !== ''))),
                ];
            }

            return $this->json(['ok' => true, 'items' => $items]);
        } catch (Throwable $e) {
            if($e instanceof \RuntimeException && $e->getCode()===403)return $this->json(['ok'=>false,'items'=>[]],403);
            $reference = $this->errorReference('LEAD-CUSTOMER-SEARCH');
            error_log('['.$reference.'] Lead customer search failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'items' => [], 'reference' => $reference], 500);
        }
    }

    public function contactSearch(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        try {
            $pdo = Database::pdo();
            $context = (\App\Tenancy\LeadRequestContext::context($pdo) ?? \App\Tenancy\TenantCustomerRelation::context($pdo));
            $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
            $q = trim((string)($_GET['q'] ?? ''));
            if ($customerId <= 0 && mb_strlen($q, 'UTF-8') < 2) {
                return $this->json(['ok' => true, 'items' => []]);
            }

            $columns = $this->tableColumns($pdo, 'customer_contacts');
            $customerColumns = $this->tableColumns($pdo, 'customers');
            $select = ['cc.id', 'cc.customer_id'];
            foreach (['title', 'first_name', 'last_name', 'position', 'department', 'email', 'phone', 'mobile', 'status', 'is_primary', 'is_offer_contact'] as $column) {
                $select[] = isset($columns[$column])
                    ? 'cc.`'.$column.'`'
                    : (in_array($column, ['is_primary', 'is_offer_contact'], true) ? '0 AS `'.$column.'`' : "'' AS `{$column}`");
            }
            // Funktionspostfach (Nutzerauftrag 19.11.2026, Migration 522): Bezeichnung als Anzeigename.
            $select[] = isset($columns['is_function_mailbox']) ? 'cc.`is_function_mailbox`' : '0 AS `is_function_mailbox`';
            $select[] = isset($columns['function_label']) ? 'cc.`function_label`' : "'' AS `function_label`";
            $select[] = isset($customerColumns['name']) ? 'c.name AS customer_name' : "'' AS customer_name";
            foreach (['main_customer_number', 'city', 'zip'] as $column) {
                $select[] = isset($customerColumns[$column]) ? 'c.`'.$column.'` AS customer_'.$column : "'' AS customer_{$column}";
            }

            $where = [];
            $params = [];
            if ($context !== null) {
                $where[] = \App\Tenancy\TenantLeadLookupScope::customerPredicate('cc.customer_id');
                $params[':lookup_tenant'] = $context['tenant'];
            }
            if ($customerId > 0) {
                $where[] = 'cc.customer_id=:customer_id';
                $params[':customer_id'] = $customerId;
            }
            if (isset($columns['status'])) {
                $where[] = '(cc.status IS NULL OR cc.status="" OR cc.status="active")';
            }
            // Kontaktauswahl im Lead (purpose=selection): Funktionspostfächer ausblenden. Mail-Empfänger, Ausschreibungen,
            // Newsletter, Vorstellung und Dokumente nutzen denselben Endpunkt ohne diesen Parameter und zeigen sie weiter an.
            if ((string)($_GET['purpose'] ?? '') === 'selection' && isset($columns['is_function_mailbox'])) {
                $where[] = 'COALESCE(cc.is_function_mailbox,0)=0';
            }

            $searchColumns = [];
            foreach (['title', 'first_name', 'last_name', 'function_label', 'position', 'department', 'email', 'phone', 'mobile'] as $column) {
                if (isset($columns[$column])) {
                    $searchColumns[] = 'COALESCE(cc.`'.$column.'`,"")';
                }
            }
            foreach (['name', 'main_customer_number', 'city'] as $column) {
                if (isset($customerColumns[$column])) {
                    $searchColumns[] = 'COALESCE(c.`'.$column.'`,"")';
                }
            }
            foreach (preg_split('/[\s,]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $index => $term) {
                if (!$searchColumns) {
                    break;
                }
                $placeholder = ':lead_contact_term_'.$index;
                $where[] = 'CONCAT_WS(" ",'.implode(',', $searchColumns).') LIKE '.$placeholder;
                $params[$placeholder] = '%'.$term.'%';
            }

            $order = [];
            if (isset($columns['last_name'])) {
                $order[] = 'cc.last_name';
            }
            if (isset($columns['first_name'])) {
                $order[] = 'cc.first_name';
            }
            $order[] = 'cc.id';

            $sql = 'SELECT '.implode(',', $select).' FROM customer_contacts cc LEFT JOIN customers c ON c.id=cc.customer_id'.($where ? ' WHERE '.implode(' AND ', $where) : '').' ORDER BY '.implode(',', $order).' LIMIT 20';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);

            $items = [];
            foreach ($stmt->fetchAll() ?: [] as $row) {
                $name = \App\Services\PersonNameService::listLabel($row);
                $email = trim((string)($row['email'] ?? ''));
                if ($name === '') {
                    $name = $email !== '' ? $email : 'Kontakt #'.(int)($row['id'] ?? 0);
                }
                $role = implode(' · ', array_values(array_filter([trim((string)($row['position'] ?? '')), trim((string)($row['department'] ?? ''))], static fn($v): bool => $v !== '')));
                $phone = trim((string)($row['mobile'] ?? '')) !== '' ? trim((string)$row['mobile']) : trim((string)($row['phone'] ?? ''));
                $customerName = trim((string)($row['customer_name'] ?? ''));
                $customerNumber = trim((string)($row['customer_main_customer_number'] ?? ''));
                $customerPlace = trim((string)($row['customer_zip'] ?? '').' '.(string)($row['customer_city'] ?? ''));
                $meta = array_values(array_filter([$role, $email, $phone, $customerId <= 0 ? $customerName : ''], static fn($v): bool => $v !== ''));
                $items[] = [
                    'id' => (int)($row['id'] ?? 0),
                    'customer_id' => (int)($row['customer_id'] ?? 0),
                    'customer_name' => $customerName,
                    'customer_number' => $customerNumber,
                    'customer_place' => $customerPlace,
                    'name' => $name,
                    'role' => $role,
                    'email' => $email,
                    'phone' => $phone,
                    'subline' => implode(' · ', $meta),
                    'is_primary' => (int)($row['is_primary'] ?? 0),
                    'is_offer_contact' => (int)($row['is_offer_contact'] ?? 0),
                ];
            }

            return $this->json(['ok' => true, 'items' => $items]);
        } catch (Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getCode() === 403) return $this->json(['ok'=>false,'items'=>[]],403);
            $reference = $this->errorReference('LEAD-CONTACT-SEARCH');
            error_log('['.$reference.'] Lead contact search failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'items' => [], 'reference' => $reference], 500);
        }
    }

    public function customerContext(): string
    {
        \require_login();
        Auth::requirePermission('customers.view');

        try {
            $pdo = Database::pdo();
            $context = (\App\Tenancy\LeadRequestContext::context($pdo) ?? \App\Tenancy\TenantCustomerRelation::context($pdo));
            $customerId = max(0, (int)($_GET['customer_id'] ?? 0));
            if ($customerId < 1) {
                return $this->json(['ok' => true, 'offers' => [], 'addresses' => []]);
            }

            $customerWhere = $context === null ? '' : ' AND '.\App\Tenancy\TenantLeadLookupScope::customerPredicate('customers.id');
            $customerParams = [':id'=>$customerId];
            if ($context !== null) $customerParams[':lookup_tenant'] = $context['tenant'];
            $customerStmt = $pdo->prepare('SELECT id,name,street,zip,city,country_code FROM customers WHERE id=:id'.$customerWhere.' LIMIT 1');
            $customerStmt->execute($customerParams);
            $customer = $customerStmt->fetch();
            if (!$customer) {
                return $this->json(['ok' => false, 'offers' => [], 'addresses' => [], 'error' => 'customer_not_found'], 404);
            }

            $offers = [];
            if ($context !== null) {
                $offers = (new \App\Tenancy\TenantLeadLookupScope($pdo))->offers($context['actor'], $context['tenant'], $customerId);
            } elseif ($this->tableExists($pdo, 'offers')) {
                $offerColumns = $this->tableColumns($pdo, 'offers');
                $numberExpr = isset($offerColumns['offer_number']) ? 'offer_number' : "'' AS offer_number";
                $titleExpr = isset($offerColumns['title']) ? 'title' : "'' AS title";
                $order = isset($offerColumns['created_at']) ? 'created_at DESC' : 'id DESC';
                $offerStmt = $pdo->prepare('SELECT id,'.$numberExpr.','.$titleExpr.' FROM offers WHERE customer_id=:customer_id ORDER BY '.$order.' LIMIT 100');
                $offerStmt->execute([':customer_id' => $customerId]);
                foreach ($offerStmt->fetchAll() ?: [] as $row) {
                    $label = trim((string)($row['offer_number'] ?? '').' · '.(string)($row['title'] ?? ''), ' ·');
                    $offers[] = ['id' => (int)$row['id'], 'label' => $label !== '' ? $label : 'Angebot ohne Angebotsnummer'];
                }
            }

            $customerAddresses = $this->customerAddressOptions($pdo, $customer);
            $addresses = $customerAddresses;
            $addressGroups = [];
            $addressGroups[] = ['label' => 'Kundenadressen', 'items' => $addresses];

            $wenzelAddresses = [];
            $wenzelCustomer = $this->findWenzelCustomer($pdo);
            // Fachbereich Leads (25.11.2026): Wenzel's own addresses only for the legacy owner's leads.
            if ($wenzelCustomer && ($context === null || ((int)$context['tenant'] === (new \App\Tenancy\LeadTenantOwnership($pdo))->legacyTenant() && (new \App\Tenancy\TenantLeadLookupScope($pdo))->customerAllowed($context['tenant'], (int)$wenzelCustomer['id'])))) {
                $wenzelAddresses = $this->customerAddressOptions($pdo, $wenzelCustomer);
            }
            if ($wenzelAddresses) {
                $addressGroups[] = ['label' => 'Wenzel-Adressen (Kundennummer 1424)', 'items' => $wenzelAddresses];
                foreach ($wenzelAddresses as $address) {
                    $addresses[] = $address;
                }
            }

            return $this->json(['ok' => true, 'offers' => $offers, 'addresses' => $addresses, 'customer_addresses' => $customerAddresses, 'address_groups' => $addressGroups]);
        } catch (Throwable $e) {
            if ($e instanceof \RuntimeException && $e->getCode() === 403) return $this->json(['ok'=>false,'offers'=>[],'addresses'=>[],'address_groups'=>[]],403);
            $reference = $this->errorReference('LEAD-CONTEXT');
            error_log('['.$reference.'] Lead customer context failed: '.$e->getMessage());
            return $this->json(['ok' => false, 'offers' => [], 'addresses' => [], 'address_groups' => [], 'reference' => $reference], 500);
        }
    }

    /** @return array<int,array{id:int|string,customer_address_id:?int,customer_id:int,label:string,type:string,value:string,formatted:string,is_default:bool}> */
    private function customerAddressOptions(PDO $pdo, array $customer): array
    {
        $addresses = [];
        $customerId = (int)($customer['id'] ?? 0);
        $mainParts = array_values(array_filter([
            trim((string)($customer['street'] ?? '')),
            trim((string)($customer['zip'] ?? '').' '.(string)($customer['city'] ?? '')),
            $this->countryLabel((string)($customer['country_code'] ?? '')),
        ], static fn($v): bool => $v !== ''));
        if ($mainParts) {
            $formatted = implode(', ', $mainParts);
            $addresses[] = ['id' => 'main-'.$customerId, 'customer_address_id' => null, 'customer_id' => $customerId, 'label' => 'Hauptadresse', 'type' => 'main', 'value' => $formatted, 'formatted' => $formatted, 'is_default' => true];
        }

        if (!$this->tableExists($pdo, 'customer_addresses')) {
            return $addresses;
        }

        if ($customerId < 1) {
            return $addresses;
        }

        $addressColumns = $this->tableColumns($pdo, 'customer_addresses');
        $activeSql = isset($addressColumns['is_active']) ? ' AND COALESCE(is_active,1)=1' : '';
        $order = isset($addressColumns['is_default']) ? 'is_default DESC,address_type,city,label' : 'address_type,city,label';
        $addressStmt = $pdo->prepare('SELECT id,customer_id,address_type,label,name,street,zip,city,country_code'.(isset($addressColumns['is_default']) ? ',is_default' : ',0 AS is_default').' FROM customer_addresses WHERE customer_id=:customer_id'.$activeSql.' ORDER BY '.$order);
        $addressStmt->execute([':customer_id' => $customerId]);
        $typeLabels = ['project' => 'Projektadresse', 'branch' => 'Niederlassung', 'shipping' => 'Lieferadresse', 'delivery' => 'Zustelladresse', 'loading' => 'Abholadresse', 'billing' => 'Rechnungsadresse', 'warehouse' => 'Lageradresse', 'other' => 'Weitere Adresse', 'main' => 'Hauptadresse'];
        foreach ($addressStmt->fetchAll() ?: [] as $row) {
            $parts = array_values(array_filter([
                trim((string)($row['street'] ?? '')),
                trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')),
                $this->countryLabel((string)($row['country_code'] ?? '')),
            ], static fn($v): bool => $v !== ''));
            if (!$parts) {
                continue;
            }
            $type = (string)($row['address_type'] ?? 'other');
            $typeLabel = $typeLabels[$type] ?? 'Adresse';
            $customLabel = trim((string)($row['label'] ?? ''));
            $label = $customLabel !== '' ? $typeLabel.' · '.$customLabel : $typeLabel;
            $formatted = implode(', ', $parts);
            $addresses[] = ['id' => (int)$row['id'], 'customer_address_id' => (int)$row['id'], 'customer_id' => $customerId, 'label' => $label, 'type' => $type, 'value' => $formatted, 'formatted' => $formatted, 'is_default' => !empty($row['is_default'])];
        }

        return $addresses;
    }

    private function countryLabel(string $code): string
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return '';
        }

        try {
            $pdo = Database::pdo();
            if ($this->tableExists($pdo, 'freight_countries')) {
                $stmt = $pdo->prepare('SELECT name FROM freight_countries WHERE country_code=:code LIMIT 1');
                $stmt->execute([':code' => $code]);
                $name = trim((string)($stmt->fetchColumn() ?: ''));
                if ($name !== '') {
                    return preg_replace('/\s*\('.preg_quote($code, '/').'\)\s*$/', '', $name) ?: $name;
                }
            }
        } catch (Throwable) {
        }

        return \App\Services\CountryDisplayService::name($code);
    }

    private function findWenzelCustomer(PDO $pdo): ?array
    {
        $stmt = $pdo->prepare('SELECT id,name,street,zip,city,country_code FROM customers WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => 1424]);
        $customer = $stmt->fetch();
        return $customer ?: null;
    }

    /** @return array<string,bool> */
    private function tableColumns(PDO $pdo, string $table): array
    {
        $stmt = $pdo->query('SHOW COLUMNS FROM `'.str_replace('`', '``', $table).'`');
        $columns = [];
        foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [] as $row) {
            $name = (string)($row['Field'] ?? '');
            if ($name !== '') {
                $columns[$name] = true;
            }
        }
        return $columns;
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        try {
            $stmt = $pdo->query('SHOW TABLES LIKE '.$pdo->quote($table));
            return (bool)($stmt && $stmt->fetchColumn());
        } catch (Throwable) {
            return false;
        }
    }

    private function json(array $payload, int $status = 200): string
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        return (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function errorReference(string $prefix): string
    {
        try {
            return $prefix.'-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
        } catch (Throwable) {
            return $prefix.'-'.date('Ymd-His');
        }
    }
}
