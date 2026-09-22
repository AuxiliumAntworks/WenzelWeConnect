<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$scanRoots = [
    'app/Admin',
    'app/Views',
    'public/admin',
    'public/assets/admin',
    'public/assets/design-system',
    'public/error-500.html',
];

$patterns = [
    'decorative-gradient' => '/\b(?:radial-gradient|linear-gradient)\s*\(/i',
    'decorative-blur' => '/\b(?:filter|backdrop-filter)\s*:\s*blur\s*\(/i',
    'hero-pattern' => '/\b[a-z0-9_-]*hero[a-z0-9_-]*\b/i',
    'orb-bokeh' => '/\b(?:orb|bokeh)\b/i',
    'large-radius' => '/border-radius\s*:\s*(?:9px|[1-9][0-9]+px)/i',
];

$allowedLineFragmentsByRule = [
    'hero-pattern' => [
        'w-public-hero',
        'public-hero',
        'Public Hero',
        'Public-Hero',
    ],
];

$allowedExtensions = ['css' => true, 'php' => true, 'html' => true, 'js' => true];
$skipFragments = [
    '/vendor/',
    '.min.js',
    '.min.css',
    '/uikit',
];

$findings = [];

foreach ($scanRoots as $relativeRoot) {
    $path = $root.'/'.$relativeRoot;
    if (is_file($path)) {
        scanFile($path, $root, $patterns, $allowedExtensions, $skipFragments, $allowedLineFragmentsByRule, $findings);
        continue;
    }
    if (!is_dir($path)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo instanceof SplFileInfo || !$fileInfo->isFile()) {
            continue;
        }
        scanFile($fileInfo->getPathname(), $root, $patterns, $allowedExtensions, $skipFragments, $allowedLineFragmentsByRule, $findings);
    }
}

if (!$findings) {
    fwrite(STDOUT, "[OK] Keine Grafikrichtlinien-Risikosignale gefunden.\n");
    exit(0);
}

foreach ($findings as $finding) {
    fwrite(STDOUT, '[WARN] '.$finding['rule'].' '.$finding['file'].':'.$finding['line'].' '.$finding['excerpt']."\n");
}

fwrite(STDOUT, '[INFO] '.count($findings)." Risikosignale gefunden. /system/offers/ ist die SOLL-Referenz; Treffer sind manuell gegen diese Referenz zu bewerten.\n");
exit(0);

/**
 * @param array<string,string> $patterns
 * @param array<string,bool> $allowedExtensions
 * @param array<int,string> $skipFragments
 * @param array<string,array<int,string>> $allowedLineFragmentsByRule
 * @param array<int,array{rule:string,file:string,line:int,excerpt:string}> $findings
 */
function scanFile(string $path, string $root, array $patterns, array $allowedExtensions, array $skipFragments, array $allowedLineFragmentsByRule, array &$findings): void
{
    $relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
    foreach ($skipFragments as $fragment) {
        if (str_contains($relative, $fragment)) {
            return;
        }
    }

    $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    if (!isset($allowedExtensions[$extension])) {
        return;
    }

    $lines = file($path);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $index => $line) {
        foreach ($patterns as $rule => $pattern) {
            if (!preg_match($pattern, $line)) {
                continue;
            }
            foreach ($allowedLineFragmentsByRule[$rule] ?? [] as $allowedFragment) {
                if (str_contains($line, $allowedFragment)) {
                    continue 2;
                }
            }
            $findings[] = [
                'rule' => $rule,
                'file' => $relative,
                'line' => $index + 1,
                'excerpt' => trim(mb_substr((string)preg_replace('/\s+/', ' ', $line), 0, 180, 'UTF-8')),
            ];
        }
    }
}
