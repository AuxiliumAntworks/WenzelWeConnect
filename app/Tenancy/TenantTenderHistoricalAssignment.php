<?php
declare(strict_types=1);

namespace App\Tenancy;

use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Assigns the legacy single-tenant tender inventory to Wenzel without enabling tender operations. */
final class TenantTenderHistoricalAssignment
{
    private const LOCK_NAME = 'weconnect_tenant_tender_historical_assignment_v1';
    private const WORKFLOW_TABLES = [
        'tenant_tender_write_audit',
        'tenant_tender_document_writes',
        'tenant_tender_document_removals',
        'tenant_tender_document_versions',
        'tenant_tender_request_writes',
        'tenant_tender_request_changes',
        'tenant_tender_reply_documents',
        'tenant_tender_approvals',
        'tenant_tender_approval_decisions',
        'tenant_tender_submissions',
        'tenant_tender_results',
        'tenant_tender_submission_withdrawals',
        'tenant_tender_result_withdrawals',
        'tenant_tender_archives',
        'tenant_tender_deliveries',
        'tenant_tender_public_links',
        'tenant_tender_public_link_accesses',
    ];

    public function __construct(
        private readonly PDO $pdo,
        private readonly TenantTenderRolloutCheck $check,
        private readonly string $evidenceParent
    ) {}

    /** @return array<string,mixed> */
    public function inspect(string $tenantCode = 'wenzel'): array
    {
        $tenant = $this->tenant($tenantCode);
        return $this->snapshot($tenant, $this->check->run());
    }

    /** @return array<string,mixed> */
    public function apply(string $tenantCode = 'wenzel'): array
    {
        $this->acquireLock();
        $evidence = null;
        try {
            $preview = $this->inspect($tenantCode);
            if (!$preview['can_apply']) {
                throw new DomainException('Bestandszuordnung wegen Konflikten, Aktivierungsdaten oder abweichender Struktur abgebrochen.');
            }

            $evidence = $this->createEvidenceDirectory();
            $this->writeJson($evidence.'/preview.json', $preview);
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $this->pdo->beginTransaction();

            $tenant = $this->tenant($tenantCode, true);
            $this->lockOperationalState();
            $before = $this->transactionSnapshot($tenant);
            if (!$before['can_apply']) {
                throw new DomainException('Der gesperrte Datenbestand erfüllt die Übernahmebedingungen nicht mehr.');
            }

            $backup = $this->backupTenderRows($evidence);
            if ($backup['row_count'] !== $before['counts']['total']
                || !hash_equals($backup['non_tenant_sha256'], $before['hashes']['non_tenant_sha256'])
                || !hash_equals($backup['full_sha256'], $before['hashes']['full_sha256'])) {
                throw new RuntimeException('Ausschreibungssicherung stimmt nicht mit dem gesperrten Ausgangsstand überein.');
            }
            $this->writeJson($evidence.'/transaction-before.json', $before);

            $assignableIds = $this->pdo->query('SELECT id FROM tenders WHERE tenant_id IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
            $assignableIds = array_values(array_map('intval', $assignableIds));
            $statement = $this->pdo->prepare('UPDATE tenders SET tenant_id=? WHERE tenant_id IS NULL');
            $statement->execute([(int)$tenant['id']]);
            $updated = $statement->rowCount();
            if ($updated !== count($assignableIds)) {
                throw new RuntimeException('Die Zahl der zugeordneten Ausschreibungen weicht von der gesperrten Vorschau ab.');
            }

            $after = $this->transactionSnapshot($tenant);
            if (!$after['can_apply']
                || $after['counts']['unassigned'] !== 0
                || $after['counts']['owned_by_target'] !== $after['counts']['total']
                || $after['counts']['owned_by_other'] !== 0
                || !hash_equals($before['hashes']['non_tenant_sha256'], $after['hashes']['non_tenant_sha256'])) {
                throw new RuntimeException('Bestandszuordnung konnte vor dem Commit nicht vollständig verifiziert werden.');
            }

            $this->writeRollback($evidence, (int)$tenant['id'], $assignableIds);
            $this->writeJson($evidence.'/transaction-after.json', $after);
            $this->pdo->commit();

            $postCheck = $this->inspect($tenantCode);
            if (!$postCheck['can_apply']
                || $postCheck['counts']['unassigned'] !== 0
                || $postCheck['counts']['owned_by_target'] !== $postCheck['counts']['total']
                || $postCheck['counts']['owned_by_other'] !== 0
                || $postCheck['safety']['workflow_rows'] !== 0
                || $postCheck['safety']['ready_workspaces'] !== 0
                || $postCheck['safety']['enabled_tender_scopes'] !== 0
                || !hash_equals($before['hashes']['non_tenant_sha256'], $postCheck['hashes']['non_tenant_sha256'])) {
                throw new RuntimeException('Nachprüfung meldet einen unerwarteten Zuordnungs- oder Aktivierungsstand.');
            }
            $this->writeJson($evidence.'/post-check.json', $postCheck);
            $result = [
                'mode' => 'apply',
                'tenant' => $postCheck['tenant'],
                'assigned' => $updated,
                'assigned_ids' => $assignableIds,
                'non_tenant_data_preserved' => true,
                'non_tenant_sha256' => $postCheck['hashes']['non_tenant_sha256'],
                'evidence_directory' => $evidence,
                'before' => $before,
                'after' => $postCheck,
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
        $sql = 'SELECT id,code,name,access_enabled FROM app_tenants WHERE code=?'.($forUpdate ? ' FOR UPDATE' : '');
        $statement = $this->pdo->prepare($sql);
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

    /** @param array{id:int,code:string,name:string,access_enabled:int,primary:bool} $tenant
     *  @param array<string,mixed> $schema
     *  @return array<string,mixed>
     */
    private function snapshot(array $tenant, array $schema): array
    {
        $counts = $this->assignmentCounts((int)$tenant['id']);
        $hashes = $this->tenderHashes();
        $workflow = $this->workflowRows($schema);
        $activation = $schema['activation'];
        $coverage = $schema['shared_customer_coverage'];
        $safety = [
            'schema_compatible' => (bool)$schema['schema_compatible'],
            'primary_tenant_matches' => (bool)$tenant['primary'],
            'shared_customer_orphans' => (int)($coverage['orphaned'] ?? -1),
            'ready_workspaces' => (int)($activation['ready_workspaces'] ?? -1),
            'enabled_tender_scopes' => (int)($activation['enabled_tender_scopes'] ?? -1),
            'workflow_rows' => array_sum($workflow),
            'workflow_tables' => $workflow,
        ];
        $canApply = $safety['schema_compatible']
            && $safety['primary_tenant_matches']
            && $safety['shared_customer_orphans'] === 0
            && $safety['ready_workspaces'] === 0
            && $safety['enabled_tender_scopes'] === 0
            && $safety['workflow_rows'] === 0
            && $counts['owned_by_other'] === 0
            && $counts['total'] === $counts['owned_by_target'] + $counts['unassigned'];
        return [
            'mode' => 'inspect',
            'tenant' => $tenant,
            'counts' => $counts,
            'hashes' => $hashes,
            'safety' => $safety,
            'can_apply' => $canApply,
        ];
    }

    /** @param array{id:int,code:string,name:string,access_enabled:int,primary:bool} $tenant
     *  @return array<string,mixed>
     */
    private function transactionSnapshot(array $tenant): array
    {
        $counts = $this->assignmentCounts((int)$tenant['id']);
        $workflow = $this->workflowRowsFromDatabase();
        $customerOrphans = (int)$this->pdo->query('SELECT COUNT(*) FROM tenders t LEFT JOIN customers c ON c.id=t.customer_id WHERE c.id IS NULL')->fetchColumn();
        $ready = (int)$this->pdo->query('SELECT COUNT(*) FROM tenant_workspace_releases WHERE is_ready=1')->fetchColumn();
        $scopes = (int)$this->pdo->query("SELECT COUNT(*) FROM tenant_permission_scopes WHERE scope_code LIKE 'tenders%' AND is_enabled=1")->fetchColumn();
        $safety = [
            'primary_tenant_matches' => (bool)$tenant['primary'],
            'shared_customer_orphans' => $customerOrphans,
            'ready_workspaces' => $ready,
            'enabled_tender_scopes' => $scopes,
            'workflow_rows' => array_sum($workflow),
            'workflow_tables' => $workflow,
        ];
        return [
            'tenant' => $tenant,
            'counts' => $counts,
            'hashes' => $this->tenderHashes(),
            'safety' => $safety,
            'can_apply' => $safety['primary_tenant_matches']
                && $customerOrphans === 0
                && $ready === 0
                && $scopes === 0
                && $safety['workflow_rows'] === 0
                && $counts['owned_by_other'] === 0
                && $counts['total'] === $counts['owned_by_target'] + $counts['unassigned'],
        ];
    }

    /** @return array{total:int,owned_by_target:int,unassigned:int,owned_by_other:int,other_tenants:list<array<string,mixed>>} */
    private function assignmentCounts(int $tenantId): array
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) total,COALESCE(SUM(tenant_id=?),0) owned_by_target,COALESCE(SUM(tenant_id IS NULL),0) unassigned,COALESCE(SUM(tenant_id IS NOT NULL AND tenant_id<>?),0) owned_by_other FROM tenders');
        $statement->execute([$tenantId, $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $other = $this->pdo->prepare('SELECT tenant_id,COUNT(*) count FROM tenders WHERE tenant_id IS NOT NULL AND tenant_id<>? GROUP BY tenant_id ORDER BY tenant_id');
        $other->execute([$tenantId]);
        return [
            'total' => (int)$row['total'],
            'owned_by_target' => (int)$row['owned_by_target'],
            'unassigned' => (int)$row['unassigned'],
            'owned_by_other' => (int)$row['owned_by_other'],
            'other_tenants' => $other->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /** @return array{columns:list<string>,full_sha256:string,non_tenant_sha256:string,row_count:int,rows?:list<array<string,mixed>>} */
    private function tenderHashes(bool $withRows = false): array
    {
        $columns = $this->pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tenders' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
        $columns = array_values(array_map('strval', $columns));
        if ($columns === [] || !in_array('id', $columns, true) || !in_array('tenant_id', $columns, true)) {
            throw new RuntimeException('Ausschreibungsspalten sind für die Bestandszuordnung unvollständig.');
        }
        $quoted = implode(',', array_map(static fn(string $column): string => '`'.str_replace('`', '``', $column).'`', $columns));
        $rows = $this->pdo->query('SELECT '.$quoted.' FROM tenders ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $nonTenantRows = [];
        foreach ($rows as $row) {
            unset($row['tenant_id']);
            $nonTenantRows[] = $row;
        }
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;
        $result = [
            'columns' => $columns,
            'full_sha256' => hash('sha256', json_encode($rows, $flags)),
            'non_tenant_sha256' => hash('sha256', json_encode($nonTenantRows, $flags)),
            'row_count' => count($rows),
        ];
        if ($withRows) {
            $result['rows'] = $rows;
        }
        return $result;
    }

    /** @param array<string,mixed> $schema @return array<string,int> */
    private function workflowRows(array $schema): array
    {
        $rows = [];
        foreach ($schema['tables'] as $table => $state) {
            $rows[(string)$table] = (int)($state['rows'] ?? -1);
        }
        return $rows;
    }

    /** @return array<string,int> */
    private function workflowRowsFromDatabase(): array
    {
        $rows = [];
        foreach (self::WORKFLOW_TABLES as $table) {
            $rows[$table] = (int)$this->pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
        }
        return $rows;
    }

    private function lockOperationalState(): void
    {
        $this->pdo->query('SELECT id FROM tenders ORDER BY id FOR UPDATE')->fetchAll();
        $this->pdo->query('SELECT tenant_id FROM tenant_workspace_releases ORDER BY tenant_id FOR UPDATE')->fetchAll();
        $this->pdo->query("SELECT tenant_id,scope_code FROM tenant_permission_scopes WHERE scope_code LIKE 'tenders%' ORDER BY tenant_id,scope_code FOR UPDATE")->fetchAll();
    }

    /** @return array{columns:list<string>,full_sha256:string,non_tenant_sha256:string,row_count:int} */
    private function backupTenderRows(string $evidence): array
    {
        $snapshot = $this->tenderHashes(true);
        $rows = $snapshot['rows'] ?? [];
        $this->writeJson($evidence.'/tenders-before.json', $rows);
        $sql = "SET NAMES utf8mb4;\nSTART TRANSACTION;\n";
        foreach ($rows as $row) {
            $sql .= 'UPDATE `tenders` SET `tenant_id`='.(($row['tenant_id'] ?? null) === null ? 'NULL' : (int)$row['tenant_id']).' WHERE `id`='.(int)$row['id'].';'.PHP_EOL;
        }
        $sql .= "COMMIT;\n";
        $this->writeFile($evidence.'/tenant-assignments-before.sql', $sql);
        unset($snapshot['rows']);
        return $snapshot;
    }

    /** @param list<int> $ids */
    private function writeRollback(string $evidence, int $tenantId, array $ids): void
    {
        $sql = "-- Nur verwenden, solange für diese Ausschreibungen keine Mandanten-Workflowdaten angelegt wurden.\nSTART TRANSACTION;\n";
        if ($ids !== []) {
            $sql .= 'UPDATE `tenders` SET `tenant_id`=NULL WHERE `tenant_id`='.$tenantId.' AND `id` IN ('.implode(',', $ids).');'.PHP_EOL;
        }
        $sql .= "COMMIT;\n";
        $this->writeFile($evidence.'/rollback-assigned-tenders.sql', $sql);
    }

    private function createEvidenceDirectory(): string
    {
        if (!is_dir($this->evidenceParent) || is_link($this->evidenceParent)) {
            throw new RuntimeException('Privates Nachweisverzeichnis fehlt oder ist ungültig.');
        }
        $directory = rtrim($this->evidenceParent, DIRECTORY_SEPARATOR).'/tenant-tender-assignment-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
        if (!mkdir($directory, 0700) || !chmod($directory, 0700)) {
            throw new RuntimeException('Nachweisverzeichnis konnte nicht angelegt werden.');
        }
        return $directory;
    }

    /** @param mixed $value */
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
            throw new RuntimeException('Ausschreibungs-Zuordnungslock konnte nicht erworben werden.');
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
