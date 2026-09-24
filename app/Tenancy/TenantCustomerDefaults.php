<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Explicit tenant values override the shared base; missing rows inherit it. */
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
            return [['id'=>0,'code'=>'base','name'=>'Grundwert'], ...$this->pdo->query('SELECT id,code,name FROM app_tenants ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC)];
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
        if ($tenant === 0) return $this->base();
        if ($tenant < 0) throw new DomainException('Ungültiger Mandant.');
        $s = $this->pdo->prepare('SELECT t.id,d.* FROM app_tenants t LEFT JOIN tenant_customer_defaults d ON d.tenant_id=t.id WHERE t.id=?');
        $s->execute([$tenant]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Mandant nicht gefunden.');
        $base = $this->base();
        $inherited = !isset($row['revision']) || !empty($row['use_base']);
        return [self::KEYS[0] => $inherited ? $base[self::KEYS[0]] : (int)$row['payment_terms_days'],
            self::KEYS[1] => $inherited ? $base[self::KEYS[1]] : (int)$row['invoice_cycle_days'],
            'revision' => (int)($row['revision'] ?? 0), 'base_revision'=>$base['revision'], 'inherited'=>$inherited];
    }

    private function base(): array
    {
        if (!\App\Core\DatabaseSchema::cachedTableExists($this->pdo, 'customer_default_base')) {
            return [self::KEYS[0]=>30,self::KEYS[1]=>30,'revision'=>0,'base_revision'=>0,'inherited'=>false];
        }
        $row = $this->pdo->query('SELECT * FROM customer_default_base WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Grundwert fehlt. Bitte Migration prüfen.');
        return [self::KEYS[0]=>(int)$row['payment_terms_days'],self::KEYS[1]=>(int)$row['invoice_cycle_days'],
            'revision'=>(int)$row['revision'],'base_revision'=>(int)$row['revision'],'inherited'=>false];
    }

    private function saveBase(int $actor, int $revision, array $values): void
    {
        if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor, true)) throw new DomainException('Nur SYSADMIN darf den Grundwert ändern.');
        $before = $this->base();
        if ($before['revision'] !== $revision) throw new PermissionConflict('Der Grundwert wurde inzwischen geändert. Bitte neu laden.');
        $s = $this->pdo->prepare('UPDATE customer_default_base SET payment_terms_days=?,invoice_cycle_days=?,revision=revision+1 WHERE id=1');
        $s->execute(array_values($values));
        $s = $this->pdo->prepare('INSERT INTO customer_default_base_audit(actor_id,before_values,after_values) VALUES(?,?,?)');
        $s->execute([$actor,json_encode($before,JSON_THROW_ON_ERROR),json_encode($values,JSON_THROW_ON_ERROR)]);
    }

    /** Caller enforces settings.edit; tenant authority is rechecked inside the write transaction. */
    public function save(int $actor, int $tenant, int $revision, array $input, ?int $baseRevision = null, bool $inherit = false): void
    {
        if ($tenant === 0 && $inherit) throw new InvalidArgumentException('Grundwert kann nicht erben.');
        $values = $inherit ? [] : self::validate($input);
        $this->pdo->beginTransaction();
        try {
            $hasBase = \App\Core\DatabaseSchema::cachedTableExists($this->pdo, 'customer_default_base');
            if ($hasBase) {
                $this->pdo->query('SELECT id FROM customer_default_base WHERE id=1 FOR UPDATE')->fetchColumn();
                if ($baseRevision !== null && $this->base()['revision'] !== $baseRevision) throw new PermissionConflict('Der Grundwert wurde inzwischen geändert. Bitte neu laden.');
            } elseif ($tenant === 0 || $inherit) throw new DomainException('Bitte zuerst Migration 348 ausführen.');
            if ($tenant === 0) {
                $this->saveBase($actor, $revision, $values);
                $this->pdo->commit();
                return;
            }
            if ($inherit) $values = array_intersect_key($this->base(), array_flip(self::KEYS));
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
            if ($hasBase) {
                $this->pdo->prepare('UPDATE tenant_customer_defaults SET use_base=? WHERE tenant_id=?')->execute([$inherit ? 1 : 0, $tenant]);
            }
            $values['inherited'] = $inherit;
            $s = $this->pdo->prepare('INSERT INTO tenant_customer_defaults_audit (tenant_id,actor_id,before_values,after_values) VALUES (?,?,?,?)');
            $s->execute([$tenant, $actor, json_encode($before, JSON_THROW_ON_ERROR), json_encode($values, JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
