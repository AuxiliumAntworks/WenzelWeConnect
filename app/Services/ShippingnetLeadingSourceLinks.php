<?php
declare(strict_types=1);
namespace App\Services;

use PDO;

/**
 * Links of the leading system (Translogica has priority 1, user decision 21.11.2026) that the Shipping.net
 * reconciliation respects: a branch kept by Translogica never receives a Shipping.net number among identical branches.
 */
final class ShippingnetLeadingSourceLinks
{
    /** @return list<int> branch ids with an active Translogica assignment */
    public static function branchIds(PDO $pdo): array
    {
        return array_map('intval',$pdo->query("SELECT DISTINCT customer_address_id FROM customer_external_ids WHERE source='translogica' AND is_active=1 AND customer_address_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
    }
}
