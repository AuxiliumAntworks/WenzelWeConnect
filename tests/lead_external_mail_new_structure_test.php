<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/LeadExternalMailController.php');
$service = (string) file_get_contents($root.'/app/Services/LeadExternalMailService.php');
$view = (string) file_get_contents($root.'/app/Views/leads/send-external.php');
$detail = (string) file_get_contents($root.'/app/Admin/lead_detail_view.php');
$settings = (string) file_get_contents($root.'/app/Http/Controller/MailTemplateSettingsController.php');
$frontController = (string) file_get_contents($root.'/public/index.php');

foreach ([
    "->get('/admin/leads/send-external', [LeadExternalMailController::class, 'show'], 'offers.mail')" => $routes,
    "->post('/admin/leads/send-external', [LeadExternalMailController::class, 'send'], 'offers.mail')" => $routes,
    'function show(): void' => $controller,
    'function send(): void' => $controller,
    "Auth::requirePermission('offers.mail')" => $service,
    'csrf_check()' => $service,
    'wenzel_valid_email_or_empty' => $service,
    'document_ids' => $service,
    'wenzel_send_mail_with_attachments' => $service,
    'wenzel_mail_apply_global_signature' => $service,
    'lead.mail.external.sent' => $service,
    'INSERT INTO lead_mail_log' => $service,
    'name="to_email"' => $view,
    'name="body"' => $view,
    'name="document_ids[]"' => $view,
    'Extern senden' => $view,
    '/admin/leads/send-external?id=' => $detail,
    "\$canSendLeadMail = \\App\\Auth\\Auth::can('offers.mail')" => $detail,
    'lead_external_mail_sent' => $detail,
    'lead_mail_external_subject' => $settings,
    'lead_mail_external_body' => $settings,
    'lead_mail_external_eyebrow' => $frontController,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        fwrite(STDERR, "Missing external lead mail invariant: {$needle}\n");
        exit(1);
    }
}

if (str_contains($view, 'name="attach_pdf"')) {
    fwrite(STDERR, "External lead mail must only offer stored lead documents.\n");
    exit(1);
}

echo "lead_external_mail_new_structure_test: ok\n";
