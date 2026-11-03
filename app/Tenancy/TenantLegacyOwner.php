<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * The tenant that owns the non-migrated legacy data (tenant_operation_primary). Single place of the deployment
 * bridge: only where that table does not exist yet, the previous code lookup 'wenzel' applies.
 */
final class TenantLegacyOwner
{
    public static function id(PDO $pdo): int
    {
        $id = DatabaseSchema::tableExists($pdo, 'tenant_operation_primary')
            ? (int)$pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn()
            : (int)$pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
        if ($id < 1) throw new DomainException('Der Bestandsmandant der bisherigen Anwendung fehlt.');
        return $id;
    }

    public static function code(PDO $pdo): string
    {
        if (!DatabaseSchema::tableExists($pdo, 'tenant_operation_primary')) return 'wenzel';
        $code = $pdo->query('SELECT t.code FROM tenant_operation_primary p JOIN app_tenants t ON t.id=p.tenant_id WHERE p.id=1')->fetchColumn();
        if (!is_string($code) || $code === '') throw new DomainException('Der Bestandsmandant der bisherigen Anwendung fehlt.');
        return $code;
    }
}
