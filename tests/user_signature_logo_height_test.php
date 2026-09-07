<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$frontController = (string)file_get_contents($root.'/app/Views/UserSignatureRenderer.php');
$controller = (string)file_get_contents($root.'/app/Views/users/signature.php');

foreach ([
    '{logo_url:70}',
    '\\{logo_url:(\\d{1,3})\\}',
    'max(10, min(300, (int)$match[3]))',
    "preg_replace('/\\{logo_url:\\d{1,3}\\}/i'",
] as $needle) {
    if (!str_contains($frontController, $needle)) {
        throw new RuntimeException('Dynamic signature logo height is incomplete: '.$needle);
    }
}

if (!str_contains($controller, "'{logo_url:70}'") || !str_contains($controller, 'Die Zahl legt die Logohöhe in Pixel fest')) {
    throw new RuntimeException('Signature editor does not expose the dynamic logo height variable');
}

fwrite(STDOUT, "user signature logo height test passed\n");
