<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Decision Z1 (26.11.2026, package B-II-b customer views): "Zuständigkeit Angebote" maintained directly on the customer
 * page in the tenant path. Changes only the tenant's default processor/sales contact of the customer relation; options
 * are the tenant's internal contacts; the sales contact follows the existing rule (assignment right or currently empty).
 */
final class TenantCustomerOfferContacts
{
    public function __construct(private readonly PDO $pdo) {}

    /** @param array{actor:int,tenant:int} $context */
    public function save(array $context, int $customer, array $input, bool $canManageSales): void
    {
        $actor = (int)$context['actor'];
        $tenant = (int)$context['tenant'];
        if ($actor < 1 || $tenant < 1 || $customer < 1) throw new RuntimeException('Ungültiger Bezug.', 400);
        if ($this->pdo->inTransaction()) throw new \LogicException('Zuständigkeit benötigt eine eigene Schreibtransaktion.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            (new TenantAccess($this->pdo))->requireForUser($actor, $tenant);
            $s = $this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?');
            $s->execute([$tenant]);
            if ((int)$s->fetchColumn() !== 1) throw new RuntimeException('Arbeitsbereich nicht freigegeben.', 403);
            if (!(new CustomerActionPermissionResolver($this->pdo))->resolve($actor, $tenant, 'action.customers.edit')->permissionGranted) {
                throw new RuntimeException('Keine Berechtigung für die Betreuung in diesem Mandanten.', 403);
            }
            $s = $this->pdo->prepare('SELECT * FROM customer_tenant_relations WHERE tenant_id=? AND customer_id=? FOR UPDATE');
            $s->execute([$tenant, $customer]);
            $before = $s->fetch(PDO::FETCH_ASSOC);
            if (!$before) throw new RuntimeException('Das Unternehmen gehört nicht zum aktuellen Mandanten.', 404);
            $relation = new TenantCustomerRelation($this->pdo);
            $values = [];
            $processor = max(0, (int)($input['default_processor_contact_id'] ?? 0));
            if ($processor > 0 && !in_array($processor, array_map(static fn($row) => (int)$row['id'], $relation->contactOptions($tenant, 'processor')), true)
                && $processor !== (int)($before['default_processor_contact_id'] ?? 0)) {
                throw new RuntimeException('Innendienst gehört nicht zum gewählten Mandanten.', 422);
            }
            $values['default_processor_contact_id'] = $processor ?: null;
            $currentSales = (int)($before['default_sales_contact_id'] ?? 0);
            if (array_key_exists('default_sales_contact_id', $input) && ($canManageSales || $currentSales === 0)) {
                $sales = max(0, (int)$input['default_sales_contact_id']);
                if ($sales > 0 && !in_array($sales, array_map(static fn($row) => (int)$row['id'], $relation->contactOptions($tenant, 'sales')), true)
                    && $sales !== $currentSales) {
                    throw new RuntimeException('Kundenbetreuer gehört nicht zum gewählten Mandanten.', 422);
                }
                // Without the assignment right an empty value may be filled, never replaced or removed.
                if ($canManageSales || $sales > 0) $values['default_sales_contact_id'] = $sales ?: null;
            }
            $changed = false;
            foreach ($values as $field => $value) if ((string)($before[$field] ?? '') !== (string)($value ?? '')) $changed = true;
            if ($changed) {
                $sets = [];$params = [];
                foreach ($values as $field => $value) { $sets[] = $field.'=?'; $params[] = $value; }
                array_push($params, $actor, $tenant, $customer);
                $this->pdo->prepare('UPDATE customer_tenant_relations SET '.implode(',', $sets).',updated_by=?,updated_at=NOW(),revision=revision+1 WHERE tenant_id=? AND customer_id=?')
                    ->execute($params);
                TenantLegacyCustomerMirror::reverse($this->pdo, $tenant, [$customer]);
                $after = $relation->row($tenant, $customer);
                $this->pdo->prepare('INSERT INTO customer_tenant_audit(tenant_id,customer_id,actor_id,before_values,after_values) VALUES(?,?,?,?,?)')
                    ->execute([$tenant, $customer, $actor, json_encode([$before], JSON_THROW_ON_ERROR), json_encode([$after], JSON_THROW_ON_ERROR)]);
            }
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }
}
