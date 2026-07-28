<?php
declare(strict_types=1);

$source = file_get_contents(dirname(__DIR__).'/public/index.php');
if ($source === false) {
    throw new RuntimeException('Frontcontroller konnte nicht gelesen werden.');
}

if (!str_contains($source, "in_array(\$path, ['/asset/favicon', '/favicon.ico'], true)")) {
    throw new RuntimeException('Die Standardroute /favicon.ico ist nicht an das konfigurierte Favicon angebunden.');
}

echo "favicon route test passed\n";
