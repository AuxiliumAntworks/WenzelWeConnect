<?php
declare(strict_types=1);

/**
 * CLI-Hilfe fuer die Remote-Datenbankstruktur.
 *
 * Verwendung:
 *   php tools/remote-db-structure.php --check
 *   php tools/remote-db-structure.php --write-doc
 *   php tools/remote-db-structure.php --write-doc=_docs/datenbankstruktur.md
 *
 * Das Script liest ausschliesslich DB_*_REMOTE aus .env und gibt keine
 * Zugangsdaten aus.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Dieses Script ist nur fuer CLI-Nutzung vorgesehen.\n";
    exit(1);
}

$root = dirname(__DIR__);
require $root . '/app/bootstrap.php';

\App\Core\Env::load($root . '/.env');

function remote_env(string $key, ?string $fallbackKey = null, string $default = ''): string
{
    $value = trim((string)\App\Core\Env::get($key, ''));
    if ($value !== '') {
        return $value;
    }
    if ($fallbackKey !== null) {
        $fallback = trim((string)\App\Core\Env::get($fallbackKey, ''));
        if ($fallback !== '') {
            return $fallback;
        }
    }
    return $default;
}

function remote_db_config(): array
{
    return [
        'host' => remote_env('DB_HOST_REMOTE'),
        'port' => remote_env('DB_PORT_REMOTE', null, '3306'),
        'database' => remote_env('DB_DATABASE_REMOTE'),
        'username' => remote_env('DB_USERNAME_REMOTE'),
        'password' => remote_env('DB_PASSWORD_REMOTE'),
    ];
}

function remote_db_pdo(): PDO
{
    $config = remote_db_config();
    foreach (['host', 'database', 'username'] as $required) {
        if ($config[$required] === '') {
            throw new RuntimeException('Fehlende Remote-DB-Konfiguration: ' . $required);
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['host'],
        $config['port'],
        $config['database']
    );

    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    try {
        $pdo->exec("SET SESSION time_zone = '+02:00'");
    } catch (Throwable) {
        // Optional; die Strukturabfrage bleibt auch ohne Session-Zeitzone korrekt.
    }

    return $pdo;
}

function rows(PDO $pdo, string $sql, array $params = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll() ?: [];
}

function md_escape(string $value): string
{
    $value = str_replace(["\r\n", "\r", "\n"], '<br>', $value);
    return str_replace('|', '\\|', $value);
}

function md_code(?string $value): string
{
    if ($value === null || $value === '') {
        return '';
    }
    return '`' . str_replace('`', '\\`', $value) . '`';
}

function schema_snapshot(PDO $pdo, string $database): array
{
    $params = [':schema' => $database];

    $tables = rows($pdo, '
        SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_ROWS, DATA_LENGTH,
               INDEX_LENGTH, CREATE_TIME, UPDATE_TIME, TABLE_COMMENT
        FROM information_schema.TABLES
        WHERE TABLE_SCHEMA = :schema
          AND TABLE_TYPE = "BASE TABLE"
        ORDER BY TABLE_NAME
    ', $params);

    $columns = rows($pdo, '
        SELECT TABLE_NAME, ORDINAL_POSITION, COLUMN_NAME, COLUMN_TYPE,
               IS_NULLABLE, COLUMN_DEFAULT, COLUMN_KEY, EXTRA, COLUMN_COMMENT
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = :schema
        ORDER BY TABLE_NAME, ORDINAL_POSITION
    ', $params);

    $indexes = rows($pdo, '
        SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME,
               COLLATION, CARDINALITY, INDEX_TYPE
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = :schema
        ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX
    ', $params);

    $foreignKeys = rows($pdo, '
        SELECT kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.COLUMN_NAME,
               kcu.REFERENCED_TABLE_NAME, kcu.REFERENCED_COLUMN_NAME,
               rc.UPDATE_RULE, rc.DELETE_RULE
        FROM information_schema.KEY_COLUMN_USAGE kcu
        LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
          ON rc.CONSTRAINT_SCHEMA = kcu.CONSTRAINT_SCHEMA
         AND rc.CONSTRAINT_NAME = kcu.CONSTRAINT_NAME
        WHERE kcu.TABLE_SCHEMA = :schema
          AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
        ORDER BY kcu.TABLE_NAME, kcu.CONSTRAINT_NAME, kcu.ORDINAL_POSITION
    ', $params);

    return [
        'tables' => $tables,
        'columns' => $columns,
        'indexes' => $indexes,
        'foreign_keys' => $foreignKeys,
    ];
}

function grouped_by_table(array $items): array
{
    $grouped = [];
    foreach ($items as $item) {
        $table = (string)($item['TABLE_NAME'] ?? '');
        if ($table === '') {
            continue;
        }
        $grouped[$table][] = $item;
    }
    return $grouped;
}

function grouped_indexes(array $indexes): array
{
    $grouped = [];
    foreach ($indexes as $index) {
        $table = (string)$index['TABLE_NAME'];
        $name = (string)$index['INDEX_NAME'];
        $grouped[$table][$name]['unique'] = ((int)$index['NON_UNIQUE'] === 0);
        $grouped[$table][$name]['type'] = (string)($index['INDEX_TYPE'] ?? '');
        $grouped[$table][$name]['columns'][] = (string)$index['COLUMN_NAME'];
    }
    return $grouped;
}

function render_schema_markdown(array $snapshot, string $database): string
{
    $tables = $snapshot['tables'];
    $columnsByTable = grouped_by_table($snapshot['columns']);
    $foreignKeysByTable = grouped_by_table($snapshot['foreign_keys']);
    $indexesByTable = grouped_indexes($snapshot['indexes']);

    $columnCount = count($snapshot['columns']);
    $fkCount = count($snapshot['foreign_keys']);
    $indexCount = count($snapshot['indexes']);

    $out = [];
    $out[] = '# Datenbankstruktur';
    $out[] = '';
    $out[] = 'Stand: ' . date('Y-m-d H:i:s');
    $out[] = '';
    $out[] = 'Quelle: Remote-Datenbank aus `.env` (`DB_*_REMOTE`).';
    $out[] = 'Zugangsdaten werden in dieser Dokumentation bewusst nicht ausgegeben.';
    $out[] = '';
    $out[] = '## Ueberblick';
    $out[] = '';
    $out[] = '- Datenbank: `' . md_escape($database) . '`';
    $out[] = '- Tabellen: ' . count($tables);
    $out[] = '- Spalten: ' . $columnCount;
    $out[] = '- Index-Spalteneintraege: ' . $indexCount;
    $out[] = '- Fremdschluessel-Spalteneintraege: ' . $fkCount;
    $out[] = '';
    $out[] = '## Tabellenuebersicht';
    $out[] = '';
    $out[] = '| Tabelle | Engine | Collation | Zeilen ca. | Daten | Indexe | Kommentar |';
    $out[] = '| --- | --- | --- | ---: | ---: | ---: | --- |';
    foreach ($tables as $table) {
        $dataMb = ((int)($table['DATA_LENGTH'] ?? 0)) / 1024 / 1024;
        $indexMb = ((int)($table['INDEX_LENGTH'] ?? 0)) / 1024 / 1024;
        $out[] = sprintf(
            '| `%s` | %s | %s | %s | %.2f MB | %.2f MB | %s |',
            md_escape((string)$table['TABLE_NAME']),
            md_escape((string)($table['ENGINE'] ?? '')),
            md_escape((string)($table['TABLE_COLLATION'] ?? '')),
            number_format((float)($table['TABLE_ROWS'] ?? 0), 0, ',', '.'),
            $dataMb,
            $indexMb,
            md_escape((string)($table['TABLE_COMMENT'] ?? ''))
        );
    }

    $out[] = '';
    $out[] = '## Tabellen im Detail';
    $out[] = '';

    foreach ($tables as $table) {
        $tableName = (string)$table['TABLE_NAME'];
        $out[] = '### `' . md_escape($tableName) . '`';
        $out[] = '';
        $out[] = '| Spalte | Typ | Null | Default | Key | Extra | Kommentar |';
        $out[] = '| --- | --- | --- | --- | --- | --- | --- |';
        foreach ($columnsByTable[$tableName] ?? [] as $column) {
            $default = $column['COLUMN_DEFAULT'];
            $out[] = sprintf(
                '| `%s` | `%s` | %s | %s | %s | %s | %s |',
                md_escape((string)$column['COLUMN_NAME']),
                md_escape((string)$column['COLUMN_TYPE']),
                md_escape((string)$column['IS_NULLABLE']),
                $default === null ? '' : md_code((string)$default),
                md_escape((string)$column['COLUMN_KEY']),
                md_escape((string)$column['EXTRA']),
                md_escape((string)$column['COLUMN_COMMENT'])
            );
        }

        $tableIndexes = $indexesByTable[$tableName] ?? [];
        if ($tableIndexes !== []) {
            $out[] = '';
            $out[] = '**Indexe**';
            $out[] = '';
            $out[] = '| Name | Eindeutig | Typ | Spalten |';
            $out[] = '| --- | --- | --- | --- |';
            foreach ($tableIndexes as $name => $index) {
                $out[] = sprintf(
                    '| `%s` | %s | %s | %s |',
                    md_escape((string)$name),
                    !empty($index['unique']) ? 'ja' : 'nein',
                    md_escape((string)($index['type'] ?? '')),
                    md_escape(implode(', ', array_map(static fn($v) => '`' . $v . '`', $index['columns'] ?? [])))
                );
            }
        }

        $tableForeignKeys = $foreignKeysByTable[$tableName] ?? [];
        if ($tableForeignKeys !== []) {
            $out[] = '';
            $out[] = '**Fremdschluessel**';
            $out[] = '';
            $out[] = '| Constraint | Spalte | Referenz | Update | Delete |';
            $out[] = '| --- | --- | --- | --- | --- |';
            foreach ($tableForeignKeys as $fk) {
                $out[] = sprintf(
                    '| `%s` | `%s` | `%s`.`%s` | %s | %s |',
                    md_escape((string)$fk['CONSTRAINT_NAME']),
                    md_escape((string)$fk['COLUMN_NAME']),
                    md_escape((string)$fk['REFERENCED_TABLE_NAME']),
                    md_escape((string)$fk['REFERENCED_COLUMN_NAME']),
                    md_escape((string)($fk['UPDATE_RULE'] ?? '')),
                    md_escape((string)($fk['DELETE_RULE'] ?? ''))
                );
            }
        }

        $out[] = '';
    }

    return implode("\n", $out);
}

function usage(): void
{
    fwrite(STDOUT, "Verwendung:\n");
    fwrite(STDOUT, "  php tools/remote-db-structure.php --check\n");
    fwrite(STDOUT, "  php tools/remote-db-structure.php --write-doc\n");
    fwrite(STDOUT, "  php tools/remote-db-structure.php --write-doc=_docs/datenbankstruktur.md\n");
}

$args = array_slice($argv, 1);
if ($args === [] || in_array('--help', $args, true) || in_array('-h', $args, true)) {
    usage();
    exit(0);
}

try {
    $config = remote_db_config();
    $pdo = remote_db_pdo();
    $database = $config['database'];

    if (in_array('--check', $args, true)) {
        $version = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        $tableCount = (int)rows($pdo, '
            SELECT COUNT(*) AS table_count
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = :schema
              AND TABLE_TYPE = "BASE TABLE"
        ', [':schema' => $database])[0]['table_count'];

        fwrite(STDOUT, "Remote-DB-Verbindung: OK\n");
        fwrite(STDOUT, "Datenbank: {$database}\n");
        fwrite(STDOUT, "Server-Version: {$version}\n");
        fwrite(STDOUT, "Tabellen: {$tableCount}\n");
        exit(0);
    }

    $writeArg = null;
    foreach ($args as $arg) {
        if ($arg === '--write-doc' || str_starts_with($arg, '--write-doc=')) {
            $writeArg = $arg;
            break;
        }
    }

    if ($writeArg !== null) {
        $target = $root . '/_docs/datenbankstruktur.md';
        if (str_starts_with($writeArg, '--write-doc=')) {
            $rawTarget = substr($writeArg, strlen('--write-doc='));
            $target = str_starts_with($rawTarget, '/') ? $rawTarget : $root . '/' . $rawTarget;
        }
        $snapshot = schema_snapshot($pdo, $database);
        $markdown = render_schema_markdown($snapshot, $database);
        $dir = dirname($target);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($target, $markdown . "\n");
        fwrite(STDOUT, "Datenbankstruktur geschrieben: {$target}\n");
        fwrite(STDOUT, "Tabellen: " . count($snapshot['tables']) . "\n");
        exit(0);
    }

    usage();
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, "Remote-DB-Fehler: " . $e->getMessage() . "\n");
    exit(1);
}
