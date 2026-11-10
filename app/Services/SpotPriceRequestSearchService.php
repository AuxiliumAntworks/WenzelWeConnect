<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use RuntimeException;

final class SpotPriceRequestSearchService
{
    public function load(PDO $pdo, int $offerId, string $requestedScope = 'company'): array
    {
        $offer = $pdo->prepare('SELECT o.customer_id, c.name AS customer_name FROM offers o LEFT JOIN customers c ON c.id=o.customer_id WHERE o.id=:id LIMIT 1');
        $offer->execute([':id' => $offerId]);
        $customer = $offer->fetch(PDO::FETCH_ASSOC);
        if (!$customer) {
            throw new RuntimeException('Angebot nicht gefunden.');
        }
        $customerId = (int)($customer['customer_id'] ?? 0);
        $scope = $customerId > 0 && $requestedScope !== 'all' ? 'company' : 'all';
        $where = ["spr.status_code <> 'cancelled'".\App\Tenancy\TenantPriceRequestAccess::scope($pdo)];
        $params = [];
        if ($scope === 'company') {
            // A directly assigned customer takes precedence; legacy requests inherit the offer's customer.
            $where[] = 'COALESCE(NULLIF(spr.customer_id, 0), o.customer_id) = :customer_id';
            $params[':customer_id'] = $customerId;
        }
        $sql = 'SELECT spr.*, o.offer_number, o.title AS offer_title, COALESCE(c_direct.name,c_offer.name) AS customer_name
            FROM spot_price_requests spr
            LEFT JOIN offers o ON o.id=spr.offer_id
            LEFT JOIN customers c_offer ON c_offer.id=o.customer_id
            LEFT JOIN customers c_direct ON c_direct.id=spr.customer_id
            WHERE '.implode(' AND ', $where)."
            ORDER BY CASE WHEN TRIM(COALESCE(spr.dispatcher_price,'')) <> '' THEN 0 ELSE 1 END,
                spr.responded_at DESC, spr.updated_at DESC, spr.created_at DESC, spr.id DESC";
        $statement = $pdo->prepare($sql);
        foreach ($params as $name => $value) {
            $statement->bindValue($name, $value, PDO::PARAM_INT);
        }
        $statement->execute();
        $options = $statement->fetchAll(PDO::FETCH_ASSOC);
        if ($options) {
            $ids = array_column($options, 'id');
            $answers = $pdo->prepare('SELECT d.*, u.name FROM spot_price_request_dispatchers d JOIN users u ON u.id=d.user_id WHERE d.request_id IN ('.implode(',', array_fill(0, count($ids), '?')).') ORDER BY u.name');
            $answers->execute($ids);
            $byRequest = [];
            foreach ($answers->fetchAll(PDO::FETCH_ASSOC) as $answer) { $byRequest[(int)$answer['request_id']][] = $answer; }
            foreach ($options as &$option) { $option['dispatchers'] = $byRequest[(int)$option['id']] ?? []; }
            unset($option);
        }
        return [
            'customerId' => $customerId,
            'customerName' => trim((string)($customer['customer_name'] ?? '')),
            'scope' => $scope,
            'options' => $options,
        ];
    }
}
