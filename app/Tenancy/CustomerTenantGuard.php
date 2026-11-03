<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;

/**
 * Tenant customer actions on the customer pages (Paket B-I). On the legacy path (no customer context) nothing
 * changes; in a tenant context the current tenant's customer action right is required in addition to the
 * route's global permission, rechecked live on every request.
 */
final class CustomerTenantGuard
{
    /** @return string|null German denial message, null when allowed or on the legacy path */
    public static function denied(string $action): ?string
    {
        CustomerActionCatalog::requiredLevel($action);
        if (!CustomerReadMode::enabled()) return null;
        $pdo = Database::pdo();
        try { $context = TenantCustomerRelation::context($pdo); }
        catch (\RuntimeException $error) { return $error->getMessage(); }
        if ($context === null) return null;
        $decision = (new CustomerActionPermissionResolver($pdo))->resolve((int)$context['actor'], (int)$context['tenant'], $action);
        return $decision->permissionGranted ? null : 'Diese Kundenaktion ist im aktuellen Mandanten nicht freigegeben.';
    }

    /** For void/never endpoints: answer 403 and stop. */
    public static function require(string $action): void
    {
        $message = self::denied($action);
        if ($message === null) return;
        http_response_code(403);
        header('Cache-Control: no-store');
        exit(\e($message));
    }
}
