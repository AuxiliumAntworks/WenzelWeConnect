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

        if (preg_match_all('/\b(curl_close|curl_share_close|finfo_close|imagedestroy)\s*\(/', $source, $matches)) {
            $deprecatedCalls[] = substr($file->getPathname(), strlen($root) + 1).': '.implode(', ', array_unique($matches[1]));
        }
    }
}

if ($deprecatedCalls !== []) {
    throw new RuntimeException(
        'Seit PHP 8.5 veraltete Ressourcenfreigaben gefunden: '.implode(', ', $deprecatedCalls)
    );
}

echo "PHP 8.5 cURL/GD/Fileinfo compatibility test passed\n";
