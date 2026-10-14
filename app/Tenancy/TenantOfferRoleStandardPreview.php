<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use InvalidArgumentException;
use LogicException;
use PDO;

/** Read-only preparation evidence. This class never grants rights or activates a scope. */
final class TenantOfferRoleStandardPreview
{
    public function __construct(private readonly PDO $pdo) {}

    public function run(string $externalMode): array
    {
        if (!in_array($externalMode, ['own', 'all_read', 'all_write'], true)) {
            throw new InvalidArgumentException('Kundenbetreuer-Startwert ausdrücklich angeben.');
        }
        if ($this->pdo->inTransaction()) {
            throw new LogicException('Die Vorschau benötigt eine eigene Nur-Lese-Transaktion.');
        }
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->exec('SET TRANSACTION READ ONLY');
        $this->pdo->beginTransaction();
        try {
            return $this->readInTransaction($externalMode);
        } finally {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
        }
    }

    /** Read the same plan inside the installer's locked transaction; still performs no writes. */
    public function readInTransaction(string $externalMode): array
    {
        if (!in_array($externalMode, ['own', 'all_read', 'all_write'], true)) {
            throw new InvalidArgumentException('Kundenbetreuer-Startwert ausdrücklich angeben.');
        }
        if (!$this->pdo->inTransaction()) throw new LogicException('Bestehende Transaktion erforderlich.');
        $tenants = $this->rows("SELECT id,code,access_enabled FROM app_tenants WHERE code='wenzel'");
        if (count($tenants) !== 1) throw new DomainException('Wenzel ist nicht eindeutig vorhanden.');
        $tenant = $tenants[0];
        $id = (int)$tenant['id'];
        $roles = $this->rows('SELECT id,code,name FROM tenant_roles WHERE tenant_id=? ORDER BY id', [$id]);
        $data = $this->rows("SELECT role_id,access_level FROM tenant_role_permissions WHERE tenant_id=? AND scope_code='offers' ORDER BY role_id", [$id]);
        $actions = $this->rows("SELECT role_id,action_code,is_allowed FROM tenant_role_action_permissions WHERE tenant_id=? AND scope_code='offers' ORDER BY role_id,action_code", [$id]);
        $objects = $this->rows('SELECT role_id,scope_mode,revision FROM tenant_role_offer_scopes WHERE tenant_id=? ORDER BY role_id', [$id]);
        $scope = $this->rows("SELECT is_enabled FROM tenant_permission_scopes WHERE tenant_id=? AND scope_code='offers'", [$id]);
        $policy = $this->rows("SELECT is_enabled FROM tenant_action_policies WHERE tenant_id=? AND scope_code='offers'", [$id]);
        $personalData = $this->rows("SELECT user_id,access_level FROM tenant_user_permission_overrides WHERE tenant_id=? AND scope_code='offers' ORDER BY user_id", [$id]);
        $personalActions = $this->rows("SELECT user_id,action_code,is_allowed FROM tenant_user_action_overrides WHERE tenant_id=? AND scope_code='offers' ORDER BY user_id,action_code", [$id]);
        $assignments = $this->rows('SELECT user_id,role_id FROM tenant_user_roles WHERE tenant_id=? ORDER BY user_id,role_id', [$id]);
        $memberships = $this->rows('SELECT user_id,status FROM user_tenant_memberships WHERE tenant_id=? ORDER BY user_id', [$id]);
        $legacyRoles = $this->rows('SELECT id,code,name FROM roles ORDER BY id');
        $legacyGrants = $this->rows("SELECT DISTINCT rp.role_id,p.code FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.code LIKE 'offers.%' OR p.code IN ('customers.view','customers.notes','backend.access') ORDER BY rp.role_id,p.code");
        $legacyAssignments = $this->rows('SELECT user_id,role_id FROM user_roles ORDER BY user_id,role_id');
        $users = $this->rows('SELECT id,status FROM users ORDER BY id');

        $roleByCode = array_column($roles, null, 'code');
        $levelByRole = array_column($data, 'access_level', 'role_id');
        $objectByRole = array_column($objects, null, 'role_id');
        $actionByRole = [];
        foreach ($actions as $row) $actionByRole[(int)$row['role_id']][$row['action_code']] = (int)$row['is_allowed'];
        $plan = []; $conflicts = []; $missing = ['roles'=>0,'data_levels'=>0,'action_values'=>0,'object_scopes'=>0];
        foreach (OfferRoleDraftCatalog::ROLES as $code => $name) {
            $roleId = isset($roleByCode[$code]) ? (int)$roleByCode[$code]['id'] : null;
            if ($roleId === null) { $missing['roles']++; $conflicts[] = 'missing_role:'.$code; }
            $level = $code === 'viewer' ? 2 : 3;
            $mode = $code === 'sales_external' ? $externalMode : ($code === 'viewer' ? 'all_read' : 'all_write');
            $currentLevel = isset($levelByRole[$roleId]) ? (int)$levelByRole[$roleId] : null;
            $currentMode = $objectByRole[$roleId]['scope_mode'] ?? null;
            if ($currentLevel === null) $missing['data_levels']++;
            elseif ($currentLevel !== $level) $conflicts[] = 'data_level:'.$code;
            if ($currentMode === null) $missing['object_scopes']++;
            elseif ($currentMode !== $mode) $conflicts[] = 'object_scope:'.$code;
            $decisions = OfferRoleDraftCatalog::proposed($code);
            if (array_keys($decisions) !== array_keys(OfferActionCatalog::LABELS)) throw new LogicException('Unvollständiger Aktionsstandard.');
            $matrix = []; $allowed = 0;
            foreach ($decisions as $key => $decision) {
                if (!in_array($decision, ['allow', 'deny'], true)) throw new LogicException('Unbestätigter Aktionsstandard.');
                $action = 'action.offers.'.$key;
                $wanted = (int)($decision === 'allow'); $allowed += $wanted;
                $current = $actionByRole[$roleId][$action] ?? null;
                if ($current === null) $missing['action_values']++;
                elseif ($current !== $wanted) $conflicts[] = 'action:'.$code.':'.$key;
                $matrix[$action] = ['label'=>OfferActionCatalog::LABELS[$key], 'current'=>$current, 'standard'=>$wanted,
                    'change'=>$current === null ? 'insert' : ($current === $wanted ? 'none' : 'conflict')];
            }
            foreach (array_keys($actionByRole[$roleId] ?? []) as $action) {
                if (!isset($matrix[$action])) $conflicts[] = 'unmapped_action:'.$code.':'.$action;
            }
            $plan[$code] = ['role_id'=>$roleId, 'label'=>$name, 'data_level'=>['current'=>$currentLevel,'standard'=>$level],
                'object_scope'=>['current'=>$currentMode,'standard'=>$mode], 'allowed_actions'=>$allowed,
                'actions'=>$matrix, 'assigned_users'=>count(array_filter($assignments, static fn(array $row): bool => $roleId !== null && (int)$row['role_id'] === $roleId))];
        }
        $scopeEnabled = $scope === [] ? null : (int)$scope[0]['is_enabled'];
        $policyEnabled = $policy === [] ? null : (int)$policy[0]['is_enabled'];
        $legacyReport = [];
        foreach ($legacyRoles as $role) {
            $grants = array_values(array_column(array_filter($legacyGrants, static fn(array $row): bool => (int)$row['role_id'] === (int)$role['id']), 'code'));
            $legacyReport[] = ['code'=>$role['code'], 'relevant_stored_permissions'=>$grants,
                'global_sysadmin'=>strtolower($role['code']) === 'sysadmin' || strtolower($role['name']) === 'sysadmin'];
        }
        $cohorts = $this->cohorts($users, $legacyRoles, $legacyAssignments, $roles, $assignments, $memberships, $personalData, $personalActions);
        $snapshot = [$tenant,$roles,$data,$actions,$objects,$scope,$policy,$personalData,$personalActions,$assignments,$memberships,$legacyRoles,$legacyGrants,$legacyAssignments,$users,$externalMode];
        return [
            'mode'=>'read_only', 'tenant'=>$tenant, 'external_scope_standard'=>$externalMode,
            'snapshot_sha256'=>hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
            'activation'=>['offer_scope_enabled'=>$scopeEnabled,'offer_action_policy_enabled'=>$policyEnabled],
            'inactive_preparation_possible'=>$conflicts === [] && $scopeEnabled !== 1 && $policyEnabled !== 1,
            'missing'=>$missing, 'conflicts'=>$conflicts, 'roles'=>$plan,
            'personal_overrides'=>['data_rows'=>count($personalData),'action_rows'=>count($personalActions)],
            'legacy_roles'=>$legacyReport, 'user_cohorts'=>$cohorts,
            'limits'=>['No effective permission or operational approval is inferred from this plan.',
                'Legacy permission names are stored grants, not complete route or business authorization.',
                'Multiple roles, personal overrides, active account/membership, object scope and workflow conditions remain separate.',
                'Global active Sysadmin authority must use SysadminAccess; no membership or grants are to be added.',
                'Existing roles and user assignments must not be copied or replaced by this preparation.'],
        ];
    }

    private function rows(string $sql, array $params = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Summarize actual combinations without disclosing names, emails or user IDs. */
    private function cohorts(array $users, array $globalRoles, array $globalAssignments, array $tenantRoles, array $assignments, array $memberships, array $data, array $actions): array
    {
        $globalCodes = array_column($globalRoles, 'code', 'id');
        $tenantCodes = array_column($tenantRoles, 'code', 'id');
        $membershipByUser = array_column($memberships, 'status', 'user_id');
        $global = []; $local = []; $overrides = [];
        foreach ($globalAssignments as $row) $global[(int)$row['user_id']][] = $globalCodes[$row['role_id']] ?? '<missing-role>';
        foreach ($assignments as $row) $local[(int)$row['user_id']][] = $tenantCodes[$row['role_id']] ?? '<missing-role>';
        foreach (array_merge($data, $actions) as $row) $overrides[(int)$row['user_id']] = true;
        $cohorts = [];
        foreach ($users as $user) {
            $id = (int)$user['id']; $old = $global[$id] ?? []; $new = $local[$id] ?? [];
            sort($old); sort($new);
            $cohort = ['account_status'=>$user['status'],'membership'=>$membershipByUser[$id] ?? null,
                'legacy_roles'=>$old,'tenant_roles'=>$new,'has_personal_offer_override'=>isset($overrides[$id])];
            $key = json_encode($cohort, JSON_THROW_ON_ERROR);
            if (!isset($cohorts[$key])) $cohorts[$key] = $cohort + ['users'=>0];
            $cohorts[$key]['users']++;
        }
        ksort($cohorts);
        return array_values($cohorts);
    }
}
