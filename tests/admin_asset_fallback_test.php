<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/app/Security/LocalRedirectPath.php';

use App\Security\LocalRedirectPath;

$default = '/asset/public-logo';
$cases = [
    'https://evil.example'=>'/asset/public-logo',
    '/asset/public-logo-dark'=>'/asset/public-logo-dark',
    '//evil.example/asset.svg'=>'/asset/public-logo',
    'asset/relative.svg'=>'/asset/public-logo',
    '/asset/logo.svg?variant=dark'=>'/asset/logo.svg?variant=dark',
];
foreach ($cases as $input => $expected) {
    $actual = LocalRedirectPath::allowlisted($input, $default);
    if ($actual !== $expected) {
        fwrite(STDERR, 'unexpected asset fallback for '.var_export($input, true).': '.var_export($actual, true)."\n");
        exit(1);
    }
}

$source = file_get_contents(dirname(__DIR__).'/app/Services/BrandAssetService.php');
if ($source === false
    || !str_contains($source, 'LocalRedirectPath::allowlisted(')
    || !str_contains($source, 'redirect($fallback);')) {
    fwrite(STDERR, "admin asset redirects must use the allowlisted fallback path\n");
    exit(1);
}

fwrite(STDOUT, "admin asset fallback tests passed\n");
