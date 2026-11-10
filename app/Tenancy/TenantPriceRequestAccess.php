<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Database;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;

/**
 * Paket C-II-b2 (decisions W1, W5–W7, 05.11.2026): price requests in the tenant offer path. A request belongs to one
 * tenant (spot_price_requests.tenant_id; NULL = request of the previous path, i.e. the legacy owner). In the tenant
 * path every read and write needs the request's tenant to be the current workspace tenant and the price request
 * action (view/create/respond) of the actor, rechecked live; dispatchers are members of the tenant with the tenant
 * role "disponent". On the previous path requests of other tenants stay invisible; nothing else changes there.
 */
final class TenantPriceRequestAccess
{
    public const ACTIONS = ['view','create','respond'];

    /** @var array<string,bool> */
    private static array $display = [];
    private static array $owner = [];

    private function __construct(private readonly PDO $pdo, private readonly int $actor, private readonly int $tenant) {}

    /** Tenant path context; null on the previous path. */
    public static function current(): ?self
    {
        if (!LegacyOfferTenantGate::active()) return null;
        $pdo = Database::pdo();
        if (!DatabaseSchema::hasColumn($pdo, 'spot_price_requests', 'tenant_id')) {
            throw new DomainException('Preisanfragen sind im Mandantenbetrieb noch nicht eingerichtet.');
        }
        if (!isset($_SESSION) || !is_array($_SESSION)) throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
        $context = TenantCustomerRelation::context($pdo);
        if (!is_array($context)) throw new DomainException('Bitte den passenden Arbeitsmandanten wählen.');
        return new self($pdo, (int)$context['actor'], (int)$context['tenant']);
    }

    /** HTTP variant of current() + requireAction(): 403 and stop instead of an exception. */
    public static function guard(string $action): ?self
    {
        try {
            $access = self::current();
            $access?->requireAction($action);
            return $access;
        } catch (DomainException $error) {
            self::deny($error->getMessage());
        } catch (\RuntimeException $error) {
            if (!in_array((int)$error->getCode(), [403, 404, 409], true)) throw $error;
            self::deny($error->getMessage());
        }
    }

    public static function deny(string $message): never
    {
        http_response_code(403);
        header('Cache-Control: no-store');
        exit(\e($message));
    }

    /**
     * Visibility condition for "<alias>.tenant_id" on both paths: the current tenant in the tenant path, the legacy
     * owner (including unassigned rows) on the previous path. Empty before migration 487.
     */
    public static function scope(PDO $pdo, string $alias = 'spr'): string
    {
        if (preg_match('/^[a-z_]+$/', $alias) !== 1) throw new \InvalidArgumentException('Ungültiger Tabellenalias.');
        if (!DatabaseSchema::hasColumn($pdo, 'spot_price_requests', 'tenant_id')) return '';
        $owner = self::$owner[spl_object_id($pdo)] ??= TenantLegacyOwner::id($pdo);
        $tenant = LegacyOfferTenantGate::active() ? self::current()->tenant : $owner;
        return ' AND COALESCE('.$alias.'.tenant_id,'.$owner.')='.$tenant;
    }

    /** Previous path: a request of another tenant is refused (exception); tenant path: see request(). */
    public static function requireVisible(PDO $pdo, int $requestId): void
    {
        if ($requestId < 1) return;
        $s = $pdo->prepare('SELECT 1 FROM spot_price_requests spr WHERE spr.id=?'.self::scope($pdo));
        $s->execute([$requestId]);
        if (!$s->fetchColumn()) {
            $exists = $pdo->prepare('SELECT 1 FROM spot_price_requests WHERE id=?');$exists->execute([$requestId]);
            if ($exists->fetchColumn()) throw new DomainException('Preisanfrage gehört nicht zum aktuellen Mandanten.');
        }
    }

    /**
     * HTTP gate for one request on both paths (403 and stop). Previous path: only the visibility of the legacy owner's
     * requests; tenant path: request of the tenant plus action. "participate" = conversation: view and create or respond.
     */
    public static function requireRequest(PDO $pdo, int $id, string $action): void
    {
        try {
            $access = self::current();
            if ($access === null) { self::requireVisible($pdo, $id); return; }
            if ($action === 'participate') {
                $access->request($id, 'view');
                if (!$access->allows('create') && !$access->allows('respond')) throw new DomainException('Diese Preisanfrageaktion ist im aktuellen Mandanten nicht freigegeben.');
                return;
            }
            $access->request($id, $action);
        } catch (DomainException $error) {
            self::deny($error->getMessage());
        }
    }

    /** Display state of controls (same rule as the request gates); true on the previous path, memoised per request. */
    public static function display(string $action): bool
    {
        if (!LegacyOfferTenantGate::active()) return true;
        if (array_key_exists($action, self::$display)) return self::$display[$action];
        try { $allowed = self::current()->allows($action); } catch (DomainException|\RuntimeException) { $allowed = false; }
        return self::$display[$action] = $allowed;
    }

    /** Customer list condition for "<column>": customers blocked/archived for the tenant are not offered (tenant path). */
    public static function customerScope(string $column): string
    {
        if (preg_match('/^[a-z_.]+$/', $column) !== 1) throw new \InvalidArgumentException('Ungültige Kundenspalte.');
        $access = self::current();
        if ($access === null) return '';
        return " AND NOT EXISTS(SELECT 1 FROM customer_tenant_relations price_request_relation WHERE price_request_relation.customer_id=".$column
            ." AND price_request_relation.tenant_id=".$access->tenant." AND price_request_relation.status IN ('archived','blocked'))";
    }

    public function tenant(): int
    {
        return $this->tenant;
    }

    public function allows(string $action): bool
    {
        if (!in_array($action, self::ACTIONS, true)) throw new \InvalidArgumentException('Unbekannte Preisanfrageaktion.');
        try { (new TenantAccess($this->pdo))->requireForUser($this->actor, $this->tenant); }
        catch (DomainException|\RuntimeException) { return false; }
        $s = $this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?');
        $s->execute([$this->tenant]);
        if ((int)$s->fetchColumn() !== 1) return false;
        return (new OfferActionPermissionResolver($this->pdo))->resolve($this->actor, $this->tenant, 'action.offers.price_requests.'.$action)->permissionGranted;
    }

    public function requireAction(string $action): void
    {
        if (!$this->allows($action)) throw new DomainException('Diese Preisanfrageaktion ist im aktuellen Mandanten nicht freigegeben.');
    }

    /** Request of the current tenant with the given action; @return array<string,mixed> */
    public function request(int $id, string $action): array
    {
        $this->requireAction($action);
        $owner = TenantLegacyOwner::id($this->pdo);
        $s = $this->pdo->prepare('SELECT * FROM spot_price_requests WHERE id=? AND COALESCE(tenant_id,?)=?');
        $s->execute([$id, $owner, $this->tenant]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Preisanfrage nicht verfügbar.');
        return $row;
    }

    /** Offer reference of a new or changed request must be an offer of the tenant the actor may view. */
    public function offer(int $offer): void
    {
        if ($offer > 0) (new TenantOfferAccess($this->pdo))->offer($this->actor, $this->tenant, $offer, 'view');
    }

    /** Customer of a quick request must be usable in the tenant's offers. */
    public function customer(int $customer): void
    {
        if ($customer > 0) (new TenantOfferAccess($this->pdo))->customer($this->tenant, $customer);
    }

    /** Decision W1: active members of the tenant with the tenant role "disponent". @return list<array<string,mixed>> */
    public function dispatchers(): array
    {
        $s = $this->pdo->prepare("SELECT DISTINCT u.id,u.name,u.email,u.status,".\App\Services\PersonNameQueryService::columns($this->pdo, 'users', 'u')."
            FROM user_tenant_memberships m JOIN users u ON u.id=m.user_id
            JOIN tenant_user_roles ur ON ur.user_id=m.user_id AND ur.tenant_id=m.tenant_id
            JOIN tenant_roles r ON r.id=ur.role_id AND r.tenant_id=ur.tenant_id AND r.code='disponent'
            WHERE m.tenant_id=? AND m.status='active' AND u.status='active' ORDER BY u.name,u.email LIMIT 200");
        $s->execute([$this->tenant]);
        return $s->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param list<int|string> $ids @return list<int> */
    public function filterDispatchers(array $ids): array
    {
        $allowed = array_flip(array_map(static fn(array $row): int => (int)$row['id'], $this->dispatchers()));
        $result = [];
        foreach ($ids as $id) { $id = (int)$id; if ($id > 0 && isset($allowed[$id])) $result[$id] = $id; }
        return array_values($result);
    }
}
