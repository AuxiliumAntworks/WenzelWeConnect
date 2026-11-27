<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$service = (string) file_get_contents($root.'/app/Services/LeadEmailImportService.php');
$service .= (string)file_get_contents(__DIR__.'/../app/Http/Controller/LeadEmailImportController.php');
$view = (string) file_get_contents($root.'/app/Views/leads/email-import.php');
$legacy = (string) file_get_contents($root.'/public/index.php').(string) file_get_contents($root.'/app/Services/LeadDocumentStorageService.php');
foreach ([
    "->get('/system/leads/email-import', [LeadEmailImportController::class, 'show'], 'customers.edit', true)" => $routes,
    "->post('/system/leads/email-import', [LeadEmailImportController::class, 'import'], 'customers.edit', true)" => $routes,
    "Auth::requirePermission('customers.edit')" => $service,
    'csrf_check()' => $service,
    '\\App\\Services\\LeadMailImportService::import' => $service,
    '\App\Services\M365SelectionService::saveLast' => $service,
    "\$importMode = 'eml'" => $service,
    "redirect(\$url.'#lead-documents')" => $service,
    'message_id' => $view,
    'name="import_mode" value="eml"' => $view,
    'Ganze Mail als .eml hinzufügen' => $view,
] as $needle => $haystack) {
    if (!str_contains($haystack, $needle)) {
        fwrite(STDERR, "Missing lead email-import invariant: {$needle}\n");
        exit(1);
    }
}
$importSource = $legacy.(string)file_get_contents($root.'/app/Services/LeadMailImportService.php').(string)file_get_contents($root.'/app/Services/LeadMailMessageService.php');
foreach ([
    "['eml', 'mail_with_attachments', 'mail_only', 'attachments_only']",
    "\App\Services\GraphClient::raw(\$base.'/messages/'",
    "'message/rfc822'",
    "],'outlook_mail',\$projectRoot)",
    "'eml'=>\$emlSaved",
    'if(!$pdo->inTransaction()) \\App\\Services\\LeadMailImportSchemaService::ensure($pdo);',
    'if($pdo->inTransaction())$pdo->rollBack();',
] as $emlInvariant) {
    if (!str_contains($importSource, $emlInvariant)) {
        fwrite(STDERR, "Missing complete .eml import invariant: {$emlInvariant}\n");
        exit(1);
    }
}
foreach (['mail_with_attachments', 'mail_only', 'attachments_only', '<select'] as $obsoleteChoice) {
    if (str_contains($view, $obsoleteChoice)) {
        fwrite(STDERR, "Obsolete lead email-import choice remains: {$obsoleteChoice}\n");
        exit(1);
    }
}
if (str_contains($legacy, "if(\$path==='/system/leads/email-import')") || str_contains($legacy, "if (\$path === '/system/leads/email-import')")) {
    fwrite(STDERR, "Legacy lead email-import route remains active.\n");
    exit(1);
}
foreach (['\\App\\Services\\LeadMailImportService::import(\\current_user_id(), $pdo,$leadId', '\App\Views\M365MailboxRenderer::selection($selection,$folders', 'Legacy reference; the active endpoint is handled by LeadEmailImportController'] as $needle) {
    if (str_contains($legacy, $needle)) {
        fwrite(STDERR, "Legacy lead email-import implementation remains: {$needle}\n");
        exit(1);
    }
}
echo "lead_email_import_new_structure_test: ok\n";
