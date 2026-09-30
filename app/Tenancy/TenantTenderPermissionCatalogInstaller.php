<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Registers the tender permission catalogue without enabling scopes or granting rights. */
final class TenantTenderPermissionCatalogInstaller
{
    private const LOCK_NAME = 'weconnect_tenant_tender_permission_catalog_v1';

    public function __construct(private readonly PDO $pdo, private readonly string $evidenceParent) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        $tenant = $this->tenant($tenantCode);
        return $this->snapshot($tenant);
    }

    /** @return array<string,mixed> */
    public function apply(string $tenantCode = 'wenzel'): array
    {
        $this->acquireLock();
        $evidence = null;
        try {
            $preview = $this->inspect($tenantCode);
            if (!$preview['can_apply']) {
                throw new DomainException('Rechtekatalog wegen Aktivierung, Fremdzuordnung oder bestehender Ausschreibungsrechte nicht verändert.');
            }
            $evidence = $this->createEvidenceDirectory();
            $this->writeJson($evidence.'/preview.json', $preview);

            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();
            $tenant = $this->tenant($tenantCode, true);
            $this->lockState((int)$tenant['id']);
            $before = $this->snapshot($tenant);
            if (!$before['can_apply']) {
                throw new DomainException('Der gesperrte Datenbestand erfüllt die Bedingungen für den Rechtekatalog nicht mehr.');
            }
            $this->writeJson($evidence.'/transaction-before.json', $before);

            $insert = $this->pdo->prepare('INSERT INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,?,0)');
            $created = [];
            foreach (array_keys(TenantTenderPermissionCatalog::LABELS) as $scope) {
                if (isset($before['catalog']['existing'][$scope])) {
                    continue;
                }
                $insert->execute([(int)$tenant['id'], $scope]);
                if ($insert->rowCount() !== 1) {
                    throw new RuntimeException('Berechtigungsbereich konnte nicht eindeutig angelegt werden: '.$scope);
                }
                $created[] = $scope;
            }

            $after = $this->snapshot($tenant);
            if (!$after['can_apply'] || !$after['catalog']['complete'] || $after['catalog']['enabled'] !== []) {
                throw new RuntimeException('Der Ausschreibungs-Rechtekatalog konnte vor dem Commit nicht sicher verifiziert werden.');
            }
            $this->writeJson($evidence.'/transaction-after.json', $after);
            $this->writeRollback($evidence, (int)$tenant['id'], $created);
            $this->pdo->commit();

            $post = $this->inspect($tenantCode);
            if (!$post['can_apply'] || !$post['catalog']['complete'] || $post['catalog']['enabled'] !== []
                || $post['permissions']['total'] !== 0 || $post['activation']['ready_workspaces'] !== 0) {
                throw new RuntimeException('Nachprüfung meldet eine unerwartete Freigabe oder Rechtezuordnung.');
            }
            $this->writeJson($evidence.'/post-check.json', $post);
            $result = [
                'mode' => 'apply',
                'tenant' => $post['tenant'],
                'catalog_entries_created' => count($created),
                'created_scopes' => $created,
                'catalog_entries_total' => count(TenantTenderPermissionCatalog::LABELS),
                'scopes_enabled' => 0,
                'role_permissions_created' => 0,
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
            'id' => (int)$rows[0]['id'],
            'code' => (string)$rows[0]['code'],
            'name' => (string)$rows[0]['name'],
            'access_enabled' => (int)$rows[0]['access_enabled'],
            'primary' => $primary !== false && (int)$primary === (int)$rows[0]['id'],
        ];
    }

    /** @param array{id:int,code:string,name:string,access_enabled:int,primary:bool} $tenant @return array<string,mixed> */
    private function snapshot(array $tenant): array
    {
        $tenantId = (int)$tenant['id'];
        $scopeStatement = $this->pdo->prepare("SELECT scope_code,is_enabled FROM tenant_permission_scopes WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%') ORDER BY scope_code");
        $scopeStatement->execute([$tenantId]);
        $existing = [];
        foreach ($scopeStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $existing[(string)$row['scope_code']] = (int)$row['is_enabled'];
        }
        $expected = array_keys(TenantTenderPermissionCatalog::LABELS);
        $unexpected = array_values(array_diff(array_keys($existing), $expected));
        $missing = array_values(array_diff($expected, array_keys($existing)));
        $enabled = array_values(array_keys(array_filter($existing, static fn(int $value): bool => $value === 1)));

        $assignment = $this->pdo->prepare('SELECT COUNT(*) total,COALESCE(SUM(tenant_id=?),0) owned_by_target,COALESCE(SUM(tenant_id IS NULL),0) unassigned,COALESCE(SUM(tenant_id IS NOT NULL AND tenant_id<>?),0) owned_by_other FROM tenders');
        $assignment->execute([$tenantId, $tenantId]);
        $assignmentRow = $assignment->fetch(PDO::FETCH_ASSOC);
        $assignments = array_map('intval', $assignmentRow ?: ['total'=>-1,'owned_by_target'=>-1,'unassigned'=>-1,'owned_by_other'=>-1]);

        $permissionCounts = [];
        foreach (['role_permissions'=>'tenant_role_permissions','user_overrides'=>'tenant_user_permission_overrides','administrator_grants'=>'tenant_permission_administrators'] as $key => $table) {
            $statement = $this->pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%')");
            $statement->execute([$tenantId]);
            $permissionCounts[$key] = (int)$statement->fetchColumn();
        }
        $permissionCounts['total'] = array_sum($permissionCounts);
        $workspace = $this->pdo->prepare('SELECT COUNT(*) FROM tenant_workspace_releases WHERE tenant_id=? AND is_ready=1');
        $workspace->execute([$tenantId]);
        $ready = (int)$workspace->fetchColumn();

        $safe = $tenant['primary']
            && $assignments['unassigned'] === 0
            && $assignments['owned_by_other'] === 0
            && $assignments['owned_by_target'] === $assignments['total']
            && $unexpected === []
            && $enabled === []
            && $permissionCounts['total'] === 0
            && $ready === 0;
        return [
            'mode' => 'inspect',
            'tenant' => $tenant,
            'tender_assignments' => $assignments,
            'catalog' => [
                'expected' => TenantTenderPermissionCatalog::LABELS,
                'existing' => $existing,
                'missing' => $missing,
                'unexpected' => $unexpected,
                'enabled' => $enabled,
                'complete' => $missing === [] && $unexpected === [],
            ],
            'permissions' => $permissionCounts,
            'activation' => ['ready_workspaces' => $ready],
            'can_apply' => $safe,
        ];
    }

    private function lockState(int $tenantId): void
    {
        $this->pdo->query('SELECT id FROM tenders ORDER BY id FOR UPDATE')->fetchAll();
        foreach (['tenant_permission_scopes','tenant_role_permissions','tenant_user_permission_overrides','tenant_permission_administrators'] as $table) {
            $statement = $this->pdo->prepare("SELECT tenant_id,scope_code FROM `$table` WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%') ORDER BY scope_code FOR UPDATE");
            $statement->execute([$tenantId]);
            $statement->fetchAll();
        }
        $statement = $this->pdo->prepare('SELECT tenant_id FROM tenant_workspace_releases WHERE tenant_id=? FOR UPDATE');
        $statement->execute([$tenantId]);
        $statement->fetchAll();
    }

    /** @param list<string> $scopes */
    private function writeRollback(string $evidence, int $tenantId, array $scopes): void
    {
        $sql = "-- Entfernt ausschließlich durch diesen Lauf neu angelegte, weiterhin deaktivierte und unbenutzte Katalogeinträge.\nSTART TRANSACTION;\n";
        foreach ($scopes as $scope) {
            $quoted = $this->pdo->quote($scope);
            $sql .= "DELETE FROM tenant_permission_scopes WHERE tenant_id=$tenantId AND scope_code=$quoted AND is_enabled=0"
                ." AND NOT EXISTS(SELECT 1 FROM tenant_role_permissions WHERE tenant_id=$tenantId AND scope_code=$quoted)"
                ." AND NOT EXISTS(SELECT 1 FROM tenant_user_permission_overrides WHERE tenant_id=$tenantId AND scope_code=$quoted)"
                ." AND NOT EXISTS(SELECT 1 FROM tenant_permission_administrators WHERE tenant_id=$tenantId AND scope_code=$quoted);\n";
        }
        $sql .= "COMMIT;\n";
        $this->writeFile($evidence.'/rollback-permission-catalog.sql', $sql);
    }

    private function createEvidenceDirectory(): string
    {
        if (!is_dir($this->evidenceParent) || is_link($this->evidenceParent)) {
            throw new RuntimeException('Privates Nachweisverzeichnis fehlt oder ist ungültig.');
        }
        $directory = rtrim($this->evidenceParent, DIRECTORY_SEPARATOR).'/tenant-tender-permission-catalog-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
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
            throw new RuntimeException('Ausschreibungs-Rechtekatalog-Lock konnte nicht erworben werden.');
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
