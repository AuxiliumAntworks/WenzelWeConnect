<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Paket B-II-a (user decision B8, 2026-11-03): while the legacy owner works on the previous customer pages,
 * every legacy write keeps its tenant values in customer_tenant_relations equal to the customers columns.
 * Payment fields are excluded (owned by the payment rollout), revision stays untouched (it guards the payment
 * form), other tenants' rows are never written. Without legacy owner, relation table or active payment rollout
 * nothing happens, so the rollout adoption is never pre-empted by mirrored rows.
 */
final class TenantLegacyCustomerMirror
{
    private const PAYMENT = ['payment_terms_days', 'invoice_cycle'];

    /** Legacy owner id when mirroring is possible, otherwise null. */
    public static function tenant(PDO $pdo): ?int
    {
        if (!DatabaseSchema::tableExists($pdo, 'tenant_operation_primary') || !DatabaseSchema::tableExists($pdo, 'customer_tenant_relations')) return null;
        if (!(new TenantCustomerPaymentTerms($pdo))->enabled()) return null;
        $tenant = (int)$pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn();
        return $tenant > 0 ? $tenant : null;
    }

    /** Mirrored tenant fields present in both tables. @return list<string> */
    public static function fields(PDO $pdo): array
    {
        $fields = array_diff(TenantCustomerRelation::FIELDS, self::PAYMENT);
        return array_values(array_intersect($fields, array_keys(DatabaseSchema::columns($pdo, 'customers')), array_keys(DatabaseSchema::columns($pdo, 'customer_tenant_relations'))));
    }

    /** Copies the given customers' legacy values; called inside the writer's transaction. */
    public static function sync(PDO $pdo, array $customerIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds), static fn(int $id): bool => $id > 0)));
        if (!$ids || ($tenant = self::tenant($pdo)) === null) return;
        foreach (array_chunk($ids, 500) as $chunk) {
            self::copy($pdo, $tenant, 'c.id IN ('.implode(',', array_fill(0, count($chunk), '?')).')', $chunk);
        }
    }

    /**
     * Rückrichtung (Wenzel-Umschaltung Kunden, 26.11.2026, Entscheidung B8 „beide Speicherorte gleich“): Schreibt der
     * Mandantenweg Mandantenwerte des Bestandsmandanten, werden dieselben Felder in derselben Transaktion nach
     * `customers` übernommen. Bestehende Leser der Altspalten und der Vorwärts-Spiegel bleiben so korrekt.
     * Zahlungsfelder bleiben ausgenommen; für weitere Mandanten geschieht nichts.
     */
    public static function reverse(PDO $pdo, int $tenant, array $customerIds): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $customerIds), static fn(int $id): bool => $id > 0)));
        if (!$ids || self::tenant($pdo) !== $tenant) return;
        if (!$pdo->inTransaction()) throw new \LogicException('Rückspiegel benötigt die Schreibtransaktion.');
        $fields = self::fields($pdo);
        if (!$fields) return;
        $set = implode(',', array_map(static fn(string $f): string => "c.`$f`=r.`$f`", $fields));
        foreach (array_chunk($ids, 500) as $chunk) {
            $pdo->prepare('UPDATE customers c JOIN customer_tenant_relations r ON r.tenant_id=? AND r.customer_id=c.id SET '.$set.' WHERE c.id IN ('.implode(',', array_fill(0, count($chunk), '?')).')')
                ->execute([$tenant, ...$chunk]);
        }
    }

    /** Set-based copy of every missing or differing row (bulk writers, adoption). @return int customers copied */
    public static function syncAll(PDO $pdo): int
    {
        $tenant = self::tenant($pdo);
        if ($tenant === null) return 0;
        $pending = self::pending($pdo, $tenant);
        if ($pending > 0) self::copy($pdo, $tenant, self::differs($pdo), []);
        return $pending;
    }

    /** Customers without relation row or with a differing mirrored value (byte-exact; collations differ). */
    public static function pending(PDO $pdo, int $tenant): int
    {
        $s = $pdo->prepare('SELECT COUNT(*) FROM customers c LEFT JOIN customer_tenant_relations r ON r.tenant_id=? AND r.customer_id=c.id WHERE '.self::differs($pdo));
        $s->execute([$tenant]);
        return (int)$s->fetchColumn();
    }

    private static function differs(PDO $pdo): string
    {
        $fields = self::fields($pdo);
        $equal = array_map(static fn(string $f): string => "BINARY CONCAT(r.`$f`) <=> BINARY CONCAT(c.`$f`)", $fields);
        return '(r.customer_id IS NULL'.($equal ? ' OR NOT ('.implode(' AND ', $equal).')' : '').')';
    }

    private static function copy(PDO $pdo, int $tenant, string $where, array $params): void
    {
        $fields = self::fields($pdo);
        if (!$fields) return;
        $columns = implode(',', array_map(static fn(string $f): string => "`$f`", $fields));
        $select = implode(',', array_map(static fn(string $f): string => "c.`$f`", $fields));
        $update = implode(',', array_map(static fn(string $f): string => "`$f`=VALUES(`$f`)", $fields));
        $join = str_contains($where, 'r.') ? ' LEFT JOIN customer_tenant_relations r ON r.tenant_id='.$tenant.' AND r.customer_id=c.id' : '';
        $pdo->prepare("INSERT INTO customer_tenant_relations(tenant_id,customer_id,$columns) SELECT $tenant,c.id,$select FROM customers c$join WHERE $where ON DUPLICATE KEY UPDATE $update")
            ->execute($params);
    }
}
