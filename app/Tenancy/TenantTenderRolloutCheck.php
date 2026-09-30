<?php
declare(strict_types=1);

namespace App\Tenancy;

use PDO;
use RuntimeException;

/** Read-only evidence for the tenant tender schema and its operational population. */
final class TenantTenderRolloutCheck
{
    public function __construct(private readonly PDO $pdo, private readonly string $signatureManifest) {}

    /** @return array<string,mixed> */
    public function run(): array
    {
        $manifest = json_decode((string)file_get_contents($this->signatureManifest), true, 512, JSON_THROW_ON_ERROR);
        $expected = $manifest['tables'] ?? null;
        if (!is_array($expected) || $expected === []) {
            throw new RuntimeException('Schemasignatur-Manifest ist leer.');
        }

        $this->pdo->exec('SET TRANSACTION READ ONLY');
        $this->pdo->beginTransaction();
        try {
            $tables = [];
            foreach ($expected as $table => $signature) {
                if (!is_string($table) || !preg_match('/^[a-z0-9_]+$/D', $table) || !is_string($signature)) {
                    throw new RuntimeException('Ungültiger Eintrag im Schemasignatur-Manifest.');
                }
                $engine = $this->engine($table);
                $actual = $engine === null ? null : $this->signature($table);
                $tables[$table] = [
                    'status' => $engine === null ? 'missing' : ($actual === $signature && strcasecmp($engine, 'InnoDB') === 0 ? 'match' : 'mismatch'),
                    'engine' => $engine,
                    'expected_sha256' => $signature,
                    'actual_sha256' => $actual,
                    'rows' => $engine === null ? null : $this->count($table),
                ];
            }

            $foundation = $this->tenderFoundation();
            $dependencies = $this->dependencySchema();
            $mismatches = array_keys(array_filter($tables, static fn(array $row): bool => $row['status'] !== 'match'));
            $recorded = [];
            if ($this->engine('schema_migrations') !== null) {
                $stmt = $this->pdo->prepare('SELECT migration,checksum,executed_at FROM schema_migrations WHERE migration=?');
                $stmt->execute(['tender_workflow_01_schema.sql']);
                $recorded = $stmt->fetchAll();
            }

            return [
                'mode' => 'read_only',
                'schema_compatible' => $mismatches === [] && !in_array(false, $foundation, true) && $dependencies['compatible'],
                'tender_foundation' => $foundation,
                'dependencies' => $dependencies,
                'shared_customer_coverage' => $this->sharedCustomerCoverage(),
                'table_counts' => [
                    'expected' => count($expected),
                    'matching' => count($expected) - count($mismatches),
                    'nonmatching' => count($mismatches),
                ],
                'nonmatching_tables' => $mismatches,
                'tables' => $tables,
                'package_migration_records' => $recorded,
                'activation' => [
                    'tenders_total' => $this->safeCount('tenders'),
                    'tenders_assigned' => $this->safeCount('tenders', 'tenant_id IS NOT NULL', ['tenant_id']),
                    'tenders_unassigned' => $this->safeCount('tenders', 'tenant_id IS NULL', ['tenant_id']),
                    'ready_workspaces' => $this->safeCount('tenant_workspace_releases', 'is_ready=1', ['is_ready']),
                    'enabled_tender_scopes' => $this->safeCount('tenant_permission_scopes', "scope_code LIKE 'tenders%' AND is_enabled=1", ['scope_code', 'is_enabled']),
                    'approval_rounds' => $this->safeCount('tenant_tender_approvals'),
                    'submissions' => $this->safeCount('tenant_tender_submissions'),
                    'results' => $this->safeCount('tenant_tender_results'),
                    'archives' => $this->safeCount('tenant_tender_archives'),
                    'deliveries' => $this->safeCount('tenant_tender_deliveries'),
                    'public_links' => $this->safeCount('tenant_tender_public_links'),
                ],
            ];
        } finally {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    /** @return array<string,bool> */
    private function tenderFoundation(): array
    {
        if ($this->engine('tenders') === null) {
            return [
                'tenant_id_column' => false,
                'tenant_object_key' => false,
                'tenant_foreign_key' => false,
                'shared_customer_foreign_key' => false,
            ];
        }

        $stmt = $this->pdo->query("SELECT COLUMN_TYPE,IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tenders' AND COLUMN_NAME='tenant_id'");
        $column = $stmt->fetch();
        $tenantColumn = is_array($column)
            && preg_match('/^int(?:\(10\))? unsigned$/D', strtolower((string)$column['COLUMN_TYPE'])) === 1
            && (string)$column['IS_NULLABLE'] === 'YES';

        $stmt = $this->pdo->query("SELECT NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') columns_spec FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tenders' GROUP BY INDEX_NAME,NON_UNIQUE");
        $indexes = $stmt->fetchAll();
        $tenantObjectKey = false;
        foreach ($indexes as $index) {
            if ((int)$index['NON_UNIQUE'] === 0 && (string)$index['columns_spec'] === 'tenant_id,id') {
                $tenantObjectKey = true;
            }
        }

        $stmt = $this->pdo->query("SELECT k.REFERENCED_TABLE_NAME,GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') local_columns,GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') referenced_columns,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME='tenders' AND k.REFERENCED_TABLE_NAME IS NOT NULL GROUP BY k.CONSTRAINT_NAME,k.REFERENCED_TABLE_NAME,r.UPDATE_RULE,r.DELETE_RULE");
        $tenantForeignKey = false;
        $customerForeignKey = false;
        foreach ($stmt->fetchAll() as $foreignKey) {
            $restrict = (string)$foreignKey['UPDATE_RULE'] === 'RESTRICT' && (string)$foreignKey['DELETE_RULE'] === 'RESTRICT';
            if ($restrict && (string)$foreignKey['REFERENCED_TABLE_NAME'] === 'app_tenants' && (string)$foreignKey['local_columns'] === 'tenant_id' && (string)$foreignKey['referenced_columns'] === 'id') {
                $tenantForeignKey = true;
            }
            if ($restrict && (string)$foreignKey['REFERENCED_TABLE_NAME'] === 'customers' && (string)$foreignKey['local_columns'] === 'customer_id' && (string)$foreignKey['referenced_columns'] === 'id') {
                $customerForeignKey = true;
            }
        }

        return [
            'tenant_id_column' => $tenantColumn,
            'tenant_object_key' => $tenantObjectKey,
            'tenant_foreign_key' => $tenantForeignKey,
            'shared_customer_foreign_key' => $customerForeignKey,
        ];
    }

    private function engine(string $table): ?string
    {
        $stmt = $this->pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $stmt->execute([$table]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (string)$value;
    }

    private function count(string $table, string $where = '1=1'): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM `'.$table.'` WHERE '.$where)->fetchColumn();
    }

    /** @param list<string> $requiredColumns */
    private function safeCount(string $table, string $where = '1=1', array $requiredColumns = []): ?int
    {
        if ($this->engine($table) === null) {
            return null;
        }
        foreach ($requiredColumns as $column) {
            if (!$this->columnExists($table, $column)) {
                return null;
            }
        }
        return $this->count($table, $where);
    }

    private function columnExists(string $table, string $column): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $stmt->execute([$table, $column]);
        return $stmt->fetchColumn() !== false;
    }

    /** @return array{compatible:bool,shared_customer_key:bool,tables:array<string,array<string,mixed>>} */
    private function dependencySchema(): array
    {
        $requirements = [
            'tenders' => ['id' => 'bigint unsigned', 'customer_id' => 'int unsigned'],
            'app_tenants' => ['id' => 'int unsigned'],
            'customers' => ['id' => 'int unsigned'],
            'users' => ['id' => 'int unsigned'],
            'tender_documents' => ['id' => 'bigint unsigned'],
            'tender_price_requests' => ['id' => 'bigint unsigned'],
            'tender_price_request_messages' => ['id' => 'bigint unsigned'],
        ];
        $tables = [];
        foreach ($requirements as $table => $columns) {
            $engine = $this->engine($table);
            $actual = [];
            foreach ($columns as $column => $expectedType) {
                $actual[$column] = $this->columnType($table, $column);
            }
            $tables[$table] = [
                'status' => strcasecmp((string)$engine, 'InnoDB') === 0 && $actual === $columns ? 'match' : ($engine === null ? 'missing' : 'mismatch'),
                'engine' => $engine,
                'expected_columns' => $columns,
                'actual_columns' => $actual,
            ];
        }
        $customerKey = $this->hasUniqueIndex('customers', 'id');
        $compatible = $customerKey && !array_filter($tables, static fn(array $table): bool => $table['status'] !== 'match');
        return ['compatible' => $compatible, 'shared_customer_key' => $customerKey, 'tables' => $tables];
    }

    private function columnType(string $table, string $column): ?string
    {
        $stmt = $this->pdo->prepare('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
        $stmt->execute([$table, $column]);
        $type = $stmt->fetchColumn();
        return $type === false ? null : preg_replace('/\\(\\d+\\)/', '', strtolower((string)$type));
    }

    private function hasUniqueIndex(string $table, string $columns): bool
    {
        $stmt = $this->pdo->prepare("SELECT NON_UNIQUE,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') columns_spec FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME,NON_UNIQUE");
        $stmt->execute([$table]);
        foreach ($stmt->fetchAll() as $index) {
            if ((int)$index['NON_UNIQUE'] === 0 && (string)$index['columns_spec'] === $columns) {
                return true;
            }
        }
        return false;
    }

    /** @return array{total:?int,mapped:?int,orphaned:?int} */
    private function sharedCustomerCoverage(): array
    {
        $missing = ['total' => null, 'mapped' => null, 'orphaned' => null];
        if (!$this->columnExists('tenders', 'id') || !$this->columnExists('tenders', 'customer_id') || !$this->columnExists('customers', 'id')) {
            return $missing;
        }
        $stmt = $this->pdo->query('SELECT COUNT(*) total,COALESCE(SUM(EXISTS(SELECT 1 FROM customers c WHERE c.id=t.customer_id)),0) mapped FROM tenders t');
        $coverage = $stmt->fetch();
        $total = (int)$coverage['total'];
        $mapped = (int)$coverage['mapped'];
        return ['total' => $total, 'mapped' => $mapped, 'orphaned' => $total - $mapped];
    }

    private function signature(string $table): string
    {
        $stmt = $this->pdo->prepare("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,IFNULL(COLUMN_DEFAULT,'<NULL>') COLUMN_DEFAULT,EXTRA,IFNULL(CHARACTER_SET_NAME,'') CHARACTER_SET_NAME,IFNULL(COLLATION_NAME,'') COLLATION_NAME,IFNULL(GENERATION_EXPRESSION,'') GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION");
        $stmt->execute([$table]);
        $columns = $stmt->fetchAll();
        $stmt = $this->pdo->prepare("SELECT NON_UNIQUE,INDEX_TYPE,GROUP_CONCAT(CONCAT(IFNULL(COLUMN_NAME,''),':',IFNULL(SUB_PART,''),':',IFNULL(COLLATION,'')) ORDER BY SEQ_IN_INDEX SEPARATOR ',') columns_spec FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME,NON_UNIQUE,INDEX_TYPE ORDER BY NON_UNIQUE,INDEX_TYPE,columns_spec");
        $stmt->execute([$table]);
        $indexes = $stmt->fetchAll();
        $stmt = $this->pdo->prepare("SELECT k.REFERENCED_TABLE_NAME,GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') local_columns,GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') referenced_columns,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL GROUP BY k.CONSTRAINT_NAME,k.REFERENCED_TABLE_NAME,r.UPDATE_RULE,r.DELETE_RULE ORDER BY k.REFERENCED_TABLE_NAME,local_columns,referenced_columns");
        $stmt->execute([$table]);
        $foreignKeys = $stmt->fetchAll();
        return hash('sha256', json_encode([$columns, $indexes, $foreignKeys], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
