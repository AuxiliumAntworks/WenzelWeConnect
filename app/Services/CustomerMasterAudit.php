<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Shared customer master data (customer, contact, address): who changed what in which tenant, with only the
 * changed fields before/after (Paket B-I). Writes into the caller's transaction when one is open. Before
 * migration 480 it does nothing, so the code can be deployed ahead of the migration.
 */
final class CustomerMasterAudit
{
    private const IGNORED = ['updated_at','updated_by','created_at','created_by'];
    private const TABLES = ['customer'=>'customers','contact'=>'customer_contacts','address'=>'customer_addresses'];

    private static ?int $explicitTenant = null;

    /**
     * 28.11.2026 (GM-5, alle Mandanten): Abläufe ohne Arbeitsmandant, die ihren Mandanten kennen (z. B. der
     * Translogica-Import je Lauf), protokollieren unter diesem Mandanten statt unter dem Bestandsmandanten.
     */
    public static function within(int $tenant, callable $callback): mixed
    {
        if ($tenant < 1) throw new \InvalidArgumentException('Ungültiger Protokollmandant.');
        $previous = self::$explicitTenant;
        self::$explicitTenant = $tenant;
        try { return $callback(); } finally { self::$explicitTenant = $previous; }
    }

    /** Explicit tenant of the running process, else the current tenant context, otherwise the legacy owner; null when tenancy is not installed. */
    public static function tenant(PDO $pdo): ?int
    {
        if (self::$explicitTenant !== null) return self::$explicitTenant;
        $context = \App\Tenancy\TenantRequestContext::current();
        if ($context !== null) return \App\Tenancy\TenantRequestContext::tenantId(); // „Verwaltung“ (ZM-2a): no tenant, never 0
        if (!DatabaseSchema::tableExists($pdo, 'tenant_operation_primary')) return null;
        $tenant = (int)$pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn();
        return $tenant > 0 ? $tenant : null;
    }

    /** Row snapshot before a change (FOR UPDATE inside a transaction). @return array<string,mixed>|null */
    public static function snapshot(PDO $pdo, string $entity, int $id): ?array
    {
        if (!self::ready($pdo) || $id < 1) return null;
        $s = $pdo->prepare('SELECT * FROM '.self::TABLES[$entity].' WHERE id=?'.($pdo->inTransaction() ? ' FOR UPDATE' : ''));
        $s->execute([$id]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Changed shared fields between a snapshot and new values. @return array{0:array,1:array} */
    public static function diff(?array $before, array $after): array
    {
        $old = []; $new = [];
        foreach ($after as $key => $value) {
            if (in_array($key, self::IGNORED, true) || !array_key_exists($key, $before ?? [])) continue;
            if ((string)($before[$key] ?? '') !== (string)($value ?? '')) { $old[$key] = $before[$key]; $new[$key] = $value; }
        }
        return [$old, $new];
    }

    public static function created(PDO $pdo, string $entity, int $id, int $customerId, ?int $actor): void
    {
        if (!self::ready($pdo) || $id < 1) return;
        $tenant = self::tenant($pdo);
        if ($entity === 'contact' && $tenant !== null) $pdo->prepare('UPDATE customer_contacts SET created_tenant_id=? WHERE id=? AND created_tenant_id IS NULL')->execute([$tenant, $id]);
        $row = self::snapshot($pdo, $entity, $id) ?? [];
        self::write($pdo, $entity, $id, $customerId, 'create', $tenant, $actor, null, array_diff_key($row, array_flip(self::IGNORED)));
    }

    /** Reads the stored row again after the write, so the log holds exactly what was persisted. */
    public static function updated(PDO $pdo, string $entity, int $id, int $customerId, ?int $actor, ?array $before, string $action = 'update'): void
    {
        if (!self::ready($pdo) || $before === null) return;
        [$old, $new] = self::diff($before, self::snapshot($pdo, $entity, $id) ?? []);
        if ($old === [] && $action === 'update') return;
        self::write($pdo, $entity, $id, $customerId, $action, self::tenant($pdo), $actor, $old, $new);
    }

    /** Hard deletes: the row read before deleting is logged as before-values. */
    public static function deleted(PDO $pdo, string $entity, int $id, int $customerId, ?int $actor, array $before): void
    {
        if (!self::ready($pdo)) return;
        self::write($pdo, $entity, $id, $customerId, 'delete', self::tenant($pdo), $actor, array_diff_key($before, array_flip(self::IGNORED)), null);
    }

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo, 'customer_master_audit');
    }

    private static function write(PDO $pdo, string $entity, int $id, int $customerId, string $action, ?int $tenant, ?int $actor, ?array $before, ?array $after): void
    {
        $pdo->prepare('INSERT INTO customer_master_audit(customer_id,entity,entity_id,action,tenant_id,actor_id,before_json,after_json) VALUES(?,?,?,?,?,?,?,?)')
            ->execute([$customerId, $entity, $id, $action, $tenant, $actor ?: null,
                $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
    }
}
