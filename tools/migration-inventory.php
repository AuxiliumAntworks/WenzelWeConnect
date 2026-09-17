<?php
declare(strict_types=1);

// Intentionally no application bootstrap, Env, PDO or MigrationRunner instance.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/app/Database/MigrationRunner.php';
require_once dirname(__DIR__).'/app/Database/MigrationInventory.php';
$options = getopt('', ['snapshot:', 'migrations:', 'format:', 'help']);
if (isset($options['help'])) {
    echo "Offline, ohne Datenbankzugriff:\nphp tools/migration-inventory.php --snapshot=beleg.json [--migrations=verzeichnis] [--format=json|markdown]\n";
    exit(0);
}
try {
    $path = $options['snapshot'] ?? '';
    if (!is_string($path) || !is_file($path)) { throw new InvalidArgumentException('Lokaler JSON-Beleg fehlt (--snapshot).'); }
    $format = $options['format'] ?? 'json';
    if (!in_array($format, ['json','markdown'], true)) { throw new InvalidArgumentException('Format muss json oder markdown sein.'); }
    $data = file_get_contents($path);
    if ($data === false) { throw new RuntimeException('Beleg nicht lesbar.'); }
    $snapshot = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($snapshot)) { throw new InvalidArgumentException('Beleg muss ein JSON-Objekt sein.'); }
    $report = \App\Database\MigrationInventory::build($options['migrations'] ?? dirname(__DIR__).'/_database/migrations', $snapshot);
    $report['snapshot_sha256'] = hash('sha256', $data);
    echo $format === 'markdown' ? \App\Database\MigrationInventory::markdown($report) : json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Inventar nicht erstellt: '.$error->getMessage()."\n");
    exit(1);
}
