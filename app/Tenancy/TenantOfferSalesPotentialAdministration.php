<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/**
 * Decision A2 (26.11.2026): explicit sales potential grants per role/user, administered next to the offer actions in the
 * same storage, with own audit. Same delegation, membership and self-management rules as the price request rights.
 */
final class TenantOfferSalesPotentialAdministration
{
    private const AUDIT = 'tenant_sales_potential_action_permission_audit';

    public function __construct(private readonly PDO $pdo) {}

    public function available(): bool
    {
        return \App\Core\DatabaseSchema::tableExists($this->pdo, self::AUDIT);
    }

    public function load(int $actor, int $tenant, string $type, int $subject): array
    {
        self::target($actor, $tenant, $type, $subject);
        if ($this->pdo->inTransaction()) throw new LogicException('Eigene Lesemomentaufnahme erforderlich.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $panel = $this->panel($actor, $tenant, $type, $subject);
            $this->pdo->commit();
            return $panel;
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    public function save(int $actor, int $tenant, string $type, int $subject, string $expected, array $decisions): void
    {
        self::target($actor, $tenant, $type, $subject);
        $keys = array_keys($decisions);$catalog = array_keys(TenantOfferSalesPotentialActionCatalog::LABELS);sort($keys);sort($catalog);
        if ($keys !== $catalog || array_filter($decisions, static fn($value) => !is_string($value) || !in_array($value, ['inherit','allow','deny'], true))) {
            throw new InvalidArgumentException('Alle Umsatzpotenzialfunktionen müssen gültig angegeben sein.');
        }
        if (!preg_match('/^[a-f0-9]{64}$/D', $expected)) throw new InvalidArgumentException('Ungültiger Versionsstand.');
        if ($this->pdo->inTransaction()) throw new LogicException('Eigene Transaktion erforderlich.');
        $this->pdo->beginTransaction();
        try {
            $authority = new TenantAdministrationAuthority($this->pdo);
            $authority->requireScope($actor, $tenant, 'offers', 3);
            $sysadmin = $authority->isSysadmin($actor, true);
            if ($type === 'role') {
                $s = $this->pdo->prepare('SELECT id FROM tenant_roles WHERE tenant_id=? AND id=? FOR UPDATE');
                $s->execute([$tenant, $subject]);
                if (!$s->fetchColumn()) throw new DomainException('Fremde Rolle.');
                $s = $this->pdo->prepare('SELECT user_id FROM tenant_user_roles WHERE tenant_id=? AND role_id=? FOR UPDATE');
            } else {
                $s = $this->pdo->prepare('SELECT user_id FROM user_tenant_memberships WHERE tenant_id=? AND user_id=? FOR UPDATE');
            }
            $s->execute([$tenant, $subject]);$s->fetchAll();
            $panel = $this->panel($actor, $tenant, $type, $subject);
            if ($panel['target']['own']) throw new DomainException('Eigene Rechte und eigene Rollen sind nicht bearbeitbar.');
            if (!hash_equals($panel['version'], $expected)) throw new PermissionConflict('Umsatzpotenzialrechte wurden zwischenzeitlich geändert. Bitte neu laden.');
            $decisions = array_replace($panel['decisions'], $decisions);
            if ($panel['decisions'] === $decisions) { $this->pdo->commit(); return; }
            if ($sysadmin) {
                $this->pdo->prepare("INSERT INTO tenant_action_policies(tenant_id,scope_code,is_enabled) VALUES(?,'offers',0) ON DUPLICATE KEY UPDATE tenant_id=VALUES(tenant_id)")->execute([$tenant]);
            }
            [$table, $column] = self::storage($type);
            foreach ($decisions as $key => $value) {
                $code = 'action.offers.'.$key;
                if ($value === 'inherit') {
                    $this->pdo->prepare("DELETE FROM $table WHERE tenant_id=? AND $column=? AND scope_code='offers' AND action_code=?")->execute([$tenant, $subject, $code]);
                } else {
                    $this->pdo->prepare("INSERT INTO $table (tenant_id,$column,scope_code,action_code,is_allowed) VALUES (?,?,'offers',?,?) ON DUPLICATE KEY UPDATE is_allowed=VALUES(is_allowed)")
                        ->execute([$tenant, $subject, $code, (int)($value === 'allow')]);
                }
            }
            $this->pdo->prepare('INSERT INTO '.self::AUDIT.' (tenant_id,subject_type,subject_id,actor_id,before_decisions,after_decisions,occurred_at) VALUES (?,?,?,?,?,?,UTC_TIMESTAMP(6))')
                ->execute([$tenant, $type, $subject, $actor, json_encode($panel['decisions'], JSON_THROW_ON_ERROR), json_encode($decisions, JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch (Throwable $error) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $error;
        }
    }

    private function panel(int $actor, int $tenant, string $type, int $subject): array
    {
        $base = (new OfferActionAdministration($this->pdo))->load($actor, $tenant, $type, $subject);
        [$table, $column] = self::storage($type);
        $s = $this->pdo->prepare("SELECT action_code,is_allowed FROM $table WHERE tenant_id=? AND $column=? AND scope_code='offers' AND action_code LIKE 'action.offers.sales\\_potential.%'");
        $s->execute([$tenant, $subject]);$values = $s->fetchAll(PDO::FETCH_KEY_PAIR);
        $decisions = [];$effective = [];$resolver = new OfferActionPermissionResolver($this->pdo);
        foreach (TenantOfferSalesPotentialActionCatalog::LABELS as $key => $_label) {
            $value = $values['action.offers.'.$key] ?? null;
            $decisions[$key] = $value === null ? 'inherit' : ((int)$value === 1 ? 'allow' : 'deny');
            if ($type === 'user') $effective[$key] = $resolver->resolve($subject, $tenant, 'action.offers.'.$key)->permissionGranted;
        }
        $s = $this->pdo->prepare('SELECT id,actor_id,before_decisions,after_decisions,occurred_at FROM '.self::AUDIT.' WHERE tenant_id=? AND subject_type=? AND subject_id=? ORDER BY id DESC LIMIT 20');
        $s->execute([$tenant, $type, $subject]);$history = $s->fetchAll(PDO::FETCH_ASSOC);
        $version = hash('sha256', json_encode($decisions, JSON_THROW_ON_ERROR).':'.($history[0]['id'] ?? 0));
        return ['context'=>$base['context'], 'target'=>$base['target']] + compact('decisions', 'effective', 'history', 'version');
    }

    private static function target(int $actor, int $tenant, string $type, int $subject): void
    {
        if (min($actor, $tenant, $subject) < 1 || !in_array($type, ['role','user'], true)) throw new InvalidArgumentException('Ungültiger Umsatzpotenzialrechtebezug.');
    }

    private static function storage(string $type): array
    {
        return $type === 'role' ? ['tenant_role_action_permissions','role_id'] : ['tenant_user_action_overrides','user_id'];
    }
}
