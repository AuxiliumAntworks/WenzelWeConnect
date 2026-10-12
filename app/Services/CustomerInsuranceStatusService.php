<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Independent customer declarations copied into newly created insurance blocks. */
final class CustomerInsuranceStatusService
{
    public static function forOffer(PDO $pdo, int $offerId, string $blockCode): bool
    {
        $column = match ($blockCode) {
            'surcharge.svs' => 'svs_prohibited_customer',
            'custom.text.lvs_versicherung' => 'lvs_prohibited_customer',
            default => null,
        };
        if ($column === null || !isset(DatabaseSchema::cachedColumns($pdo, 'customers')[$column])) {
            return false;
        }
        $stmt = $pdo->prepare('SELECT c.`'.$column.'` FROM offers o JOIN customers c ON c.id=o.customer_id WHERE o.id=:offer_id LIMIT 1');
        $stmt->execute([':offer_id' => $offerId]);
        return (int)$stmt->fetchColumn() === 1;
    }
}
