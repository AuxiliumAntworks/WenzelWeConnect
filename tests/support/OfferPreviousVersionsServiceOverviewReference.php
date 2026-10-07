<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use App\Tenancy\LegacyOfferAccess;
use PDO;

final class OfferPreviousVersionsServiceOverviewReference
{
    public function forOffer(PDO $pdo, array $offer): array
    {
        LegacyOfferAccess::requireLegacy();
        $rootId = (int)($offer['version_root_id'] ?? 0) ?: (int)($offer['id'] ?? 0);
        if ($rootId <= 0) { return []; }
        $columns = DatabaseSchema::cachedColumns($pdo, 'offers');
        if (!isset($columns['version_root_id'], $columns['version_number'])) { return []; }
        $where = '(id=:root_id OR version_root_id=:family_id) AND id<>:current_id';
        $params = [':root_id'=>$rootId, ':family_id'=>$rootId, ':current_id'=>(int)$offer['id']];
        if (isset($columns['hidden_at'])) { $where .= ' AND hidden_at IS NULL'; }
        if (isset($columns['tenant_id'])) {
            $where .= ' AND '.(isset($offer['tenant_id']) ? 'tenant_id=:tenant_id' : 'tenant_id IS NULL');
            if (isset($offer['tenant_id'])) { $params[':tenant_id'] = (int)$offer['tenant_id']; }
        }
        $statement = $pdo->prepare('SELECT id,offer_number,title,offer_date,version_number FROM offers WHERE '.$where.' ORDER BY version_number DESC,id DESC');
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
