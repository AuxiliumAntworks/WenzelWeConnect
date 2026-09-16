<?php

$root = dirname(__DIR__);
$files = glob($root.'/app/Views/system/*.php') ?: [];

if (!$files) {
    throw new RuntimeException('Keine System-Views gefunden.');
}

foreach ($files as $file) {
    $source = file_get_contents($file);
    if ($source === false) {
        throw new RuntimeException('System-View konnte nicht gelesen werden: '.basename($file));
    }
    if (!preg_match('/<\?(?:php\s|=)/', $source)) {
        throw new RuntimeException('System-View enthält keinen gültigen PHP-Tag: '.basename($file));
    }
    if (str_starts_with($source, '<?php\\n') || preg_match('/^use App\\\\\\\\/m', $source)) {
        throw new RuntimeException('System-View enthält literale Escape-Sequenzen im PHP-Dateikopf: '.basename($file));
    }
    if (str_contains($source, 'Database::') && !str_contains($source, 'use App\\Core\\Database;')) {
        throw new RuntimeException('System-View verwendet Database ohne Import: '.basename($file));
    }
}

echo "System-Views besitzen gültige PHP-Dateiköpfe.\n";
