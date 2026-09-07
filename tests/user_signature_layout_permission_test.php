<?php

declare(strict_types=1);

$root=dirname(__DIR__);
$controller=(string)file_get_contents($root.'/app/Http/Controller/UserSignatureController.php');
$controller .= file_get_contents($root.'/app/Views/users/signature.php');

foreach ([
    'Auth::isSuperadmin($userId)' => 'Superadmin-Prüfung',
    "\$_POST['action'] ?? '') === 'save_layout'" => 'Layout-Speicheraktion',
    'if (!$isSuperadmin)' => 'serverseitige Berechtigungsprüfung',
    'App\Services\SignatureTemplateService::saveTemplateHtml' => 'zentrale Layoutspeicherung',
    'signature.layout.updated' => 'Audit-Eintrag',
    'id="signature-layout"' => 'Layouteditor',
    'js-signature-layout-editor' => 'Rich-Text-Editor',
] as $needle=>$label) {
    if (!str_contains($controller,$needle)) { throw new RuntimeException($label.' fehlt.'); }
}

$guard=strpos($controller,'if (!$isSuperadmin)');
$save=strpos($controller,'\\App\\Services\\SignatureTemplateService::saveTemplateHtml');
if ($guard === false || $save === false || $guard > $save) {
    throw new RuntimeException('Das zentrale Signaturlayout wird vor der Superadmin-Prüfung gespeichert.');
}

echo "user signature layout permission test passed\n";
