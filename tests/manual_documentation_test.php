<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$required = [
    '_manual/README.md',
    '_manual/01-systemueberblick.md',
    '_manual/02-webserver-installation.md',
    '_manual/03-microsoft-365.md',
    '_manual/04-betrieb-und-backup.md',
    '_manual/05-deployment-und-updates.md',
    '_manual/06-integrationen.md',
    '_manual/07-sicherheit-und-notfall.md',
    '_manual/env.example',
    '_manual/CHANGELOG.md',
    'AGENTS.md',
];

foreach ($required as $relativePath) {
    $path = $root.'/'.$relativePath;
    if (!is_file($path) || (int)filesize($path) < 20) {
        throw new RuntimeException('Pflichtdokument fehlt oder ist leer: '.$relativePath);
    }
}

$manual = implode("\n", array_map(
    static fn(string $relativePath): string => (string)file_get_contents($root.'/'.$relativePath),
    array_filter($required, static fn(string $path): bool => str_starts_with($path, '_manual/'))
));

foreach ([
    'PHP 8.5',
    'pdo_mysql',
    'Microsoft Login',
    'Shared Mailboxes',
    'Systemmail',
    'OneDrive',
    'rclone',
    'schema_migrations',
    'APP_KEY',
    'Wiederherstellung',
] as $requiredTopic) {
    if (!str_contains($manual, $requiredTopic)) {
        throw new RuntimeException('Pflichtthema fehlt im Betriebshandbuch: '.$requiredTopic);
    }
}

$agentInstructions = (string)file_get_contents($root.'/AGENTS.md');
if (!str_contains($agentInstructions, '_manual/CHANGELOG.md')) {
    throw new RuntimeException('Die Pflegepflicht für das Betriebshandbuch ist nicht verankert.');
}

echo "manual documentation test passed\n";
