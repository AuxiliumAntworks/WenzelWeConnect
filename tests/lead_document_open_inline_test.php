<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$service = (string) file_get_contents($root.'/app/Http/Controller/LeadDocumentController.php');
$view = (string) file_get_contents($root.'/app/Admin/lead_detail_view.php');

foreach ([
    "\$openInline = (string) (\$_GET['disposition'] ?? '') === 'inline'",
    "(\$openInline ? 'inline' : 'attachment')",
] as $needle) {
    if (!str_contains($service, $needle)) {
        fwrite(STDERR, "Missing inline document response invariant: {$needle}\n");
        exit(1);
    }
}

foreach ([
    '&disposition=inline',
    'target="_blank"',
    'rel="noopener"',
    'Dokument in neuem Fenster öffnen',
    '<span uk-icon="external-link"></span> Öffnen',
] as $needle) {
    if (!str_contains($view, $needle)) {
        fwrite(STDERR, "Missing lead document open action: {$needle}\n");
        exit(1);
    }
}

if (!str_contains($view, 'aria-label="Dokument herunterladen"')) {
    fwrite(STDERR, "Existing lead document download action must remain available.\n");
    exit(1);
}

echo "lead_document_open_inline_test: ok\n";
