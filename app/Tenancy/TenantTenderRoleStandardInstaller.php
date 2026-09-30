<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Creates inactive Wenzel tender role defaults without assigning users or enabling scopes. */
final class TenantTenderRoleStandardInstaller
{
    private const LOCK_NAME = 'weconnect_tenant_tender_role_standards_v1';

    public function __construct(private readonly PDO $pdo, private readonly string $evidenceParent) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        if (!TenantTenderRoleStandardCatalog::validate()) {
            throw new RuntimeException('Der Ausschreibungs-Rollenstandard ist intern unvollständig.');
        }
        return $this->snapshot($this->tenant($tenantCode));
    }

    /** @return array<string,mixed> */
    public function apply(int $actorId, string $tenantCode = 'wenzel'): array
    {
        if ($actorId <= 0 || !$this->isSysadmin($actorId)) {
            throw new DomainException('Der Schreiblauf benötigt einen aktiven Sysadmin als Audit-Akteur.');
        }
        $this->acquireLock();
        $evidence = null;
        try {
            $preview = $this->inspect($tenantCode);
            if (!$preview['can_apply']) {
                throw new DomainException('Rollenstandards wegen Aktivierung, Zuordnung oder abweichender Rechte nicht verändert.');
            }
            $evidence = $this->createEvidenceDirectory();
            $this->writeJson($evidence.'/preview.json', $preview);

            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            $tenant = $this->tenant($tenantCode, true);
            $this->lockState((int)$tenant['id']);
            if (!$this->isSysadmin($actorId, true)) {
                throw new DomainException('Der Audit-Akteur ist nicht mehr als Sysadmin aktiv.');
            }
            $before = $this->snapshot($tenant);
            if (!$before['can_apply']) {
                throw new DomainException('Der gesperrte Datenbestand erfüllt die Bedingungen für Rollenstandards nicht mehr.');
            }
            $this->writeJson($evidence.'/transaction-before.json', $before);

            $rolesCreated = [];
            $permissionsCreated = [];
            $roles = $before['roles']['existing'];
            $insertRole = $this->pdo->prepare('INSERT INTO tenant_roles(tenant_id,code,name) VALUES(?,?,?)');
            $findInsertedRole = $this->pdo->prepare('SELECT id,name FROM tenant_roles WHERE tenant_id=? AND code=?');
            foreach (TenantTenderRoleStandardCatalog::ROLES as $code => $name) {
                if (isset($roles[$code])) {
                    continue;
                }
                $insertRole->execute([(int)$tenant['id'], $code, $name]);
                if ($insertRole->rowCount() !== 1) {
                    throw new RuntimeException('Mandantenrolle konnte nicht eindeutig angelegt werden: '.$code);
                }
                $findInsertedRole->execute([(int)$tenant['id'], $code]);
                $insertedRoles = $findInsertedRole->fetchAll(PDO::FETCH_ASSOC);
                $roleId = count($insertedRoles) === 1 ? (int)$insertedRoles[0]['id'] : 0;
                if ($roleId <= 0 || (string)($insertedRoles[0]['name'] ?? '') !== $name) {
                    throw new RuntimeException('Neu angelegte Mandantenrolle konnte nicht sicher gelesen werden: '.$code);
                }
                $roles[$code] = ['id'=>$roleId, 'name'=>$name];
                $rolesCreated[$code] = $roleId;
            }

            $insertPermission = $this->pdo->prepare('INSERT INTO tenant_role_permissions(tenant_id,role_id,scope_code,access_level) VALUES(?,?,?,?)');
            $insertAudit = $this->pdo->prepare('INSERT INTO tenant_permission_audit(actor_id,tenant_id,scope_code,change_type,subject_id,before_level,after_level,occurred_at) VALUES(?,?,?,\'role_default\',?,NULL,?,UTC_TIMESTAMP(6))');
            foreach (TenantTenderRoleStandardCatalog::LEVELS as $roleCode => $levels) {
                $roleId = (int)$roles[$roleCode]['id'];
                foreach ($levels as $scope => $level) {
                    if (isset($before['permissions']['existing'][$roleCode][$scope])) {
                        continue;
                    }
                    $insertPermission->execute([(int)$tenant['id'], $roleId, $scope, $level]);
                    if ($insertPermission->rowCount() !== 1) {
                        throw new RuntimeException('Rollenrecht konnte nicht eindeutig angelegt werden: '.$roleCode.' / '.$scope);
                    }
                    $insertAudit->execute([$actorId, (int)$tenant['id'], $scope, $roleId, $level]);
                    if ($insertAudit->rowCount() !== 1) {
                        throw new RuntimeException('Audit konnte nicht eindeutig angelegt werden: '.$roleCode.' / '.$scope);
                    }
                    $permissionsCreated[] = ['role'=>$roleCode, 'role_id'=>$roleId, 'scope'=>$scope, 'level'=>$level];
                }
            }

            $after = $this->snapshot($tenant);
            if (!$after['can_apply'] || !$after['roles']['complete'] || !$after['permissions']['complete']) {
                throw new RuntimeException('Die Ausschreibungs-Rollenstandards konnten vor dem Commit nicht sicher verifiziert werden.');
            }
            $this->writeJson($evidence.'/transaction-after.json', $after);
            $this->writeRollback($evidence, (int)$tenant['id'], $rolesCreated, $permissionsCreated);
            $this->pdo->commit();

            $post = $this->inspect($tenantCode);
            if (!$post['can_apply'] || !$post['roles']['complete'] || !$post['permissions']['complete']
                || $post['catalog']['enabled'] !== [] || $post['activation']['ready_workspaces'] !== 0
                || $post['assignments']['user_roles'] !== 0 || $post['assignments']['user_overrides'] !== 0
                || $post['assignments']['administrator_grants'] !== 0) {
                throw new RuntimeException('Nachprüfung meldet eine unerwartete Aktivierung oder Benutzerzuordnung.');
            }
            $this->writeJson($evidence.'/post-check.json', $post);
            $result = [
                'mode' => 'apply',
                'tenant' => $post['tenant'],
                'actor_id' => $actorId,
                'roles_created' => count($rolesCreated),
                'created_roles' => $rolesCreated,
                'role_permissions_created' => count($permissionsCreated),
                'role_permissions_total' => count(TenantTenderRoleStandardCatalog::ROLES) * count(TenantTenderPermissionCatalog::LABELS),
                'scopes_enabled' => 0,
                'user_assignments_created' => 0,
                'user_overrides_created' => 0,
                'administrator_grants_created' => 0,
                'workspace_released' => false,
                'evidence_directory' => $evidence,
                'after' => $post,
            ];
            $this->writeJson($evidence.'/result.json', $result);
            $this->writeManifest($evidence);
            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($evidence !== null) {
                $this->writeFile($evidence.'/failure.txt', $exception->getMessage().PHP_EOL);
                $this->writeManifest($evidence);
            }
            throw $exception;
        } finally {
            $this->releaseLock();
        }
    }

    /** @return array{id:int,code:string,name:string,access_enabled:int,primary:bool} */
    private function tenant(string $code, bool $forUpdate = false): array
    {
        $statement = $this->pdo->prepare('SELECT id,code,name,access_enabled FROM app_tenants WHERE code=?'.($forUpdate ? ' FOR UPDATE' : ''));
        $statement->execute([$code]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1 || (int)$rows[0]['id'] <= 0) {
            throw new RuntimeException('Mandantencode ist nicht eindeutig vorhanden: '.$code);
        }
        $primary = $this->pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1'.($forUpdate ? ' FOR UPDATE' : ''))->fetchColumn();
        return [
            'id'=>(int)$rows[0]['id'], 'code'=>(string)$rows[0]['code'], 'name'=>(string)$rows[0]['name'],
            'access_enabled'=>(int)$rows[0]['access_enabled'], 'primary'=>$primary !== false && (int)$primary === (int)$rows[0]['id'],
        ];
    }

    /** @param array{id:int,code:string,name:string,access_enabled:int,primary:bool} $tenant @return array<string,mixed> */
    private function snapshot(array $tenant): array
    {
        $tenantId = (int)$tenant['id'];
        $scopeStatement = $this->pdo->prepare("SELECT scope_code,is_enabled FROM tenant_permission_scopes WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%') ORDER BY scope_code");
        $scopeStatement->execute([$tenantId]);
        $scopes = [];
        foreach ($scopeStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $scopes[(string)$row['scope_code']] = (int)$row['is_enabled'];
        }
        $expectedScopes = array_keys(TenantTenderPermissionCatalog::LABELS);
        $missingScopes = array_values(array_diff($expectedScopes, array_keys($scopes)));
        $unexpectedScopes = array_values(array_diff(array_keys($scopes), $expectedScopes));
        $enabledScopes = array_values(array_keys(array_filter($scopes, static fn(int $value): bool => $value === 1)));

        $roleStatement = $this->pdo->prepare('SELECT id,code,name FROM tenant_roles WHERE tenant_id=? ORDER BY code');
        $roleStatement->execute([$tenantId]);
        $roles = [];
        $roleConflicts = [];
        foreach ($roleStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $code = (string)$row['code'];
            if (!isset(TenantTenderRoleStandardCatalog::ROLES[$code])) {
                continue;
            }
            $roles[$code] = ['id'=>(int)$row['id'], 'name'=>(string)$row['name']];
            if ((string)$row['name'] !== TenantTenderRoleStandardCatalog::ROLES[$code]) {
                $roleConflicts[$code] = ['expected'=>TenantTenderRoleStandardCatalog::ROLES[$code], 'actual'=>(string)$row['name']];
            }
        }
        $missingRoles = array_values(array_diff(array_keys(TenantTenderRoleStandardCatalog::ROLES), array_keys($roles)));

        $permissionStatement = $this->pdo->prepare("SELECT r.code,p.scope_code,p.access_level FROM tenant_role_permissions p JOIN tenant_roles r ON r.tenant_id=p.tenant_id AND r.id=p.role_id WHERE p.tenant_id=? AND (p.scope_code='tenders' OR p.scope_code LIKE 'tenders.%') ORDER BY r.code,p.scope_code");
        $permissionStatement->execute([$tenantId]);
        $permissions = [];
        $permissionConflicts = [];
        foreach ($permissionStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $role = (string)$row['code'];
            $scope = (string)$row['scope_code'];
            $level = (int)$row['access_level'];
            $permissions[$role][$scope] = $level;
            $expected = TenantTenderRoleStandardCatalog::LEVELS[$role][$scope] ?? null;
            if ($expected === null || $expected !== $level) {
                $permissionConflicts[] = ['role'=>$role, 'scope'=>$scope, 'expected'=>$expected, 'actual'=>$level];
            }
        }
        $missingPermissions = [];
        foreach (TenantTenderRoleStandardCatalog::LEVELS as $role => $levels) {
            foreach ($levels as $scope => $level) {
                if (!isset($permissions[$role]) || !array_key_exists($scope, $permissions[$role])) {
                    $missingPermissions[] = ['role'=>$role, 'scope'=>$scope, 'level'=>$level];
                }
            }
        }

        $assignment = $this->pdo->prepare('SELECT COUNT(*) total,COALESCE(SUM(tenant_id=?),0) owned_by_target,COALESCE(SUM(tenant_id IS NULL),0) unassigned,COALESCE(SUM(tenant_id IS NOT NULL AND tenant_id<>?),0) owned_by_other FROM tenders');
        $assignment->execute([$tenantId, $tenantId]);
        $assignmentRow = $assignment->fetch(PDO::FETCH_ASSOC);
        $tenderAssignments = array_map('intval', $assignmentRow ?: ['total'=>-1,'owned_by_target'=>-1,'unassigned'=>-1,'owned_by_other'=>-1]);

        $counts = [];
        foreach (['user_roles'=>'tenant_user_roles','user_overrides'=>'tenant_user_permission_overrides','administrator_grants'=>'tenant_permission_administrators'] as $key => $table) {
            if ($key === 'user_roles') {
                $statement = $this->pdo->prepare("SELECT COUNT(*) FROM tenant_user_roles ur JOIN tenant_roles r ON r.tenant_id=ur.tenant_id AND r.id=ur.role_id WHERE ur.tenant_id=? AND r.code IN ('admin','sales_internal','sales_external','viewer','disponent')");
            } else {
                $statement = $this->pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%')");
            }
            $statement->execute([$tenantId]);
            $counts[$key] = (int)$statement->fetchColumn();
        }
        $workspace = $this->pdo->prepare('SELECT COUNT(*) FROM tenant_workspace_releases WHERE tenant_id=? AND is_ready=1');
        $workspace->execute([$tenantId]);
        $ready = (int)$workspace->fetchColumn();

        $safe = $tenant['primary']
            && $tenderAssignments['unassigned'] === 0 && $tenderAssignments['owned_by_other'] === 0
            && $tenderAssignments['owned_by_target'] === $tenderAssignments['total']
            && $missingScopes === [] && $unexpectedScopes === [] && $enabledScopes === []
            && $roleConflicts === [] && $permissionConflicts === []
            && $counts['user_roles'] === 0 && $counts['user_overrides'] === 0 && $counts['administrator_grants'] === 0
            && $ready === 0;
        return [
            'mode'=>'inspect', 'tenant'=>$tenant, 'tender_assignments'=>$tenderAssignments,
            'catalog'=>['existing'=>$scopes, 'missing'=>$missingScopes, 'unexpected'=>$unexpectedScopes, 'enabled'=>$enabledScopes, 'complete'=>$missingScopes === [] && $unexpectedScopes === []],
            'roles'=>['expected'=>TenantTenderRoleStandardCatalog::ROLES, 'existing'=>$roles, 'missing'=>$missingRoles, 'conflicts'=>$roleConflicts, 'complete'=>$missingRoles === [] && $roleConflicts === []],
            'permissions'=>['expected'=>TenantTenderRoleStandardCatalog::LEVELS, 'existing'=>$permissions, 'missing'=>$missingPermissions, 'conflicts'=>$permissionConflicts, 'complete'=>$missingPermissions === [] && $permissionConflicts === []],
            'assignments'=>$counts, 'activation'=>['ready_workspaces'=>$ready], 'can_apply'=>$safe,
        ];
    }

    private function isSysadmin(int $actorId, bool $lock = false): bool
    {
        $statement = $this->pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.id=? AND u.status='active' AND (LOWER(r.code)='sysadmin' OR LOWER(r.name)='sysadmin')".($lock ? ' FOR UPDATE' : ''));
        $statement->execute([$actorId]);
        return (bool)$statement->fetchColumn();
    }

    private function lockState(int $tenantId): void
    {
        $this->pdo->query('SELECT id FROM tenders ORDER BY id FOR UPDATE')->fetchAll();
        foreach (['tenant_permission_scopes','tenant_roles','tenant_role_permissions','tenant_user_roles','tenant_user_permission_overrides','tenant_permission_administrators','tenant_workspace_releases'] as $table) {
            $statement = $this->pdo->prepare("SELECT * FROM `$table` WHERE tenant_id=? FOR UPDATE");
            $statement->execute([$tenantId]);
            $statement->fetchAll();
        }
    }

    /** @param array<string,int> $rolesCreated @param list<array{role:string,role_id:int,scope:string,level:int}> $permissionsCreated */
    private function writeRollback(string $evidence, int $tenantId, array $rolesCreated, array $permissionsCreated): void
    {
        $sql = "-- Entfernt ausschließlich die durch diesen Lauf angelegten, weiterhin deaktivierten und unzugeordneten Rollenstandards.\nSTART TRANSACTION;\n";
        foreach (array_reverse($permissionsCreated) as $permission) {
            $scope = $this->pdo->quote($permission['scope']);
            $sql .= "DELETE p FROM tenant_role_permissions p JOIN tenant_permission_scopes s ON s.tenant_id=p.tenant_id AND s.scope_code=p.scope_code WHERE p.tenant_id=$tenantId AND p.role_id=".$permission['role_id']." AND p.scope_code=$scope AND p.access_level=".$permission['level']." AND s.is_enabled=0 AND NOT EXISTS(SELECT 1 FROM tenant_user_roles ur WHERE ur.tenant_id=p.tenant_id AND ur.role_id=p.role_id);\n";
        }
        foreach (array_reverse($rolesCreated, true) as $code => $roleId) {
            $quotedCode = $this->pdo->quote($code);
            $sql .= "DELETE FROM tenant_roles WHERE tenant_id=$tenantId AND id=$roleId AND code=$quotedCode AND NOT EXISTS(SELECT 1 FROM tenant_user_roles WHERE tenant_id=$tenantId AND role_id=$roleId) AND NOT EXISTS(SELECT 1 FROM tenant_role_permissions WHERE tenant_id=$tenantId AND role_id=$roleId);\n";
        }
        $sql .= "COMMIT;\n";
        $this->writeFile($evidence.'/rollback-tender-role-standards.sql', $sql);
    }

    private function createEvidenceDirectory(): string
    {
        if (!is_dir($this->evidenceParent) || is_link($this->evidenceParent)) {
            throw new RuntimeException('Privates Nachweisverzeichnis fehlt oder ist ungültig.');
        }
        $directory = rtrim($this->evidenceParent, DIRECTORY_SEPARATOR).'/tenant-tender-role-standards-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
        if (!mkdir($directory, 0700) || !chmod($directory, 0700)) {
            throw new RuntimeException('Nachweisverzeichnis konnte nicht angelegt werden.');
        }
        return $directory;
    }

    private function writeJson(string $path, mixed $value): void
    {
        $this->writeFile($path, json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL);
    }

    private function writeFile(string $path, string $contents): void
    {
        if (file_put_contents($path, $contents, LOCK_EX) === false || !chmod($path, 0600)) {
            throw new RuntimeException('Nachweisdatei konnte nicht geschrieben werden: '.basename($path));
        }
    }

    private function writeManifest(string $evidence): void
    {
        $files = [];
        foreach (glob($evidence.'/*') ?: [] as $file) {
            if (is_file($file) && basename($file) !== 'manifest.sha256') {
                $files[basename($file)] = hash_file('sha256', $file);
            }
        }
        ksort($files);
        $lines = [];
        foreach ($files as $file => $hash) {
            $lines[] = $hash.'  '.$file;
        }
        $this->writeFile($evidence.'/manifest.sha256', implode(PHP_EOL, $lines).PHP_EOL);
    }

    private function acquireLock(): void
    {
        $statement = $this->pdo->prepare('SELECT GET_LOCK(?,10)');
        $statement->execute([self::LOCK_NAME]);
        if ((int)$statement->fetchColumn() !== 1) {
            throw new RuntimeException('Ausschreibungs-Rollenstandard-Lock konnte nicht erworben werden.');
        }
    }

    private function releaseLock(): void
    {
        try {
            $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([self::LOCK_NAME]);
            $statement->fetchColumn();
        } catch (Throwable) {
        }
    }
}
