<?php
declare(strict_types=1);

namespace App\Tenancy;

use App\Database\MigrationRunner;
use PDO;
use RuntimeException;
use Throwable;

/** Guarded one-time installation of the tenant tender workflow schema. */
final class TenantTenderSchemaInstaller
{
    private const LOCK_NAME = 'weconnect_tenant_tender_schema_v1';
    private const MIGRATION = 'tender_workflow_01_schema.sql';

    public function __construct(
        private readonly PDO $pdo,
        private readonly TenantTenderRolloutCheck $check,
        private readonly string $packageDirectory,
        private readonly string $evidenceParent
    ) {}

    /** @return array<string,mixed> */
    public function inspect(): array
    {
        $sources = json_decode((string)file_get_contents($this->packageDirectory.'/sources.json'), true, 512, JSON_THROW_ON_ERROR);
        $expectedHash = (string)($sources['package']['sha256'] ?? '');
        $package = $this->packageDirectory.'/'.self::MIGRATION;
        $actualHash = is_file($package) ? hash_file('sha256', $package) : false;
        $schema = $this->check->run();
        $allFoundationMissing = !in_array(true, $schema['tender_foundation'], true);
        $allWorkflowMissing = $schema['table_counts']['matching'] === 0
            && count(array_filter($schema['tables'], static fn(array $table): bool => $table['status'] === 'missing')) === $schema['table_counts']['expected'];
        $coverage = $schema['shared_customer_coverage'];
        $activation = $schema['activation'];
        $migrationLedgerCompatible = $this->migrationLedgerCompatible();
        $canApply = $expectedHash !== ''
            && is_string($actualHash)
            && hash_equals($expectedHash, $actualHash)
            && $schema['dependencies']['compatible']
            && $allFoundationMissing
            && $allWorkflowMissing
            && $schema['package_migration_records'] === []
            && $migrationLedgerCompatible
            && $coverage['orphaned'] === 0
            && $coverage['total'] === $activation['tenders_total']
            && $activation['ready_workspaces'] === 0
            && $activation['enabled_tender_scopes'] === 0;

        return [
            'mode' => 'inspect',
            'can_apply' => $canApply,
            'package' => ['file' => self::MIGRATION, 'expected_sha256' => $expectedHash, 'actual_sha256' => $actualHash ?: null],
            'preconditions' => [
                'dependencies_compatible' => $schema['dependencies']['compatible'],
                'all_foundation_missing' => $allFoundationMissing,
                'all_workflow_tables_missing' => $allWorkflowMissing,
                'migration_unrecorded' => $schema['package_migration_records'] === [],
                'migration_ledger_compatible' => $migrationLedgerCompatible,
                'shared_customer_orphans' => $coverage['orphaned'],
                'ready_workspaces' => $activation['ready_workspaces'],
                'enabled_tender_scopes' => $activation['enabled_tender_scopes'],
            ],
            'schema' => $schema,
        ];
    }

    /** @return array<string,mixed> */
    public function apply(): array
    {
        $this->acquireLock();
        $evidence = null;
        try {
            $before = $this->inspect();
            if (!$before['can_apply']) {
                throw new RuntimeException('Ausgangsstand ist nicht für die Ausschreibungs-Strukturmigration freigegeben.');
            }
            $evidence = $this->createEvidenceDirectory();
            $this->writeJson($evidence.'/before-check.json', $before);
            $this->backupDefinitions($evidence);
            $beforeTenders = $this->backupTenderRows($evidence);
            foreach (['tender_workflow_01_schema.sql', 'sources.json', 'schema-signatures.json', 'README.md'] as $file) {
                if (!copy($this->packageDirectory.'/'.$file, $evidence.'/'.$file)) {
                    throw new RuntimeException('Paketnachweis konnte nicht gesichert werden: '.$file);
                }
                chmod($evidence.'/'.$file, 0600);
            }

            $sql = file_get_contents($this->packageDirectory.'/'.self::MIGRATION);
            if ($sql === false) {
                throw new RuntimeException('Strukturpaket kann nicht gelesen werden.');
            }
            $started = hrtime(true);
            $executed = 0;
            foreach (MigrationRunner::splitStatements($sql) as $statement) {
                $this->pdo->exec($statement);
                $executed++;
            }
            $executionMs = max(0, (int)round((hrtime(true) - $started) / 1_000_000));
            $this->recordMigration((string)$before['package']['actual_sha256'], $executionMs);

            $after = $this->check->run();
            if (!$after['schema_compatible']) {
                throw new RuntimeException('Nachprüfung meldet eine abweichende Ausschreibungsstruktur.');
            }
            if ($after['activation']['tenders_total'] !== $before['schema']['activation']['tenders_total']
                || $after['activation']['tenders_assigned'] !== 0
                || $after['activation']['tenders_unassigned'] !== $after['activation']['tenders_total']
                || $after['activation']['ready_workspaces'] !== 0
                || $after['activation']['enabled_tender_scopes'] !== 0) {
                throw new RuntimeException('Nachprüfung meldet eine unerwartete Bestands- oder Aktivierungsänderung.');
            }
            $afterTenders = $this->tenderSnapshot($beforeTenders['columns']);
            if ($afterTenders['row_count'] !== $beforeTenders['row_count']
                || !hash_equals($beforeTenders['sha256'], $afterTenders['sha256'])) {
                throw new RuntimeException('Nachprüfung meldet veränderte Ausschreibungs-Bestandsdaten.');
            }
            $migrationRecords = $after['package_migration_records'];
            if (count($migrationRecords) !== 1
                || !hash_equals((string)$before['package']['actual_sha256'], (string)($migrationRecords[0]['checksum'] ?? ''))) {
                throw new RuntimeException('Migrationsnachweis fehlt oder stimmt nicht mit dem Strukturpaket überein.');
            }
            foreach (['approval_rounds', 'submissions', 'results', 'archives', 'deliveries', 'public_links'] as $counter) {
                if ($after['activation'][$counter] !== 0) {
                    throw new RuntimeException('Workflowtabelle ist unerwartet befüllt: '.$counter);
                }
            }
            $this->writeJson($evidence.'/after-check.json', $after);
            $result = [
                'mode' => 'apply',
                'migration' => self::MIGRATION,
                'package_sha256' => $before['package']['actual_sha256'],
                'statements_executed' => $executed,
                'execution_ms' => $executionMs,
                'evidence_directory' => $evidence,
                'tender_data_preserved' => true,
                'tender_data_sha256' => $afterTenders['sha256'],
                'after' => $after,
            ];
            $this->writeJson($evidence.'/result.json', $result);
            $this->writeManifest($evidence);
            return $result;
        } catch (Throwable $exception) {
            if ($evidence !== null) {
                file_put_contents($evidence.'/failure.txt', $exception->getMessage().PHP_EOL, LOCK_EX);
                chmod($evidence.'/failure.txt', 0600);
                $this->writeManifest($evidence);
            }
            throw $exception;
        } finally {
            $this->releaseLock();
        }
    }

    private function createEvidenceDirectory(): string
    {
        if (!is_dir($this->evidenceParent) || is_link($this->evidenceParent)) {
            throw new RuntimeException('Privates Nachweisverzeichnis fehlt oder ist ungültig.');
        }
        $directory = rtrim($this->evidenceParent, DIRECTORY_SEPARATOR).'/tenant-tender-schema-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
        if (!mkdir($directory, 0700) || !chmod($directory, 0700)) {
            throw new RuntimeException('Nachweisverzeichnis konnte nicht angelegt werden.');
        }
        return $directory;
    }

    private function backupDefinitions(string $evidence): void
    {
        $tables = ['tenders', 'customers', 'app_tenants', 'users', 'tender_documents', 'tender_price_requests', 'tender_price_request_messages', 'schema_migrations'];
        $sql = '';
        foreach ($tables as $table) {
            $row = $this->pdo->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new RuntimeException('Tabellendefinition fehlt: '.$table);
            }
            $values = array_values($row);
            $create = (string)($row['Create Table'] ?? ($values[1] ?? ''));
            if ($create === '') {
                throw new RuntimeException('Tabellendefinition ist leer: '.$table);
            }
            $sql .= '-- '.$table.PHP_EOL.$create.';'.PHP_EOL.PHP_EOL;
        }
        $this->writeFile($evidence.'/definitions-before.sql', $sql);
    }

    /** @return array{columns:list<string>,row_count:int,sha256:string} */
    private function backupTenderRows(string $evidence): array
    {
        $columns = $this->pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tenders' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
        $columns = array_values(array_map('strval', $columns));
        if ($columns === [] || !in_array('id', $columns, true)) {
            throw new RuntimeException('Ausschreibungsspalten konnten nicht vollständig gelesen werden.');
        }
        $snapshot = $this->tenderSnapshot($columns);
        $rows = $snapshot['rows'];
        $this->writeJson($evidence.'/tenders-before.json', $rows);
        $quotedColumns = implode(',', array_map(static fn(string $column): string => '`'.str_replace('`', '``', $column).'`', $columns));
        $sql = "SET NAMES utf8mb4;\nSTART TRANSACTION;\n";
        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $column) {
                $value = $row[$column] ?? null;
                $values[] = $value === null ? 'NULL' : $this->pdo->quote((string)$value);
            }
            $sql .= 'INSERT INTO `tenders` ('.$quotedColumns.') VALUES ('.implode(',', $values).');'.PHP_EOL;
        }
        $sql .= "COMMIT;\n";
        $this->writeFile($evidence.'/tenders-before.sql', $sql);
        unset($snapshot['rows']);
        return $snapshot;
    }

    /** @param list<string> $columns @return array{columns:list<string>,row_count:int,sha256:string,rows?:list<array<string,mixed>>} */
    private function tenderSnapshot(array $columns): array
    {
        $quotedColumns = implode(',', array_map(static fn(string $column): string => '`'.str_replace('`', '``', $column).'`', $columns));
        $rows = $this->pdo->query('SELECT '.$quotedColumns.' FROM tenders ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $encoded = json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        return [
            'columns' => $columns,
            'row_count' => count($rows),
            'sha256' => hash('sha256', $encoded),
            'rows' => $rows,
        ];
    }

    private function migrationLedgerCompatible(): bool
    {
        $stmt = $this->pdo->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migrations'");
        $engine = $stmt->fetchColumn();
        if (!is_string($engine) || strcasecmp($engine, 'InnoDB') !== 0) {
            return false;
        }
        $rows = $this->pdo->query("SELECT COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migrations'")->fetchAll(PDO::FETCH_KEY_PAIR);
        $expected = [
            'migration' => 'varchar(190)',
            'checksum' => 'char(64)',
            'batch' => 'int unsigned',
            'execution_ms' => 'int unsigned',
            'executed_at' => 'datetime',
        ];
        foreach ($expected as $column => $type) {
            $actual = strtolower((string)($rows[$column] ?? ''));
            $actual = preg_replace('/\\bint\\(\\d+\\)/', 'int', $actual) ?? $actual;
            if ($actual !== $type) {
                return false;
            }
        }
        return true;
    }

    private function recordMigration(string $checksum, int $executionMs): void
    {
        $existing = $this->pdo->prepare('SELECT checksum FROM schema_migrations WHERE migration=?');
        $existing->execute([self::MIGRATION]);
        if ($existing->fetchColumn() !== false) {
            throw new RuntimeException('Migrationsnachweis wurde parallel angelegt.');
        }
        $batch = (int)$this->pdo->query('SELECT COALESCE(MAX(batch),0)+1 FROM schema_migrations')->fetchColumn();
        $stmt = $this->pdo->prepare('INSERT INTO schema_migrations(migration,checksum,batch,execution_ms,executed_at) VALUES(?,?,?,?,CURRENT_TIMESTAMP)');
        $stmt->execute([self::MIGRATION, $checksum, $batch, $executionMs]);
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
        $stmt = $this->pdo->prepare('SELECT GET_LOCK(?,10)');
        $stmt->execute([self::LOCK_NAME]);
        if ((int)$stmt->fetchColumn() !== 1) {
            throw new RuntimeException('Ausschreibungs-Migrationslock konnte nicht erworben werden.');
        }
    }

    private function releaseLock(): void
    {
        try {
            $stmt = $this->pdo->prepare('SELECT RELEASE_LOCK(?)');
            $stmt->execute([self::LOCK_NAME]);
            $stmt->fetchColumn();
        } catch (Throwable) {
        }
    }
}
