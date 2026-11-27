<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/LeadInternalMailController.php');
$service = (string) file_get_contents($root.'/app/Services/LeadInternalMailService.php');
$view = (string) file_get_contents($root.'/app/Views/leads/send-internal.php');
$detail = (string) file_get_contents($root.'/app/Admin/lead_detail_view.php');
$legacy = (string) file_get_contents($root.'/public/index.php');

foreach ([
    "->get('/system/leads/send-internal', [LeadInternalMailController::class, 'show'], 'offers.mail', true)",
    "->post('/system/leads/send-internal', [LeadInternalMailController::class, 'send'], 'offers.mail', true)",
] as $needle) {
    if (!str_contains($routes, $needle)) {
        fwrite(STDERR, "Missing internal lead mail route: {$needle}\n");
        exit(1);
    }
}
foreach (['function show(): void', 'function send(): void'] as $needle) {
    if (!str_contains($controller, $needle)) {
        fwrite(STDERR, "Missing internal lead mail controller method: {$needle}\n");
        exit(1);
    }
}
if (!str_contains($service, 'use App\\Auth\\Auth;') || str_contains($service, 'use App\\Core\\Auth;')) {
    fwrite(STDERR, "Lead internal mail service imports the wrong Auth class\n");
    exit(1);
}
foreach (["Auth::requirePermission('offers.mail')", 'csrf_check()', '\App\Services\MailDeliveryService::attachments', 'lead.mail.internal.sent', "LeadMailWriteScope::append(\$pdo,'lead_mail_log'"] as $needle) {
    if (!str_contains($service, $needle)) {
        fwrite(STDERR, "Missing internal lead mail invariant: {$needle}\n");
        exit(1);
    }
}
foreach (['recipient_contact_ids[]', 'senderOptions', 'document_ids[]', 'attach_pdf'] as $needle) {
    if (!str_contains($view, $needle)) {
        fwrite(STDERR, "Missing internal lead mail view element: {$needle}\n");
        exit(1);
    }
}
foreach (['wc-button wc-button--secondary', '/system/leads/send-internal?id=', 'Intern senden'] as $needle) {
    if (!str_contains($detail, $needle)) {
        fwrite(STDERR, "Missing internal lead mail action-area invariant: {$needle}\n");
        exit(1);
    }
}
if (str_contains($legacy, "if (\$path==='/system/leads/send-internal')") || str_contains($legacy, "if(\$path==='/system/leads/send-internal')")) {
    fwrite(STDERR, "Legacy internal lead mail route remains active.\n");
    exit(1);
}
foreach (['lead.mail.internal.sent', '\App\Services\MailDeliveryService::attachments($to,$subject'] as $needle) {
    if (str_contains($legacy, $needle)) {
        fwrite(STDERR, "Legacy internal lead mail implementation remains: {$needle}\n");
        exit(1);
    }
}

echo "lead_internal_mail_new_structure_test: ok\n";
