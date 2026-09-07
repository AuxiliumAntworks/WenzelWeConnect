<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = (string)file_get_contents($root.'/app/Http/Controller/UserSignatureController.php');
$controller .= file_get_contents($root.'/app/Views/users/signature.php');

foreach ([
    'uk-grid-small w-signature-layout-grid',
    'uk-width-1-2@l',
    'id="signatureLivePreview"',
    'editor.events.on("change"',
    'renderPreview(editor.value)',
] as $needle) {
    if (!str_contains($controller, $needle)) {
        throw new RuntimeException('Signature live preview layout is incomplete: '.$needle);
    }
}

fwrite(STDOUT, "user signature live preview test passed\n");
