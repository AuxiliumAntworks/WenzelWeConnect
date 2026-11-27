<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Generic base setup for any tenant (decision B6, offers added 2026-11-03): the five roles, the scopes of customers,
 * offers and tenders (created closed) and the confirmed role standards (offers: as applied live for Wenzel, OP-004). Only missing rows are added; existing tenant values,
 * memberships and releases are never changed. Area release opens the scopes (TenantAreaReleases).
 */
final class TenantBaseSetup
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array{items:list<array{label:string,done:int,total:int}>,complete:bool,version:string} */
    public function state(int $tenant, bool $lock = false): array
    {
        $forUpdate = $lock ? ' FOR UPDATE' : '';
        $roles = $this->rows('SELECT id,code FROM tenant_roles WHERE tenant_id=?'.$forUpdate, [$tenant]);
        $roleIds = array_column($roles, 'id', 'code');
        $scopes = array_column($this->rows('SELECT scope_code FROM tenant_permission_scopes WHERE tenant_id=?'.$forUpdate, [$tenant]), 'scope_code');
        $policies = array_column($this->rows('SELECT scope_code FROM tenant_action_policies WHERE tenant_id=?'.$forUpdate, [$tenant]), 'scope_code');
        $levels = [];
        foreach ($this->rows('SELECT role_id,scope_code FROM tenant_role_permissions WHERE tenant_id=?'.$forUpdate, [$tenant]) as $r) $levels[$r['role_id'].'|'.$r['scope_code']] = true;
        $actions = [];
        foreach ($this->rows("SELECT role_id,action_code FROM tenant_role_action_permissions WHERE tenant_id=? AND scope_code IN ('customers','offers')".$forUpdate, [$tenant]) as $r) $actions[$r['role_id'].'|'.$r['action_code']] = true;
        $offerScopes = [];
        foreach ($this->rows('SELECT role_id FROM tenant_role_offer_scopes WHERE tenant_id=?'.$forUpdate, [$tenant]) as $r) $offerScopes[(int)$r['role_id']] = true;

        $tenderScopes = array_keys(TenantTenderPermissionCatalog::LABELS);
        $customerLevels = 0; $customerActions = 0; $customerActionTotal = 0; $tenderLevels = 0; $tenderTotal = 0; $offerDone = 0; $offerTotal = 0;
        foreach (TenantTenderRoleStandardCatalog::ROLES as $code => $_) {
            $id = $roleIds[$code] ?? null;
            $offerTotal += 2 + count(OfferActionCatalog::LABELS);
            if ($id !== null) {
                $offerDone += (int)isset($levels[$id.'|offers']) + (int)isset($offerScopes[(int)$id]);
                foreach (OfferActionCatalog::LABELS as $key => $_label) $offerDone += (int)isset($actions[$id.'|action.offers.'.$key]);
            }
            if ($id !== null && isset($levels[$id.'|customers'])) $customerLevels++;
            foreach (CustomerActionCatalog::roleActions()[$code] as $action) { $customerActionTotal++; if ($id !== null && isset($actions[$id.'|'.$action])) $customerActions++; }
            foreach (TenantTenderRoleStandardCatalog::LEVELS[$code] as $scope => $_level) { $tenderTotal++; if ($id !== null && isset($levels[$id.'|'.$scope])) $tenderLevels++; }
        }
        $roleCount = count(array_intersect_key($roleIds, TenantTenderRoleStandardCatalog::ROLES));
        $items = [
            ['label'=>'Rollen', 'done'=>$roleCount, 'total'=>count(TenantTenderRoleStandardCatalog::ROLES)],
            ['label'=>'Bereich und Richtlinie Kunden', 'done'=>(int)in_array('customers', $scopes, true) + (int)in_array('customers', $policies, true), 'total'=>2],
            ['label'=>'Bereiche Ausschreibungen', 'done'=>count(array_intersect($tenderScopes, $scopes)), 'total'=>count($tenderScopes)],
            ['label'=>'Rollenstandards Kunden', 'done'=>$customerLevels + $customerActions, 'total'=>count(TenantTenderRoleStandardCatalog::ROLES) + $customerActionTotal],
            ['label'=>'Rollenstandards Ausschreibungen', 'done'=>$tenderLevels, 'total'=>$tenderTotal],
            ['label'=>'Bereich und Richtlinie Angebote', 'done'=>(int)in_array('offers', $scopes, true) + (int)in_array('offers', $policies, true), 'total'=>2],
            ['label'=>'Rollenstandards Angebote', 'done'=>$offerDone, 'total'=>$offerTotal],
        ];
        // Empty warehouse catalog (user decision 2026-11-03): every block editor needs one; maintenance follows with the settings.
        if (\App\Core\DatabaseSchema::tableExists($this->pdo, 'tenant_warehouse_catalogs')) {
            $warehouse = $this->rows('SELECT tenant_id FROM tenant_warehouse_catalogs WHERE tenant_id=?'.$forUpdate, [$tenant]);
            $items[] = ['label'=>'Lagerlogistik-Katalog', 'done'=>count($warehouse), 'total'=>1];
        }
        $complete = array_reduce($items, static fn(bool $c, array $i): bool => $c && $i['done'] === $i['total'], true);
        return ['items'=>$items, 'complete'=>$complete, 'version'=>hash('sha256', json_encode($items, JSON_THROW_ON_ERROR))];
    }

    /** @return array<string,int> number of created rows per kind */
    public function apply(int $actor, int $tenant, string $reason, string $expected): array
    {
        $reason = trim(preg_replace('/\s+/u', ' ', $reason) ?? '');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) throw new InvalidArgumentException('Bitte eine Begründung mit 5 bis 255 Zeichen angeben.');
        $this->pdo->beginTransaction();
        try {
            if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor, true)) throw new DomainException('Die Grundausstattung ist globalen Sysadmins vorbehalten.');
            $s = $this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE'); $s->execute([$tenant]);
            if (!$s->fetchColumn()) throw new DomainException('Mandant nicht gefunden.');
            $before = $this->state($tenant, true);
            if (!hash_equals($before['version'], $expected)) throw new PermissionConflict('Die Grundausstattung wurde inzwischen geändert. Bitte neu laden.');
            if ($before['complete']) throw new PermissionConflict('Die Grundausstattung ist bereits vollständig.');
            $created = ['roles'=>0, 'scopes'=>0, 'policies'=>0, 'role_levels'=>0, 'role_actions'=>0];
            $add = function(string $sql, array $params, string $kind) use (&$created): void { $s = $this->pdo->prepare($sql); $s->execute($params); $created[$kind] += $s->rowCount(); };
            foreach (TenantTenderRoleStandardCatalog::ROLES as $code => $name) $add('INSERT IGNORE INTO tenant_roles(tenant_id,code,name) VALUES(?,?,?)', [$tenant, $code, $name], 'roles');
            foreach (['customers', ...array_keys(TenantTenderPermissionCatalog::LABELS)] as $scope) $add('INSERT IGNORE INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,?,0)', [$tenant, $scope], 'scopes');
            $add("INSERT IGNORE INTO tenant_action_policies(tenant_id,scope_code,is_enabled) VALUES(?,'customers',0)", [$tenant], 'policies');
            $add("INSERT IGNORE INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,'offers',0)", [$tenant], 'scopes');
            // Revenue area (decision 19.11.2026): created disabled, no role rights.
            $add("INSERT IGNORE INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,'revenue',0)", [$tenant], 'scopes');
            // Leads area (decision 25.11.2026): created disabled; enabled by the area release.
            $add("INSERT IGNORE INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,'leads',0)", [$tenant], 'scopes');
            if (\App\Core\DatabaseSchema::tableExists($this->pdo, 'tenant_warehouse_catalogs')) {
                $add("INSERT IGNORE INTO tenant_warehouse_catalogs(tenant_id,values_json,revision) VALUES(?,JSON_OBJECT('locations_json','[]','services_json','[]','module_types_text','','unit_options_text','','storage_types_text',''),1)", [$tenant], 'scopes');
            }
            $add("INSERT IGNORE INTO tenant_action_policies(tenant_id,scope_code,is_enabled) VALUES(?,'offers',0)", [$tenant], 'policies');
            $roleIds = array_column($this->rows('SELECT id,code FROM tenant_roles WHERE tenant_id=?', [$tenant]), 'id', 'code');
            foreach (TenantTenderRoleStandardCatalog::ROLES as $code => $_) {
                $role = (int)$roleIds[$code];
                $add("INSERT IGNORE INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(?,?,'customers',?)", [$tenant, $role, CustomerActionCatalog::ROLE_LEVELS[$code]], 'role_levels');
                foreach (TenantTenderRoleStandardCatalog::LEVELS[$code] as $scope => $level) $add('INSERT IGNORE INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(?,?,?,?)', [$tenant, $role, $scope, $level], 'role_levels');
                foreach (CustomerActionCatalog::roleActions()[$code] as $action) $add("INSERT IGNORE INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES(?,?,'customers',?,1)", [$tenant, $role, $action], 'role_actions');
                // Offers: confirmed standards as applied live for the legacy owner (data tier, object scope, 39 actions).
                $add("INSERT IGNORE INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(?,?,'offers',?)", [$tenant, $role, $code === 'viewer' ? 2 : 3], 'role_levels');
                // Leads (Grundwert 25.11.2026): same level as offers per role.
                $add("INSERT IGNORE INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(?,?,'leads',?)", [$tenant, $role, $code === 'viewer' ? 2 : 3], 'role_levels');
                $add('INSERT IGNORE INTO tenant_role_offer_scopes(tenant_id,role_id,scope_mode,revision) VALUES(?,?,?,1)', [$tenant, $role, in_array($code, ['viewer','sales_external'], true) ? 'all_read' : 'all_write'], 'role_levels');
                foreach (OfferRoleDraftCatalog::proposed($code) as $key => $decision) $add("INSERT IGNORE INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES(?,?,'offers',?,?)", [$tenant, $role, 'action.offers.'.$key, (int)($decision === 'allow')], 'role_actions');
                // Decision W5/W7: separately granted price request actions (own catalog, not part of the 39-action standard).
                foreach (TenantOfferPriceRequestActionCatalog::ROLE_STANDARDS[$code] ?? [] as $key) $add("INSERT IGNORE INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES(?,?,'offers',?,1)", [$tenant, $role, 'action.offers.'.$key], 'role_actions');
                // Decision A2 (26.11.2026): separately granted sales potential actions (own catalog).
                foreach (TenantOfferSalesPotentialActionCatalog::ROLE_STANDARDS[$code] ?? [] as $key) $add("INSERT IGNORE INTO tenant_role_action_permissions(tenant_id,role_id,scope_code,action_code,is_allowed) VALUES(?,?,'offers',?,1)", [$tenant, $role, 'action.offers.'.$key], 'role_actions');
            }
            $after = $this->state($tenant, true);
            if (!$after['complete']) throw new DomainException('Grundausstattung konnte nicht vollständig eingerichtet werden.');
            $this->pdo->prepare("INSERT INTO tenant_area_release_audit(tenant_id,area,actor_id,action,reason,before_json,after_json) VALUES(?,'setup',?,'setup',?,?,?)")
                ->execute([$tenant, $actor, $reason, json_encode($before['items'], JSON_THROW_ON_ERROR), json_encode(['created'=>$created, 'items'=>$after['items']], JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return $created;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    /** @return list<array<string,mixed>> */
    private function rows(string $sql, array $params): array
    {
        $s = $this->pdo->prepare($sql); $s->execute($params);
        return $s->fetchAll(PDO::FETCH_ASSOC);
    }
}
