<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Selectable record owners of an existing offer (Wenzel path, superadmin owner change).
 *
 * Nutzerauftrag 10.11.2026: Only active users with an active membership in the offer's
 * tenant may become owner. Global sysadmins are not added without membership. The current
 * owner stays listed so an unchanged save keeps the existing value.
 */
final class OfferOwnerCandidates
{
    /** @return list<array<string,mixed>> */
    public static function forOffer(PDO $pdo, array $offer): array
    {
        $ownerId = (int)($offer['created_by'] ?? 0);
        $userColumns = DatabaseSchema::columns($pdo, 'users');
        $columns = ['u.id', 'u.name'];
        foreach (['first_name', 'last_name', 'email', 'status'] as $column) {
            if (isset($userColumns[$column])) $columns[] = 'u.'.$column;
        }
        $active = isset($userColumns['status']) ? 'u.status=\'active\'' : '1=1';
        $tenantId = self::tenantId($pdo, $offer);
        if ($tenantId === null) {
            // Without tenant administration schema there is no membership to filter by.
            if (self::tenancyReady($pdo)) return self::ownerOnly($pdo, $columns, $ownerId);
            $stmt = $pdo->prepare('SELECT '.implode(', ', $columns).' FROM users u WHERE '.$active.' OR u.id=:owner_id ORDER BY u.name, u.id');
            $stmt->execute([':owner_id' => $ownerId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        $stmt = $pdo->prepare('SELECT '.implode(', ', $columns).' FROM users u WHERE u.id=:owner_id OR ('.$active.' AND EXISTS (SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=u.id AND m.tenant_id=:tenant_id AND m.status=\'active\')) ORDER BY u.name, u.id');
        $stmt->execute([':owner_id' => $ownerId, ':tenant_id' => $tenantId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** True when the user may newly become owner of the offer. */
    public static function allows(PDO $pdo, array $offer, int $userId): bool
    {
        if ($userId <= 0) return false;
        $userColumns = DatabaseSchema::columns($pdo, 'users');
        $active = isset($userColumns['status']) ? ' AND u.status=\'active\'' : '';
        $tenantId = self::tenantId($pdo, $offer);
        if ($tenantId === null) {
            if (self::tenancyReady($pdo)) return false;
            $stmt = $pdo->prepare('SELECT 1 FROM users u WHERE u.id=:id'.$active.' LIMIT 1');
            $stmt->execute([':id' => $userId]);
            return (bool)$stmt->fetchColumn();
        }
        $stmt = $pdo->prepare('SELECT 1 FROM users u JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=:tenant_id AND m.status=\'active\' WHERE u.id=:id'.$active.' LIMIT 1');
        $stmt->execute([':tenant_id' => $tenantId, ':id' => $userId]);
        return (bool)$stmt->fetchColumn();
    }

    public static function tenantName(PDO $pdo, array $offer): string
    {
        $tenantId = self::tenantId($pdo, $offer);
        if ($tenantId === null) return '';
        $stmt = $pdo->prepare('SELECT name FROM app_tenants WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $tenantId]);
        return trim((string)($stmt->fetchColumn() ?: ''));
    }

    private static function tenantId(PDO $pdo, array $offer): ?int
    {
        if (!self::tenancyReady($pdo)) return null;
        $tenantId = (int)($offer['tenant_id'] ?? 0);
        return $tenantId > 0 ? $tenantId : null;
    }

    private static function tenancyReady(PDO $pdo): bool
    {
        return DatabaseSchema::hasColumn($pdo, 'offers', 'tenant_id')
            && DatabaseSchema::cachedTableExists($pdo, 'user_tenant_memberships')
            && DatabaseSchema::cachedTableExists($pdo, 'app_tenants');
    }

    /** @param list<string> $columns */
    private static function ownerOnly(PDO $pdo, array $columns, int $ownerId): array
    {
        if ($ownerId <= 0) return [];
        $stmt = $pdo->prepare('SELECT '.implode(', ', $columns).' FROM users u WHERE u.id=:owner_id');
        $stmt->execute([':owner_id' => $ownerId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
