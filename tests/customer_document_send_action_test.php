<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/CustomerDocumentController.php');
$view = file_get_contents($root.'/app/Views/documents/show.php');

if (!is_string($controller) || !is_string($view)) {
    throw new RuntimeException('Dokumentversand-Quelldateien fehlen.');
}

foreach ([
    "\$action === 'release_and_send'",
    "\$document['public_token'] = \$token",
    'CustomerDocumentService::sendLinkMail',
    "['source'=>'document_send']",
] as $needle) {
    if (!str_contains($controller, $needle)) { throw new RuntimeException('Kombinierter Dokumentversand fehlt: '.$needle); }
}

foreach ([
    'Dokument senden',
    'id="document-send"',
    "\$status === 'approved' ? 'release_and_send' : 'send_contact'",
    'name="recipient_email"',
    'name="mail_subject"',
    'name="mail_message"',
] as $needle) {
    if (!str_contains($view, $needle)) { throw new RuntimeException('Dokumentversand-Oberfläche fehlt: '.$needle); }
}

echo "customer document send action test passed\n";
