<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use RuntimeException;
use Throwable;

final class MigrationRunner
{
    private const LOCK_NAME = 'wenzel_weconnect_schema_migrations';

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $migrationDirectory
    ) {}

    /** @return list<array{migration:string,path:string,checksum:string}> */
    public function discover(): array
    {
        $files = glob(rtrim($this->migrationDirectory, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'*.sql') ?: [];
        sort($files, SORT_STRING);
        $migrations = [];
        foreach ($files as $path) {
            $contents = file_get_contents($path);
            if ($contents === false) { throw new RuntimeException('Migration kann nicht gelesen werden: '.$path); }
            $migrations[] = [
                'migration'=>basename($path),
                'path'=>$path,
                'checksum'=>hash('sha256', $contents),
            ];
        }
        return $migrations;
    }

    public function ensureTable(): void
    {
        if ($this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
                migration VARCHAR(190) PRIMARY KEY,
                checksum CHAR(64) NOT NULL,
                batch INTEGER NOT NULL DEFAULT 0,
                execution_ms INTEGER NOT NULL DEFAULT 0,
                executed_at DATETIME NOT NULL
            )');
            return;
        }
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
            migration VARCHAR(190) NOT NULL PRIMARY KEY,
            checksum CHAR(64) NOT NULL,
            batch INT UNSIGNED NOT NULL DEFAULT 0,
            execution_ms INT UNSIGNED NOT NULL DEFAULT 0,
            executed_at DATETIME NOT NULL,
            KEY idx_schema_migrations_executed (executed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return array<string,array{checksum:string,batch:int,execution_ms:int,executed_at:string}> */
    public function applied(bool $ensureTable = true): array
    {
        if ($ensureTable) {
            $this->ensureTable();
        } else {
            $sql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                ? "SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='schema_migrations'"
                : "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='schema_migrations'";
            $exists = $this->pdo->query($sql);
            $found = (int)$exists->fetchColumn() > 0;
            $exists->closeCursor();
            if (!$found) { return []; }
        }
        $stmt = $this->pdo->query('SELECT migration,checksum,batch,execution_ms,executed_at FROM schema_migrations ORDER BY migration');
        $rows = $stmt->fetchAll() ?: [];
        $stmt->closeCursor();
        $result = [];
        foreach ($rows as $row) {
            $result[(string)$row['migration']] = [
                'checksum'=>(string)$row['checksum'],
                'batch'=>(int)$row['batch'],
                'execution_ms'=>(int)$row['execution_ms'],
                'executed_at'=>(string)$row['executed_at'],
            ];
        }
        return $result;
    }

    /** @return array{pending:list<array{migration:string,path:string,checksum:string}>,applied:array<string,array{checksum:string,batch:int,execution_ms:int,executed_at:string}>} */
    public function status(): array
    {
        $discovered = $this->discover();
        $applied = $this->applied();
        $known = [];
        foreach ($discovered as $migration) {
            $name = $migration['migration'];
            $known[$name] = true;
            if (isset($applied[$name]) && !hash_equals($applied[$name]['checksum'], $migration['checksum'])) {
                throw new RuntimeException('Bereits ausgeführte Migration wurde verändert: '.$name);
            }
        }
        foreach (array_keys($applied) as $name) {
            if (!isset($known[$name])) {
                throw new RuntimeException('Ausgeführte Migration fehlt im Repository: '.$name);
            }
        }
        $pending = array_values(array_filter($discovered, static fn(array $migration): bool => !isset($applied[$migration['migration']])));
        return ['pending'=>$pending, 'applied'=>$applied];
    }

    /** @return list<string> */
    public function baseline(): array
    {
        return $this->withLock(function (): array {
            $status = $this->status();
            $recorded = [];
            foreach ($status['pending'] as $migration) {
                $this->record($migration, 0, 0);
                $recorded[] = $migration['migration'];
            }
            return $recorded;
        });
    }

    /** @return list<array{migration:string,execution_ms:int}> */
    public function migrate(bool $dryRun = false): array
    {
        return $this->withLock(function () use ($dryRun): array {
            $status = $this->status();
            return $this->executePending($status['pending'], $dryRun);
        });
    }

    /**
     * Read-only status for an explicit package. Does not certify or baseline the
     * unrelated legacy history. Every selected file must exist and match its
     * recorded checksum; dependency selection belongs to the package caller.
     * @param list<string> $names
     * @return array{pending:list<array{migration:string,path:string,checksum:string}>,applied:array}
     */
    public function selectedStatus(array $names): array
    {
        if (!$names || count(array_unique($names, SORT_REGULAR)) !== count($names)) {
            throw new RuntimeException('Die Migrationsauswahl muss eindeutig und nicht leer sein.');
        }
        $available = array_column($this->discover(), null, 'migration');
        foreach ($names as $name) {
            if (!is_string($name) || !isset($available[$name])) {
                throw new RuntimeException('Eine ausgewählte Migration fehlt im Repository.');
            }
        }
        $applied = $this->applied(false);
        sort($names, SORT_STRING);
        $pending = [];
        $selectedApplied = [];
        foreach ($names as $name) {
            if (isset($applied[$name])) {
                if (!hash_equals($applied[$name]['checksum'], $available[$name]['checksum'])) {
                    throw new RuntimeException('Bereits ausgeführte Migration wurde verändert: '.$name);
                }
                $selectedApplied[$name] = $applied[$name];
            } else {
                $pending[] = $available[$name];
            }
        }
        return ['pending'=>$pending, 'applied'=>$selectedApplied];
    }

    /** @param list<string> $names @return list<array{migration:string,execution_ms:int}> */
    public function migrateSelected(array $names, bool $dryRun = false): array
    {
        if ($dryRun) {
            return $this->executePending($this->selectedStatus($names)['pending'], true);
        }
        return $this->withLock(function () use ($names): array {
            $status = $this->selectedStatus($names);
            if (!$status['pending']) { return []; }
            $this->ensureTable();
            return $this->executePending($status['pending'], false);
        });
    }

    /** @param list<array{migration:string,path:string,checksum:string}> $pending */
    private function executePending(array $pending, bool $dryRun): array
    {
        if ($dryRun) {
            return array_map(static fn(array $migration): array => [
                'migration'=>$migration['migration'],
                'execution_ms'=>0,
            ], $pending);
        }
        $batchStmt = $this->pdo->query('SELECT COALESCE(MAX(batch),0)+1 FROM schema_migrations');
        $batch = (int)$batchStmt->fetchColumn();
        $batchStmt->closeCursor();
        $executed = [];
        foreach ($pending as $migration) {
            $sql = file_get_contents($migration['path']);
            if ($sql === false) { throw new RuntimeException('Migration kann nicht gelesen werden: '.$migration['migration']); }
            if (!hash_equals($migration['checksum'], hash('sha256', $sql))) {
                throw new RuntimeException('Migration wurde während der Ausführung verändert: '.$migration['migration']);
            }
            $started = hrtime(true);
            foreach (self::splitStatements($sql) as $statement) {
                $this->pdo->exec($statement);
            }
            $executionMs = max(0, (int)round((hrtime(true) - $started) / 1_000_000));
            $this->record($migration, $batch, $executionMs);
            $executed[] = ['migration'=>$migration['migration'], 'execution_ms'=>$executionMs];
        }
        return $executed;
    }

    /** @return list<string> */
    public static function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = null;
        $lineComment = false;
        $blockComment = false;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $char = $sql[$i];
            $next = $i + 1 < $length ? $sql[$i + 1] : '';
            $buffer .= $char;
            if ($lineComment) {
                if ($char === "\n") { $lineComment = false; }
                continue;
            }
            if ($blockComment) {
                if ($char === '*' && $next === '/') { $buffer .= $next; $i++; $blockComment = false; }
                continue;
            }
            if ($quote !== null) {
                if ($char === '\\' && $quote !== '`' && $next !== '') { $buffer .= $next; $i++; continue; }
                if ($char === $quote) {
                    if ($next === $quote) { $buffer .= $next; $i++; continue; }
                    $quote = null;
                }
                continue;
            }
            if (($char === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) || $char === '#') {
                $lineComment = true;
                continue;
            }
            if ($char === '/' && $next === '*') { $buffer .= $next; $i++; $blockComment = true; continue; }
            if ($char === "'" || $char === '"' || $char === '`') { $quote = $char; continue; }
            if ($char === ';') {
                if (trim($buffer) !== ';') { $statements[] = trim($buffer); }
                $buffer = '';
            }
        }
        if ($quote !== null || $blockComment) { throw new RuntimeException('Unvollständiges SQL: nicht geschlossener String oder Kommentar.'); }
        if (trim($buffer) !== '') { $statements[] = trim($buffer); }
        return $statements;
    }

    private function record(array $migration, int $batch, int $executionMs): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO schema_migrations (migration,checksum,batch,execution_ms,executed_at) VALUES (:migration,:checksum,:batch,:execution_ms,CURRENT_TIMESTAMP)');
        $stmt->execute([
            ':migration'=>$migration['migration'],
            ':checksum'=>$migration['checksum'],
            ':batch'=>$batch,
            ':execution_ms'=>$executionMs,
        ]);
    }

    private function withLock(callable $callback): mixed
    {
        $mysql = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        if ($mysql) {
            $stmt = $this->pdo->prepare('SELECT GET_LOCK(:name, 10)');
            $stmt->execute([':name'=>self::LOCK_NAME]);
            $lockAcquired = (int)$stmt->fetchColumn() === 1;
            $stmt->closeCursor();
            if (!$lockAcquired) { throw new RuntimeException('Migration-Lock konnte nicht erworben werden.'); }
        }
        try {
            return $callback();
        } finally {
            if ($mysql) {
                try {
                    $releaseStmt = $this->pdo->prepare('SELECT RELEASE_LOCK(:name)');
                    $releaseStmt->execute([':name'=>self::LOCK_NAME]);
                    $releaseStmt->fetchColumn();
                    $releaseStmt->closeCursor();
                } catch (Throwable) {}
            }
        }
    }
}
