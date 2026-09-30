<?php
declare(strict_types=1);

namespace App\Tenancy;

use PDO;
use RuntimeException;

/** Read-only evidence for the tenant offer schema and its operational population. */
final class TenantOfferRolloutCheck
{
    public function __construct(private readonly PDO $pdo, private readonly string $signatureManifest) {}

    /** @return array<string,mixed> */
    public function run(): array
    {
        $manifest = json_decode((string)file_get_contents($this->signatureManifest), true, 512, JSON_THROW_ON_ERROR);
        $expected = $manifest['tables'] ?? null;
        if (!is_array($expected) || $expected === []) throw new RuntimeException('Schemasignatur-Manifest ist leer.');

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
                    'status'=>$engine === null ? 'missing' : ($actual === $signature && strcasecmp($engine, 'InnoDB') === 0 ? 'match' : 'mismatch'),
                    'engine'=>$engine,
                    'expected_sha256'=>$signature,
                    'actual_sha256'=>$actual,
                    'rows'=>$engine === null ? null : $this->count($table),
                ];
            }
            $statusColumn = $this->pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='offers' AND COLUMN_NAME='tenant_status_revision'")->fetchColumn();
            $recorded = [];
            if ($this->engine('schema_migrations') !== null) {
                $names = ['offer_foundations_01_schema.sql','offer_workflow_01_delivery_evidence.sql'];
                $stmt = $this->pdo->prepare('SELECT migration,checksum,executed_at FROM schema_migrations WHERE migration IN (?,?) ORDER BY migration');
                $stmt->execute($names); $recorded = $stmt->fetchAll();
            }
            $mismatches = array_keys(array_filter($tables, static fn(array $row): bool => $row['status'] !== 'match'));
            return [
                'mode'=>'read_only',
                'schema_compatible'=>$mismatches === [] && (int)$statusColumn === 1,
                'tenant_status_revision_present'=>(int)$statusColumn === 1,
                'table_counts'=>['expected'=>count($expected),'matching'=>count($expected)-count($mismatches),'nonmatching'=>count($mismatches)],
                'nonmatching_tables'=>$mismatches,
                'tables'=>$tables,
                'package_migration_records'=>$recorded,
                'activation'=>[
                    'ready_workspaces'=>$this->safeCount('tenant_workspace_releases', 'is_ready=1'),
                    'offer_creators'=>$this->safeCount('tenant_offer_creators'),
                    'offer_assignments'=>$this->safeCount('tenant_offer_assignments'),
                    'internal_contacts'=>$this->safeCount('tenant_internal_contacts'),
                    'offer_resources'=>$this->safeCount('tenant_offer_resources'),
                    'resource_grants'=>$this->safeCount('tenant_offer_resource_grants'),
                    'mail_settings'=>$this->safeCount('tenant_mail_settings'),
                    'mail_m365_connections'=>$this->safeCount('tenant_mail_m365_connections'),
                    'number_ranges'=>$this->safeCount('tenant_number_ranges'),
                    'approval_documents'=>$this->safeCount('tenant_offer_approval_documents'),
                    'deliveries'=>$this->safeCount('tenant_offer_deliveries'),
                ],
            ];
        } finally {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
        }
    }

    private function engine(string $table): ?string
    {
        $stmt = $this->pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $stmt->execute([$table]); $value = $stmt->fetchColumn();
        return $value === false ? null : (string)$value;
    }

    private function count(string $table, string $where = '1=1'): int
    {
        return (int)$this->pdo->query('SELECT COUNT(*) FROM `'.$table.'` WHERE '.$where)->fetchColumn();
    }

    private function safeCount(string $table, string $where = '1=1'): ?int
    {
        return $this->engine($table) === null ? null : $this->count($table, $where);
    }

    private function signature(string $table): string
    {
        $stmt = $this->pdo->prepare("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,IFNULL(COLUMN_DEFAULT,'<NULL>') COLUMN_DEFAULT,EXTRA,IFNULL(CHARACTER_SET_NAME,'') CHARACTER_SET_NAME,IFNULL(COLLATION_NAME,'') COLLATION_NAME,IFNULL(GENERATION_EXPRESSION,'') GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? ORDER BY ORDINAL_POSITION");
        $stmt->execute([$table]); $columns = $stmt->fetchAll();
        $stmt = $this->pdo->prepare("SELECT NON_UNIQUE,INDEX_TYPE,GROUP_CONCAT(CONCAT(IFNULL(COLUMN_NAME,''),':',IFNULL(SUB_PART,''),':',IFNULL(COLLATION,'')) ORDER BY SEQ_IN_INDEX SEPARATOR ',') columns_spec FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? GROUP BY INDEX_NAME,NON_UNIQUE,INDEX_TYPE ORDER BY NON_UNIQUE,INDEX_TYPE,columns_spec");
        $stmt->execute([$table]); $indexes = $stmt->fetchAll();
        $stmt = $this->pdo->prepare("SELECT k.REFERENCED_TABLE_NAME,GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') local_columns,GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION SEPARATOR ',') referenced_columns,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL GROUP BY k.CONSTRAINT_NAME,k.REFERENCED_TABLE_NAME,r.UPDATE_RULE,r.DELETE_RULE ORDER BY k.REFERENCED_TABLE_NAME,local_columns,referenced_columns");
        $stmt->execute([$table]); $foreignKeys = $stmt->fetchAll();
        return hash('sha256', json_encode([$columns,$indexes,$foreignKeys], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
}
