<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/** Shared company lookup for offers and tender portals; authorization stays at each endpoint. */
final class CustomerLiveSearchService
{
    public function search(PDO $pdo, string $query): array
    {
        return $this->lookup($pdo, trim($query));
    }

    public function selected(PDO $pdo, int $id): ?array
    {
        return $id > 0 ? ($this->lookup($pdo, '', $id)[0] ?? null) : null;
    }

    private function lookup(PDO $pdo, string $q, ?int $id = null): array
    {
        $context=\App\Tenancy\TenantCustomerRelation::context($pdo);
        if($context!==null)return (new \App\Tenancy\TenantCustomerSearch($pdo))->search($context['tenant'],$q,$id);
        $columns = \App\Core\DatabaseSchema::columns($pdo, 'customers');
        $select = ['id', 'name'];
        foreach (['main_customer_number','city','zip','street','country_code','default_processor_contact_id','default_sales_contact_id','address_quality_status','address_quality_reason','address_quality_source'] as $column) {
            $select[] = isset($columns[$column]) ? '`'.$column.'`' : (($column === 'default_processor_contact_id' || $column === 'default_sales_contact_id') ? '0 AS `'.$column.'`' : "'' AS `{$column}`");
        }
        $where = $id === null ? [] : ['id=:selected_id'];
        $params = $id === null ? [] : [':selected_id'=>$id];
        $terms = preg_split('/[\s,]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($terms as $index => $term) {
            $parts = ['name LIKE :customer_name_'.$index];
            $params[':customer_name_'.$index] = '%'.$term.'%';
            // tl_match_code: TL-Matchcode durchsuchbar (Nutzerauftrag 19.11.2026, Migration 525).
            foreach (['main_customer_number','city','zip','uid_number','email','tl_match_code'] as $column) {
                if (!isset($columns[$column])) { continue; }
                $placeholder = ':customer_'.$column.'_'.$index;
                $parts[] = '`'.$column.'` LIKE '.$placeholder;
                $params[$placeholder] = '%'.$term.'%';
            }
            $where[] = '('.implode(' OR ', $parts).')';
        }
        if ($id === null && isset($columns['status'])) {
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
        return $items;
    }
}
