<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class CustomerCreationLogService
{
    public function pageData(PDO $pdo, int $requestedPage): array
    {
        $where = "a.event_type = 'customer.created' AND a.entity_type = 'customer'";
        $total = (int)$pdo->query('SELECT COUNT(*) FROM audit_logs a WHERE '.$where)->fetchColumn();
        $pages = max(1, (int)ceil($total / 50));
        $page = max(1, min($requestedPage, $pages));
        $offset = ($page - 1) * 50;
        $rows = $pdo->query('SELECT a.id, a.entity_id, a.user_id, a.created_at, a.new_data,
            c.id AS customer_id, c.name AS customer_name, c.main_customer_number,
            u.name AS creator_name
            FROM audit_logs a
            LEFT JOIN customers c ON c.id = a.entity_id
            LEFT JOIN users u ON u.id = a.user_id
            WHERE '.$where.' ORDER BY a.created_at DESC, a.id DESC LIMIT 50 OFFSET '.$offset)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $snapshot = json_decode((string)($row['new_data'] ?? ''), true);
            $snapshot = is_array($snapshot) ? $snapshot : [];
            $row['customer_name'] = (string)($snapshot['name'] ?? $row['customer_name'] ?? 'Kunde #'.$row['entity_id']);
            $row['main_customer_number'] = (string)($snapshot['main_customer_number'] ?? $row['main_customer_number'] ?? '');
            $row['creator_name'] = (string)($row['creator_name'] ?? ($row['user_id'] ? 'Benutzer #'.$row['user_id'] : 'Unbekannt'));
            unset($row['new_data']);
        }
        unset($row);
        return ['rows'=>$rows, 'total'=>$total, 'page'=>$page, 'pages'=>$pages];
    }
}
