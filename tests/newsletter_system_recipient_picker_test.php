<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$routes=file_get_contents($root.'/app/Http/routes.php') ?: '';
$controller=file_get_contents($root.'/app/Http/Controller/NewsletterController.php') ?: '';
$view=file_get_contents($root.'/app/Views/newsletters/campaign-edit.php') ?: '';
$javascript=file_get_contents($root.'/public/assets/admin/newsletters.js') ?: '';

foreach ([
    '/system/newsletters/system-recipient-preset',
    "[NewsletterController::class, 'systemRecipientPreset']",
] as $needle) {
    if (!str_contains($routes,$needle)) { throw new RuntimeException('Systemempfänger-Route fehlt: '.$needle); }
}
foreach (['public function systemRecipientPreset', 'customerContactPreset($contactId)', "'recipient_context'=>(array)\$preset['recipient_context']"] as $needle) {
    if (!str_contains($controller,$needle)) { throw new RuntimeException('Systemempfänger-Validierung fehlt: '.$needle); }
}
foreach (['data-system-contact-search', 'data-system-contact-results', 'data-system-recipient-summary', 'value="system"'] as $needle) {
    if (!str_contains($view,$needle)) { throw new RuntimeException('Systemempfänger-Auswahl fehlt: '.$needle); }
}
if (str_contains($view,"!\$systemRecipientModeAvailable")) {
    throw new RuntimeException('Die Systemquelle wird weiterhin ohne vorhandenen Preset-Kontext deaktiviert.');
}
foreach (['searchSystemRecipients', 'selectSystemRecipient', '/system/leads/contact-search?q=', '/system/newsletters/system-recipient-preset?contact_id=', 'Bitte einen Systemkontakt auswählen.'] as $needle) {
    if (!str_contains($javascript,$needle)) { throw new RuntimeException('Systemempfänger-Livesuche fehlt: '.$needle); }
}

echo "newsletter system recipient picker test passed\n";
