<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Audited Wenzel tender release. Mail delivery stays disabled until its tenant mail profile is ready. */
final class TenantTenderActivation
{
    private const LOCK_NAME = 'weconnect_tenant_tender_activation_v1';
    private const MAIL_SCOPES = ['tenders.delivery', 'tenders.delivery.reconcile'];

    public function __construct(private readonly PDO $pdo, private readonly string $evidenceParent) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        $tenant = $this->tenant($tenantCode);
        $tenantId = (int)$tenant['id'];
        $expectedScopes = array_keys(TenantTenderPermissionCatalog::LABELS);
        $targetScopes = array_values(array_diff($expectedScopes, self::MAIL_SCOPES));

        $scopeStatement = $this->pdo->prepare("SELECT scope_code,is_enabled FROM tenant_permission_scopes WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%') ORDER BY scope_code");
        $scopeStatement->execute([$tenantId]);
        $scopes = [];
        foreach ($scopeStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $scopes[(string)$row['scope_code']] = (int)$row['is_enabled'];
        }
        $missingScopes = array_values(array_diff($expectedScopes, array_keys($scopes)));
        $unexpectedScopes = array_values(array_diff(array_keys($scopes), $expectedScopes));
        $enabledScopes = array_values(array_keys(array_filter($scopes, static fn(int $enabled): bool => $enabled === 1)));
        sort($targetScopes);
        sort($enabledScopes);

        $workspaceStatement = $this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?');
        $workspaceStatement->execute([$tenantId]);
        $workspaceRows = $workspaceStatement->fetchAll(PDO::FETCH_COLUMN);
        $workspacePresent = count($workspaceRows) === 1;
        $workspaceReady = $workspacePresent ? (int)$workspaceRows[0] : 0;

        $tenderStatement = $this->pdo->prepare('SELECT COUNT(*) total,COALESCE(SUM(tenant_id=?),0) owned_by_target,COALESCE(SUM(tenant_id IS NULL),0) unassigned,COALESCE(SUM(tenant_id IS NOT NULL AND tenant_id<>?),0) owned_by_other FROM tenders');
        $tenderStatement->execute([$tenantId, $tenantId]);
        $tenders = array_map('intval', $tenderStatement->fetch(PDO::FETCH_ASSOC) ?: []);

        $roleStatement = $this->pdo->prepare('SELECT id,code,name FROM tenant_roles WHERE tenant_id=? ORDER BY code');
        $roleStatement->execute([$tenantId]);
        $roleIds = [];
        $roleProblems = [];
        foreach ($roleStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $code = (string)$row['code'];
            if (!isset(TenantTenderRoleStandardCatalog::ROLES[$code])) continue;
            $roleIds[$code] = (int)$row['id'];
            if ((string)$row['name'] !== TenantTenderRoleStandardCatalog::ROLES[$code]) {
                $roleProblems[] = ['role'=>$code, 'reason'=>'name_mismatch'];
            }
        }
        foreach (TenantTenderRoleStandardCatalog::ROLES as $code => $_name) {
            if (!isset($roleIds[$code])) $roleProblems[] = ['role'=>$code, 'reason'=>'missing'];
        }

        $permissionStatement = $this->pdo->prepare("SELECT r.code,p.scope_code,p.access_level FROM tenant_role_permissions p JOIN tenant_roles r ON r.tenant_id=p.tenant_id AND r.id=p.role_id WHERE p.tenant_id=? AND (p.scope_code='tenders' OR p.scope_code LIKE 'tenders.%')");
        $permissionStatement->execute([$tenantId]);
        $permissions = [];
        $permissionProblems = [];
        foreach ($permissionStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $roleCode = (string)$row['code'];
            $scopeCode = (string)$row['scope_code'];
            $permissions[$roleCode][$scopeCode] = (int)$row['access_level'];
            if (!isset(TenantTenderRoleStandardCatalog::LEVELS[$roleCode][$scopeCode])) {
                $permissionProblems[] = ['role'=>$roleCode, 'scope'=>$scopeCode, 'reason'=>'unexpected_tender_permission'];
            }
        }
        foreach (TenantTenderRoleStandardCatalog::LEVELS as $role => $levels) {
            foreach ($levels as $scope => $level) {
                $actual = $permissions[$role][$scope] ?? null;
                if ($actual !== $level) $permissionProblems[] = ['role'=>$role, 'scope'=>$scope, 'expected'=>$level, 'actual'=>$actual];
            }
        }

        $membershipStatement = $this->pdo->prepare("SELECT COUNT(*) FROM user_tenant_memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.status='active' AND u.status='active'");
        $membershipStatement->execute([$tenantId]);
        $activeMemberships = (int)$membershipStatement->fetchColumn();
        $assignmentStatement = $this->pdo->prepare("SELECT ur.user_id,COUNT(*) role_count FROM tenant_user_roles ur JOIN user_tenant_memberships m ON m.user_id=ur.user_id AND m.tenant_id=ur.tenant_id AND m.status='active' JOIN users u ON u.id=ur.user_id AND u.status='active' JOIN tenant_roles r ON r.tenant_id=ur.tenant_id AND r.id=ur.role_id WHERE ur.tenant_id=? AND r.code IN ('admin','sales_internal','sales_external','viewer','disponent') GROUP BY ur.user_id HAVING COUNT(*)=1");
        $assignmentStatement->execute([$tenantId]);
        $exactAssignments = count($assignmentStatement->fetchAll(PDO::FETCH_ASSOC));

        $off = (int)$tenant['access_enabled'] === 0 && $workspaceReady === 0 && $enabledScopes === [];
        $on = (int)$tenant['access_enabled'] === 1 && $workspacePresent && $workspaceReady === 1 && $enabledScopes === $targetScopes;
        $foundationSafe = $tenant['primary'] && $tenant['entry_domain'] === 'weconnect.wenzel-logistics.com'
            && ($tenders['total'] ?? 0) > 0 && ($tenders['unassigned'] ?? -1) === 0 && ($tenders['owned_by_other'] ?? -1) === 0
            && ($tenders['owned_by_target'] ?? -1) === ($tenders['total'] ?? -2)
            && $missingScopes === [] && $unexpectedScopes === [] && $roleProblems === [] && $permissionProblems === []
            && $activeMemberships > 0 && $exactAssignments === $activeMemberships && count($workspaceRows) <= 1;

        return [
            'mode'=>'inspect', 'tenant'=>$tenant, 'tenders'=>$tenders,
            'scopes'=>['expected'=>$expectedScopes, 'target_enabled'=>$targetScopes, 'mail_blocked'=>self::MAIL_SCOPES, 'existing'=>$scopes, 'enabled'=>$enabledScopes, 'missing'=>$missingScopes, 'unexpected'=>$unexpectedScopes],
            'roles'=>['ids'=>$roleIds, 'problems'=>$roleProblems],
            'permissions'=>['expected'=>count(TenantTenderRoleStandardCatalog::ROLES) * count($expectedScopes), 'actual'=>array_sum(array_map('count', $permissions)), 'problems'=>$permissionProblems],
            'users'=>['active_memberships'=>$activeMemberships, 'exact_role_assignments'=>$exactAssignments],
            'workspace'=>['present'=>$workspacePresent, 'ready'=>$workspaceReady],
            'state'=>$on ? 'active_without_mail' : ($off ? 'inactive' : 'conflict'),
            'can_apply'=>$foundationSafe && ($off || $on),
        ];
    }

    /** @return array<string,mixed> */
    public function apply(int $actorId, string $tenantCode = 'wenzel'): array
    {
        if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actorId)) {
            throw new DomainException('Die Aktivierung benötigt einen aktiven Sysadmin als Audit-Akteur.');
        }
        $this->acquireLock();
        $evidence = null;
        try {
            $preview = $this->inspect($tenantCode);
            if (!$preview['can_apply']) throw new DomainException('Ausschreibungen wegen unvollständiger oder abweichender Grundlagen nicht aktiviert.');
            $evidence = $this->createEvidenceDirectory();
            $this->writeJson($evidence.'/preview.json', $preview);
            $changed = false;
            if ($preview['state'] === 'inactive') {
                $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
                $this->pdo->beginTransaction();
                $tenant = $this->tenant($tenantCode, true);
                $this->lockState((int)$tenant['id']);
                if (!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actorId, true)) throw new DomainException('Der Audit-Akteur ist nicht mehr als Sysadmin aktiv.');
                $before = $this->inspect($tenantCode);
                if (!$before['can_apply'] || $before['state'] !== 'inactive') throw new DomainException('Der gesperrte Aktivierungsstand hat sich geändert.');
                $this->writeJson($evidence.'/transaction-before.json', $before);

                $tenantId = (int)$tenant['id'];
                $this->pdo->prepare('UPDATE app_tenants SET access_enabled=1,revision=revision+1 WHERE id=? AND access_enabled=0')->execute([$tenantId]);
                $release = $this->pdo->prepare('INSERT INTO tenant_workspace_releases(tenant_id,is_ready) VALUES(?,1) ON DUPLICATE KEY UPDATE is_ready=VALUES(is_ready)');
                $release->execute([$tenantId]);
                $enable = $this->pdo->prepare('UPDATE tenant_permission_scopes SET is_enabled=1 WHERE tenant_id=? AND scope_code=? AND is_enabled=0');
                foreach ($before['scopes']['target_enabled'] as $scope) $enable->execute([$tenantId, $scope]);

                $after = $this->inspect($tenantCode);
                if (!$after['can_apply'] || $after['state'] !== 'active_without_mail') throw new RuntimeException('Aktivierung konnte vor dem Commit nicht vollständig nachgewiesen werden.');
                $auditBefore = ['access_enabled'=>0, 'workspace_ready'=>0, 'enabled_tender_scopes'=>[]];
                $auditAfter = ['access_enabled'=>1, 'workspace_ready'=>1, 'enabled_tender_scopes'=>$after['scopes']['enabled'], 'mail_scopes_disabled'=>self::MAIL_SCOPES, 'operation'=>'tenant_tender_activation_v1'];
                $audit = $this->pdo->prepare('INSERT INTO tenant_registry_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)');
                $audit->execute([$tenantId, $actorId, json_encode($auditBefore, JSON_THROW_ON_ERROR), json_encode($auditAfter, JSON_THROW_ON_ERROR)]);
                $this->writeJson($evidence.'/transaction-after.json', $after);
                $this->writeRollback($evidence, $tenantId, (int)$tenant['revision'] + 1, $actorId, $after['scopes']['target_enabled']);
                $this->pdo->commit();
                $changed = true;
            }
            $post = $this->inspect($tenantCode);
            if (!$post['can_apply'] || $post['state'] !== 'active_without_mail') throw new RuntimeException('Produktive Nachprüfung der Ausschreibungsaktivierung ist fehlgeschlagen.');
            $this->writeJson($evidence.'/post-check.json', $post);
            $result = ['mode'=>'apply', 'changed'=>$changed, 'actor_id'=>$actorId, 'tenant'=>$post['tenant'], 'workspace_ready'=>true, 'enabled_scopes'=>$post['scopes']['enabled'], 'mail_scopes_disabled'=>self::MAIL_SCOPES, 'evidence_directory'=>$evidence, 'after'=>$post];
            $this->writeJson($evidence.'/result.json', $result);
            $this->writeManifest($evidence);
            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            if ($evidence !== null) { $this->writeFile($evidence.'/failure.txt', $exception->getMessage().PHP_EOL); $this->writeManifest($evidence); }
            throw $exception;
        } finally {
            $this->releaseLock();
        }
    }

    /** @return array{id:int,code:string,name:string,entry_domain:?string,access_enabled:int,revision:int,primary:bool} */
    private function tenant(string $code, bool $forUpdate = false): array
    {
        $statement = $this->pdo->prepare('SELECT id,code,name,entry_domain,access_enabled,revision FROM app_tenants WHERE code=?'.($forUpdate ? ' FOR UPDATE' : ''));
        $statement->execute([$code]);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) throw new RuntimeException('Mandantencode ist nicht eindeutig vorhanden: '.$code);
        $primary = $this->pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1'.($forUpdate ? ' FOR UPDATE' : ''))->fetchColumn();
        return ['id'=>(int)$rows[0]['id'], 'code'=>(string)$rows[0]['code'], 'name'=>(string)$rows[0]['name'], 'entry_domain'=>$rows[0]['entry_domain'] === null ? null : (string)$rows[0]['entry_domain'], 'access_enabled'=>(int)$rows[0]['access_enabled'], 'revision'=>(int)$rows[0]['revision'], 'primary'=>$primary !== false && (int)$primary === (int)$rows[0]['id']];
    }

    private function lockState(int $tenantId): void
    {
        $this->pdo->query('SELECT id FROM tenders ORDER BY id FOR UPDATE')->fetchAll();
        foreach (['tenant_permission_scopes','tenant_roles','tenant_role_permissions','tenant_user_roles','user_tenant_memberships','tenant_workspace_releases'] as $table) {
            $statement = $this->pdo->prepare("SELECT * FROM `$table` WHERE tenant_id=? FOR UPDATE");
            $statement->execute([$tenantId]);
            $statement->fetchAll();
        }
    }

    /** @param list<string> $scopes */
    private function writeRollback(string $evidence, int $tenantId, int $revision, int $actorId, array $scopes): void
    {
        $scopeList = implode(',', array_map(fn(string $scope): string => $this->pdo->quote($scope), $scopes));
        $before = $this->pdo->quote(json_encode(['access_enabled'=>1, 'workspace_ready'=>1, 'enabled_tender_scopes'=>$scopes], JSON_THROW_ON_ERROR));
        $after = $this->pdo->quote(json_encode(['access_enabled'=>0, 'workspace_ready'=>0, 'enabled_tender_scopes'=>[], 'operation'=>'tenant_tender_activation_v1_rollback'], JSON_THROW_ON_ERROR));
        $sql = "-- Nur unmittelbar verwenden, wenn noch keine produktiven Ausschreibungs-Workflowdaten erzeugt wurden.\nSTART TRANSACTION;\n"
            ."UPDATE app_tenants SET access_enabled=0,revision=revision+1 WHERE id=$tenantId AND access_enabled=1 AND revision=$revision;\n"
            ."SET @wc_tender_rollback_ok=ROW_COUNT();\n"
            ."UPDATE tenant_workspace_releases SET is_ready=0 WHERE @wc_tender_rollback_ok=1 AND tenant_id=$tenantId AND is_ready=1;\n"
            ."UPDATE tenant_permission_scopes SET is_enabled=0 WHERE @wc_tender_rollback_ok=1 AND tenant_id=$tenantId AND scope_code IN ($scopeList);\n"
            ."INSERT INTO tenant_registry_audit(tenant_id,actor_id,before_values,after_values) SELECT $tenantId,$actorId,$before,$after WHERE @wc_tender_rollback_ok=1;\n"
            ."SELECT IF(@wc_tender_rollback_ok=1,'rollback_applied','rollback_blocked_revision_changed') AS result;\nCOMMIT;\n";
        $this->writeFile($evidence.'/rollback.sql', $sql);
    }

    private function createEvidenceDirectory(): string
    {
        if (!is_dir($this->evidenceParent) || is_link($this->evidenceParent)) throw new RuntimeException('Privates Nachweisverzeichnis fehlt oder ist ungültig.');
        $directory = rtrim($this->evidenceParent, DIRECTORY_SEPARATOR).'/tenant-tender-activation-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
        if (!mkdir($directory, 0700) || !chmod($directory, 0700)) throw new RuntimeException('Nachweisverzeichnis konnte nicht angelegt werden.');
        return $directory;
    }

    private function writeJson(string $path, mixed $value): void { $this->writeFile($path, json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL); }
    private function writeFile(string $path, string $contents): void { if (file_put_contents($path, $contents, LOCK_EX) === false || !chmod($path, 0600)) throw new RuntimeException('Nachweisdatei konnte nicht geschrieben werden: '.basename($path)); }
    private function writeManifest(string $evidence): void
    {
        $lines = [];
        foreach (glob($evidence.'/*') ?: [] as $file) if (is_file($file) && basename($file) !== 'manifest.sha256') $lines[basename($file)] = hash_file('sha256', $file).'  '.basename($file);
        ksort($lines);
        $this->writeFile($evidence.'/manifest.sha256', implode(PHP_EOL, $lines).PHP_EOL);
    }
    private function acquireLock(): void { $statement=$this->pdo->prepare('SELECT GET_LOCK(?,10)'); $statement->execute([self::LOCK_NAME]); if ((int)$statement->fetchColumn() !== 1) throw new RuntimeException('Ausschreibungs-Aktivierungslock konnte nicht erworben werden.'); }
    private function releaseLock(): void { try { $statement=$this->pdo->prepare('SELECT RELEASE_LOCK(?)'); $statement->execute([self::LOCK_NAME]); } catch (Throwable) {} }
}
