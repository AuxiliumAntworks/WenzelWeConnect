<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app'));
$declared = [];
$imports = [];

foreach ($iterator as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $source = file_get_contents($file->getPathname());
    if ($source === false) {
        fwrite(STDERR, 'Datei konnte nicht gelesen werden: '.$file->getPathname().PHP_EOL);
        exit(2);
    }

    preg_match('~namespace\s+([A-Za-z0-9_\\\\]+)\s*;~', $source, $namespaceMatch);
    $namespace = $namespaceMatch[1] ?? '';
    preg_match_all('~(?:final\s+|abstract\s+)?(?:class|interface|trait|enum)\s+([A-Za-z_][A-Za-z0-9_]*)~', $source, $classMatches);
    foreach ($classMatches[1] as $className) {
        $declared[$namespace.($namespace !== '' ? '\\' : '').$className] = true;
    }

    preg_match_all('~^use\s+(App\\\\[A-Za-z0-9_\\\\]+)(?:\s+as\s+[A-Za-z0-9_]+)?\s*;~m', $source, $importMatches);
    foreach ($importMatches[1] as $className) {
        $imports[$className][] = substr($file->getPathname(), strlen($root) + 1);
    }
}

$missing = [];
foreach ($imports as $className => $files) {
    if (!isset($declared[$className])) {
        $missing[$className] = $files;
    }
}

if ($missing !== []) {
    ksort($missing);
    fwrite(STDERR, "Nicht auflösbare App-Klassenimporte gefunden:\n");
    foreach ($missing as $className => $files) {
        fwrite(STDERR, '- '.$className.' in '.implode(', ', $files).PHP_EOL);
    }
    exit(1);
}

echo "Alle App-Klassenimporte sind auflösbar.\n";
