<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$scanPaths = [$root.'/app', $root.'/public'];
$deprecatedCalls = [];

foreach ($scanPaths as $scanPath) {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scanPath, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $source = file_get_contents($file->getPathname());
        if ($source === false) {
            throw new RuntimeException('PHP-Datei konnte nicht gelesen werden: '.$file->getPathname());
        }

        if (preg_match('/\bcurl_close\s*\(/', $source) === 1) {
            $deprecatedCalls[] = substr($file->getPathname(), strlen($root) + 1);
        }
    }
}

if ($deprecatedCalls !== []) {
    throw new RuntimeException(
        'Seit PHP 8.5 veraltete curl_close()-Aufrufe gefunden: '.implode(', ', $deprecatedCalls)
    );
}

echo "PHP 8.5 cURL compatibility test passed\n";
