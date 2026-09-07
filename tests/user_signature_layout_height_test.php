<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root.'/app/Http/Controller/UserSignatureController.php');
$controller .= file_get_contents($root.'/app/Views/users/signature.php');
$css = (string)file_get_contents($root.'/public/assets/admin/admin-pro.css');

if (!str_contains($controller, 'uk-grid-small w-signature-grid')) {
    throw new RuntimeException('Signature page-specific grid class is missing');
}

foreach ([
    '.w-signature-grid{',
    'align-items:flex-start;',
    '.w-signature-grid > * > .w-card,',
    '.w-signature-layout-grid{',
    '.w-signature-layout-grid > * > .w-card,',
    'height:auto;',
] as $needle) {
    if (!str_contains($css, $needle)) {
        throw new RuntimeException('Signature card height override is incomplete: '.$needle);
    }
}

fwrite(STDOUT, "user signature layout height test passed\n");
