<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** One-time, auditable initial tender-role assignment. It does not enable tenant access or scopes. */
final class TenantTenderUserRoleAssignment
{
    private const LOCK_NAME = 'weconnect_tenant_tender_user_roles_v1';
    private const PRECEDENCE = [
        'sysadmin' => 'admin',
        'superadmin' => 'admin',
        'sales_internal' => 'sales_internal',
        'sales_external' => 'sales_external',
        'disponent' => 'disponent',
        'viewer' => 'viewer',
    ];

    public function __construct(private readonly PDO $pdo, private readonly string $evidenceParent) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        $foundation = (new TenantTenderRoleStandardInstaller($this->pdo, $this->evidenceParent))->inspect($tenantCode);
        $tenantId = (int)$foundation['tenant']['id'];
        $roles = $foundation['roles']['existing'];
        $roleIds = [];
        foreach (TenantTenderRoleStandardCatalog::ROLES as $code => $_name) {
            if (isset($roles[$code])) {
                $roleIds[$code] = (int)$roles[$code]['id'];
            }
        }

        $users = $this->activeUsers($tenantId, $roleIds);
        $planned = [];
        $problems = [];
        foreach ($users as $user) {
            if ($user['membership_status'] !== 'active') {
                $problems[] = ['user_id'=>$user['id'], 'reason'=>'active_membership_missing'];
                continue;
            }
            $roleCode = $this->targetRole($user['global_roles']);
            if ($roleCode === null || !isset($roleIds[$roleCode])) {
                $problems[] = ['user_id'=>$user['id'], 'reason'=>$roleCode === null ? 'recognized_global_role_missing' : 'tenant_role_missing'];
                continue;
            }
            $planned[$user['id']] = [
                'user_id'=>$user['id'], 'name'=>$user['name'], 'global_roles'=>$user['global_roles'],
                'role_code'=>$roleCode, 'role_id'=>$roleIds[$roleCode],
                'membership_state'=>['status'=>'active', 'revision'=>$user['revision'], 'roles'=>$user['tenant_role_ids']],
            ];
        }

        $assignedRows = $this->assignedRows($tenantId);
        $assignedByUser = [];
        foreach ($assignedRows as $row) {
            $assignedByUser[(int)$row['user_id']][] = (int)$row['role_id'];
        }
        $pending = [];
        $exact = [];
        foreach ($planned as $userId => $entry) {
            $actual = $assignedByUser[$userId] ?? [];
            sort($actual, SORT_NUMERIC);
            if ($actual === []) {
                $pending[] = $entry;
            } elseif ($actual === [$entry['role_id']]) {
                $exact[] = $entry;
            } else {
                $problems[] = ['user_id'=>$userId, 'reason'=>'tenant_role_assignment_conflict', 'actual_role_ids'=>$actual, 'expected_role_id'=>$entry['role_id']];
            }
            unset($assignedByUser[$userId]);
        }
        foreach ($assignedByUser as $userId => $actual) {
            $problems[] = ['user_id'=>$userId, 'reason'=>'assignment_for_unplanned_user', 'actual_role_ids'=>$actual];
        }

        $foundationSafe = (int)$foundation['tenant']['access_enabled'] === 0
            && (bool)$foundation['tenant']['primary']
            && $foundation['tender_assignments']['unassigned'] === 0
            && $foundation['tender_assignments']['owned_by_other'] === 0
            && $foundation['tender_assignments']['owned_by_target'] === $foundation['tender_assignments']['total']
            && (bool)$foundation['catalog']['complete'] && $foundation['catalog']['enabled'] === []
            && (bool)$foundation['roles']['complete'] && (bool)$foundation['permissions']['complete']
            && $foundation['roles']['conflicts'] === [] && $foundation['permissions']['conflicts'] === []
            && $foundation['assignments']['user_overrides'] === 0
            && $foundation['assignments']['administrator_grants'] === 0
            && $foundation['activation']['ready_workspaces'] === 0;

        return [
            'mode'=>'inspect', 'tenant'=>$foundation['tenant'], 'foundation_safe'=>$foundationSafe,
            'active_users'=>count($users), 'planned_users'=>count($planned),
            'pending'=>$pending, 'already_exact'=>$exact, 'problems'=>$problems,
            'role_distribution'=>$this->distribution(array_merge($pending, $exact)),
            'can_apply'=>$foundationSafe && $users !== [] && count($planned) === count($users) && $problems === [],
            'activation'=>['tenant_access'=>0, 'tender_scopes_enabled'=>0, 'workspace_ready'=>0],
        ];
    }

    /** @return array<string,mixed> */
    public function apply(int $actorId, string $tenantCode = 'wenzel'): array
    {
        if (!$this->isSysadmin($actorId)) {
            throw new DomainException('Der Zuordnungslauf benötigt einen aktiven Sysadmin als Audit-Akteur.');
        }
        $this->acquireLock();
        $evidence = null;
        try {
            $preview = $this->inspect($tenantCode);
            if (!$preview['can_apply']) {
                throw new DomainException('Benutzerrollen wegen abweichender Grundlagen oder Zuordnungen nicht verändert.');
            }
            $evidence = $this->createEvidenceDirectory();
            $this->writeJson($evidence.'/preview.json', $preview);
            $created = [];
            $administration = new TenantMembershipAdministration($this->pdo);
            foreach ($preview['pending'] as $entry) {
                $state = $entry['membership_state'];
                $administration->save(
                    $actorId,
                    (int)$preview['tenant']['id'],
                    (int)$entry['user_id'],
                    TenantMembershipAdministration::version($state),
                    'active',
                    [(int)$entry['role_id']]
                );
                $created[] = ['user_id'=>(int)$entry['user_id'], 'role_id'=>(int)$entry['role_id'], 'role_code'=>(string)$entry['role_code']];
            }
            $post = $this->inspect($tenantCode);
            if (!$post['can_apply'] || $post['pending'] !== [] || count($post['already_exact']) !== $post['active_users']) {
                throw new RuntimeException('Die Benutzerrollen konnten nach dem Lauf nicht vollständig nachgewiesen werden.');
            }
            $this->writeJson($evidence.'/created.json', $created);
            $this->writeJson($evidence.'/post-check.json', $post);
            $result = [
                'mode'=>'apply', 'tenant'=>$post['tenant'], 'actor_id'=>$actorId,
                'assignments_created'=>count($created), 'assignments_total'=>$post['active_users'],
                'role_distribution'=>$post['role_distribution'],
                'scopes_enabled'=>0, 'tenant_access_enabled'=>false, 'workspace_released'=>false,
                'evidence_directory'=>$evidence, 'after'=>$post,
            ];
            $this->writeJson($evidence.'/result.json', $result);
            $this->writeManifest($evidence);
            return $result;
        } catch (Throwable $exception) {
            if ($evidence !== null) {
                $this->writeFile($evidence.'/failure.txt', $exception->getMessage().PHP_EOL);
                $this->writeManifest($evidence);
            }
            throw $exception;
        } finally {
            $this->releaseLock();
        }
    }

    /** @param array<string,int> $roleIds @return list<array{id:int,name:string,membership_status:?string,revision:int,global_roles:list<string>,tenant_role_ids:list<int>}> */
    private function activeUsers(int $tenantId, array $roleIds): array
    {
        $statement = $this->pdo->prepare("SELECT u.id,u.name,m.status membership_status,COALESCE(m.revision,0) revision,GROUP_CONCAT(DISTINCT LOWER(CASE WHEN r.code IS NULL OR r.code='' THEN r.name ELSE r.code END) ORDER BY LOWER(CASE WHEN r.code IS NULL OR r.code='' THEN r.name ELSE r.code END) SEPARATOR ',') global_roles FROM users u LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=? LEFT JOIN user_roles ur ON ur.user_id=u.id LEFT JOIN roles r ON r.id=ur.role_id WHERE u.status='active' GROUP BY u.id,u.name,m.status,m.revision ORDER BY u.id");
        $statement->execute([$tenantId]);
        $tenantRoles = $this->assignedRows($tenantId);
        $byUser = [];
        foreach ($tenantRoles as $row) {
            $byUser[(int)$row['user_id']][] = (int)$row['role_id'];
        }
        $users = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $globalRoles = $row['global_roles'] === null || $row['global_roles'] === '' ? [] : explode(',', (string)$row['global_roles']);
            $tenantRoleIds = $byUser[(int)$row['id']] ?? [];
            sort($tenantRoleIds, SORT_NUMERIC);
            $users[] = ['id'=>(int)$row['id'], 'name'=>(string)$row['name'], 'membership_status'=>$row['membership_status'] === null ? null : (string)$row['membership_status'], 'revision'=>(int)$row['revision'], 'global_roles'=>$globalRoles, 'tenant_role_ids'=>$tenantRoleIds];
        }
        return $users;
    }

    /** @return list<array{user_id:int,role_id:int}> */
    private function assignedRows(int $tenantId): array
    {
        $statement = $this->pdo->prepare('SELECT user_id,role_id FROM tenant_user_roles WHERE tenant_id=? ORDER BY user_id,role_id');
        $statement->execute([$tenantId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param list<string> $globalRoles */
    private function targetRole(array $globalRoles): ?string
    {
        foreach (self::PRECEDENCE as $global => $tenant) {
            if (in_array($global, $globalRoles, true)) {
                return $tenant;
            }
        }
        return null;
    }

    /** @param list<array<string,mixed>> $entries @return array<string,int> */
    private function distribution(array $entries): array
    {
        $result = array_fill_keys(array_keys(TenantTenderRoleStandardCatalog::ROLES), 0);
        foreach ($entries as $entry) {
            $result[(string)$entry['role_code']]++;
        }
        return $result;
    }

    private function isSysadmin(int $actorId): bool
    {
        $statement = $this->pdo->prepare("SELECT u.id FROM users u JOIN user_roles ur ON ur.user_id=u.id JOIN roles r ON r.id=ur.role_id WHERE u.id=? AND u.status='active' AND (LOWER(r.code)='sysadmin' OR LOWER(r.name)='sysadmin')");
        $statement->execute([$actorId]);
        return (bool)$statement->fetchColumn();
    }

    private function createEvidenceDirectory(): string
    {
        if (!is_dir($this->evidenceParent) || is_link($this->evidenceParent)) {
            throw new RuntimeException('Privates Nachweisverzeichnis fehlt oder ist ungültig.');
        }
        $directory = rtrim($this->evidenceParent, DIRECTORY_SEPARATOR).'/tenant-tender-user-roles-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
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
        $lines = [];
        foreach (glob($evidence.'/*') ?: [] as $file) {
            if (is_file($file) && basename($file) !== 'manifest.sha256') {
                $lines[basename($file)] = hash_file('sha256', $file).'  '.basename($file);
            }
        }
        ksort($lines);
        $this->writeFile($evidence.'/manifest.sha256', implode(PHP_EOL, $lines).PHP_EOL);
    }

    private function acquireLock(): void
    {
        $statement = $this->pdo->prepare('SELECT GET_LOCK(?,10)');
        $statement->execute([self::LOCK_NAME]);
        if ((int)$statement->fetchColumn() !== 1) {
            throw new RuntimeException('Ausschreibungs-Benutzerrollen-Lock konnte nicht erworben werden.');
        }
    }

    private function releaseLock(): void
    {
        try {
            $statement = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([self::LOCK_NAME]);
        } catch (Throwable) {
        }
    }
}
