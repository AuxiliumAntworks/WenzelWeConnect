<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Values are always read for an explicit tenant; missing rows use independent factory defaults. */
final class TenantCustomerDefaults
{
    public const KEYS = ['customer_default_payment_terms_days', 'customer_default_invoice_cycle_days'];
    public function __construct(private PDO $pdo) {}

    /** The non-migrated operational application belongs to Wenzel; pilot callers use explicit tenants. */
    public function currentTenant(): int
    {
        if (OfferReadMode::enabled()) {
            return TenantCustomerRelation::context($this->pdo)['tenant'];
        }
        $s = $this->pdo->prepare("SELECT id FROM app_tenants WHERE code='wenzel'");
        $s->execute();
        $tenant = (int)$s->fetchColumn();
        if ($tenant < 1) throw new DomainException('Der Mandant der bisherigen Wenzel-Anwendung fehlt.');
        return $tenant;
    }

    public function contexts(int $actor): array
    {
        if ((new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor)) {
            return $this->pdo->query('SELECT id,code,name FROM app_tenants ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
        }
        return (new TenantAccess($this->pdo))->availableForUser($actor);
    }

    public function authorize(int $actor, int $tenant): void
    {
        foreach ($this->contexts($actor) as $row) if ((int)$row['id'] === $tenant) return;
        throw new DomainException('Kein Zugriff auf diesen Mandanten.');
    }

    public static function validate(array $input): array
    {
        $values = [];
        foreach (self::KEYS as $key) {
            $raw = $input[$key] ?? null;
            if (!is_string($raw) || !preg_match('/^\d+$/D', trim($raw)) || (float)$raw > 3650) {
                throw new InvalidArgumentException('Zahlungsziel und Fakturenlauf müssen ganze Zahlen zwischen 0 und 3650 Tagen sein.');
            }
            $values[$key] = (int)$raw;
        }
        return $values;
    }

    public function load(int $tenant): array
    {
        if ($tenant < 1) throw new DomainException('Bitte zuerst einen freigegebenen Arbeitsmandanten wählen.');
        $s = $this->pdo->prepare('SELECT t.id,d.payment_terms_days,d.invoice_cycle_days,d.revision FROM app_tenants t LEFT JOIN tenant_customer_defaults d ON d.tenant_id=t.id WHERE t.id=?');
        $s->execute([$tenant]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Mandant nicht gefunden.');
        return [self::KEYS[0] => (int)($row['payment_terms_days'] ?? 30), self::KEYS[1] => (int)($row['invoice_cycle_days'] ?? 30), 'revision' => (int)($row['revision'] ?? 0)];
    }

    /** Caller enforces settings.edit; tenant authority is rechecked inside the write transaction. */
    public function save(int $actor, int $tenant, int $revision, array $input): void
    {
        $values = self::validate($input);
        $this->pdo->beginTransaction();
        try {
            $s = $this->pdo->prepare("SELECT t.id FROM app_tenants t JOIN user_tenant_memberships m ON m.tenant_id=t.id JOIN users u ON u.id=m.user_id WHERE t.id=? AND u.id=? AND ".TenantAccess::ACTIVE_MEMBERSHIP_SQL.' FOR UPDATE');
            $s->execute([$tenant, $actor]);
            $member = (bool)$s->fetchColumn();
            if (!$member && !(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor, true)) throw new DomainException('Kein Zugriff auf diesen Mandanten.');
            $s = $this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');
            $s->execute([$tenant]);
            if (!$s->fetchColumn()) throw new DomainException('Mandant nicht gefunden.');
            $before = $this->load($tenant);
            if ($before['revision'] !== $revision) throw new PermissionConflict('Die Standardwerte wurden inzwischen geändert. Bitte neu laden.');
            if ($revision === 0) {
                $s = $this->pdo->prepare('INSERT INTO tenant_customer_defaults (tenant_id,payment_terms_days,invoice_cycle_days,revision) VALUES (?,?,?,1)');
                $s->execute([$tenant, ...array_values($values)]);
            } else {
                $s = $this->pdo->prepare('UPDATE tenant_customer_defaults SET payment_terms_days=?,invoice_cycle_days=?,revision=revision+1 WHERE tenant_id=? AND revision=?');
                $s->execute([...array_values($values), $tenant, $revision]);
                if ($s->rowCount() !== 1) throw new PermissionConflict('Die Standardwerte wurden inzwischen geändert. Bitte neu laden.');
            }
            $s = $this->pdo->prepare('INSERT INTO tenant_customer_defaults_audit (tenant_id,actor_id,before_values,after_values) VALUES (?,?,?,?)');
            $s->execute([$tenant, $actor, json_encode($before, JSON_THROW_ON_ERROR), json_encode($values, JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
