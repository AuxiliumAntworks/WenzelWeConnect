<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

final class CustomerAddressSearchService
{
    public static function search(PDO $pdo, string $q, int $customerId): array
    {
        $q = trim($q);
        $customerId = max(0, $customerId);
        $where = ["ca.address_type NOT IN ('billing','other')"];
        $params = [];
        if ($customerId > 0) {
            $where[] = 'ca.customer_id = :customer_id';
            $params[':customer_id'] = $customerId;
        }
        // TL-Matchcode durchsuchbar, sobald die Spalten existieren (Nutzerauftrag 19.11.2026, Migration 525).
        $matchCode = \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customers', 'tl_match_code') && \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customer_addresses', 'tl_match_code');
        if ($q !== '') {
            $where[] = '(c.name LIKE :q_name OR c.main_customer_number LIKE :q_main OR ca.label LIKE :q_label OR ca.name LIKE :q_address_name OR ca.street LIKE :q_street OR ca.zip LIKE :q_zip OR ca.city LIKE :q_city OR ca.country_code LIKE :q_country OR EXISTS (SELECT 1 FROM customer_external_ids cei WHERE cei.customer_address_id=ca.id AND cei.source="shippingnet" AND cei.is_active=1 AND (cei.source_customer_number LIKE :q_sn_customer OR cei.external_address_id LIKE :q_sn_address))'.($matchCode ? ' OR ca.tl_match_code LIKE :q_match_code' : '').')';
            $like = '%'.$q.'%';
            foreach (array_merge([':q_name', ':q_main', ':q_label', ':q_address_name', ':q_street', ':q_zip', ':q_city', ':q_country', ':q_sn_customer', ':q_sn_address'], $matchCode ? [':q_match_code'] : []) as $placeholder) {
                $params[$placeholder] = $like;
            }
        }

        $sql = 'SELECT ca.id, ca.customer_id, ca.address_type, ca.label, ca.name, ca.street, ca.zip, ca.city, ca.country_code, c.name AS customer_name, c.main_customer_number
            FROM customer_addresses ca
            JOIN customers c ON c.id = ca.customer_id
            WHERE '.implode(' AND ', $where).'
            ORDER BY '.($customerId > 0 ? 'ca.is_default DESC, ' : '').'c.name, ca.address_type, ca.label, ca.city, ca.id
            LIMIT 25';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $main = self::mainAddress($pdo, $q, $customerId);
        if ($main !== null) { array_unshift($rows, $main); }
        $typeLabels = \App\Services\CustomerAddressService::typeLabels();
        $items = [];
        foreach (array_slice($rows, 0, 25) as $row) {
            $addressLabel = trim((string)($row['label'] ?? ''));
            $addressName = trim((string)($row['name'] ?? ''));
            $labelParts = [];
            if ($addressLabel !== '') { $labelParts[] = $addressLabel; }
            if ($addressName !== '' && $addressName !== $addressLabel) { $labelParts[] = $addressName; }
            $addressLine = trim((string)($row['street'] ?? '').', '.trim((string)($row['zip'] ?? '').' '.(string)($row['city'] ?? '')));
            $customerLine = trim((string)($row['customer_name'] ?? '').(($row['main_customer_number'] ?? '') !== '' ? ' · '.(string)$row['main_customer_number'] : ''));
            $type = (string)($row['address_type'] ?? '');
            $items[] = [
                'id' => $row['address_type'] === 'main' && !empty($row['is_customer_main']) ? 'main-'.(int)$row['customer_id'] : (int)$row['id'],
                'customer_id' => (int)$row['customer_id'],
                'customer_name' => (string)($row['customer_name'] ?? ''),
                'type' => $type,
                'type_label' => $typeLabels[$type] ?? $type,
                'label' => $addressLabel,
                'name' => $addressName !== '' ? $addressName : (string)($row['customer_name'] ?? ''),
                'street' => (string)($row['street'] ?? ''),
                'zip' => (string)($row['zip'] ?? ''),
                'city' => (string)($row['city'] ?? ''),
                'country' => strtoupper((string)($row['country_code'] ?? 'AT')),
                'display' => trim(($labelParts ? implode(' · ', $labelParts) : (string)($row['customer_name'] ?? 'Adresse')).' — '.$addressLine),
                'subline' => trim($customerLine.($type !== '' ? ' · '.($typeLabels[$type] ?? $type) : '')),
            ];
        }

        return $items;
    }

    private static function mainAddress(PDO $pdo, string $q, int $customerId): ?array
    {
        // Only the explicitly selected customer's main address is eligible.
        if ($customerId <= 0) { return null; }
        $where = ['id = :customer_id', "(COALESCE(street, '') <> '' OR COALESCE(zip, '') <> '' OR COALESCE(city, '') <> '')"];
        $params = [':customer_id' => $customerId];
        if ($q !== '') {
            $matches = [];
            foreach (array_merge(['name', 'main_customer_number', 'street', 'zip', 'city', 'country_code'], \App\Core\DatabaseSchema::cachedHasColumn($pdo, 'customers', 'tl_match_code') ? ['tl_match_code'] : []) as $field) {
                $matches[] = $field.' LIKE :main_'.$field;
                $params[':main_'.$field] = '%'.$q.'%';
            }
            $matches[] = "'Hauptadresse' LIKE :main_label";
            $params[':main_label'] = '%'.$q.'%';
            $where[] = '('.implode(' OR ', $matches).')';
        }
        $stmt = $pdo->prepare("SELECT id, id AS customer_id, name, name AS customer_name, main_customer_number, street, zip, city, country_code,
            'main' AS address_type, 'Hauptadresse' AS label, 1 AS is_customer_main
            FROM customers WHERE ".implode(' AND ', $where).' LIMIT 1');
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
