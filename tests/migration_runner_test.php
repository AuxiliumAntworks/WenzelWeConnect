<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/bootstrap.php';

use App\Database\MigrationRunner;

$fail = static function (string $message): never {
    fwrite(STDERR, $message."\n");
    exit(1);
};
$assert = static function (bool $condition, string $message) use ($fail): void {
    if (!$condition) { $fail($message); }
};

$directory = sys_get_temp_dir().'/wenzel-migrations-'.bin2hex(random_bytes(6));
if (!mkdir($directory, 0700, true) && !is_dir($directory)) { $fail('temporary migration directory could not be created'); }
try {
    file_put_contents($directory.'/001_first.sql', "CREATE TABLE example (id INTEGER PRIMARY KEY, label TEXT);\nINSERT INTO example(label) VALUES ('one; still one');\n");
    file_put_contents($directory.'/002_second.sql', "-- comment with ;\nINSERT INTO example(label) VALUES ('two');\n");
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $runner = new MigrationRunner($pdo, $directory);

    $assert(count($runner->discover()) === 2, 'runner must discover every SQL migration');
    $assert(count($runner->status()['pending']) === 2, 'new database must report both migrations pending');
    $assert(count($runner->migrate(true)) === 2 && count($runner->status()['pending']) === 2, 'dry-run must not record migrations');
    $executed = $runner->migrate();
    $assert(array_column($executed, 'migration') === ['001_first.sql', '002_second.sql'], 'migrations must run in filename order');
    $assert((int)$pdo->query('SELECT COUNT(*) FROM example')->fetchColumn() === 2, 'migration SQL must be executed completely');
    $assert(count($runner->status()['applied']) === 2 && $runner->status()['pending'] === [], 'successful migrations must be recorded');

    file_put_contents($directory.'/003_failing.sql', "INSERT INTO missing_table VALUES (1);\n");
    file_put_contents($directory.'/004_never.sql', "INSERT INTO example(label) VALUES ('never');\n");
    try { $runner->migrate(); $fail('failing migration must throw'); } catch (PDOException) {}
    $applied = $runner->applied();
    $assert(!isset($applied['003_failing.sql']) && !isset($applied['004_never.sql']), 'failed and subsequent migrations must remain unrecorded');
    $assert((int)$pdo->query("SELECT COUNT(*) FROM example WHERE label='never'")->fetchColumn() === 0, 'runner must stop after the first failure');

    unlink($directory.'/003_failing.sql');
    unlink($directory.'/004_never.sql');
    file_put_contents($directory.'/001_first.sql', "SELECT 1;\n");
    try { $runner->status(); $fail('changed applied migration must be rejected'); } catch (RuntimeException $e) {
        $assert(str_contains($e->getMessage(), 'verändert'), 'checksum mismatch must be reported clearly');
    }

    $baselineDirectory = $directory.'/baseline';
    mkdir($baselineDirectory);
    file_put_contents($baselineDirectory.'/001_existing.sql', 'CREATE TABLE must_not_run (id INTEGER);');
    $baselinePdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $baseline = new MigrationRunner($baselinePdo, $baselineDirectory);
    $assert($baseline->baseline() === ['001_existing.sql'], 'baseline must record every discovered migration');
    $assert((int)$baselinePdo->query("SELECT COUNT(*) FROM sqlite_master WHERE name='must_not_run'")->fetchColumn() === 0, 'baseline must never execute migration SQL');
} finally {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($directory);
}

$realPdo = new PDO('sqlite::memory:');
$realRunner = new MigrationRunner($realPdo, dirname(__DIR__).'/_database/migrations');
$realMigrations = $realRunner->discover();
$assert(count($realMigrations) >= 239, 'all historical migrations must be discoverable');
$assert(count(array_unique(array_column($realMigrations, 'migration'))) === count($realMigrations), 'migration filenames must be unique identifiers');
$assert(count($realRunner->baseline()) === count($realMigrations), 'baseline must record the complete historical migration set');
$assert(count($realRunner->applied()) === count($realMigrations), 'every historical migration must be visible as applied after baseline');

$runnerSource = (string)file_get_contents(dirname(__DIR__).'/app/Database/MigrationRunner.php');
$assert(
    str_contains($runnerSource, '$stmt->closeCursor();')
    && str_contains($runnerSource, '$batchStmt->closeCursor();')
    && str_contains($runnerSource, '$releaseStmt->closeCursor();'),
    'migration runner must close scalar MySQL result sets before executing the next query'
);

fwrite(STDOUT, 'migration runner tests passed ('.count($realMigrations)." migrations discovered)\n");
