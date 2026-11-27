<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$routes = (string) file_get_contents($root.'/app/Http/routes.php');
$controller = (string) file_get_contents($root.'/app/Http/Controller/LeadExternalMailController.php');
$service = (string) file_get_contents($root.'/app/Services/LeadExternalMailService.php');
$view = (string) file_get_contents($root.'/app/Views/leads/send-external.php');
$detail = (string) file_get_contents($root.'/app/Admin/lead_detail_view.php');
$list = (string) file_get_contents($root.'/app/Views/leads/index.php');
$composeScript = (string) file_get_contents($root.'/public/assets/admin/lead-mail-compose.js');
$settings = (string) file_get_contents($root.'/app/Services/MailTemplateSettingsService.php');
$frontController = (string) file_get_contents($root.'/public/index.php');
$newsletterService = (string) file_get_contents($root.'/app/Services/NewsletterService.php');
$migration = (string) file_get_contents($root.'/_database/migrations/300_lead_customer_mail_drafts.sql');

foreach ([
    '->get(\'/system/leads/send-external\', [LeadExternalMailController::class, \'show\'], \'offers.mail\', true)' => $routes,
    '->post(\'/system/leads/send-external\', [LeadExternalMailController::class, \'send\'], \'offers.mail\', true)' => $routes,
    'function show(): void' => $controller,
    'function send(): void' => $controller,
    'Auth::requirePermission(\'offers.mail\')' => $service,
    'Auth::requirePermission(\'customers.edit\')' => $service,
    'csrf_check()' => $service,
    '\\App\\Services\\MailAddressService::validOrEmpty' => $service,
    'customer_contact_id' => $service,
    '\\App\\Services\\MailDeliveryService::attachments' => $service,
    'App\\Services\\UserSignatureService::effectiveValues' => $service,
    'App\\Services\\SignatureTemplateService::renderHtml' => $service,
    'w-user-mail-signature' => $service,
    'absoluteSignatureUrl' => $service,
    '\\App\\Services\\MailBadgeService::withoutBadge' => $service,
    '\\App\\Services\\LeadMailTemplateService::contentHtml' => $service,
    'NewsletterService::infoMailFrameHtml' => $service,
    'public static function infoMailFrameHtml' => $newsletterService,
    '<!doctype html><html>' => $newsletterService,
    'font-size:16px;line-height:1.65;color:#252a35;text-align:left' => $newsletterService,
    'lead.mail.customer.sent' => $service,
    'lead.mail.customer.draft_saved' => $service,
    'lead.mail.customer.test_sent' => $service,
    '\\App\\Services\\MailDeliveryService::attachments($testRecipient, $subject, $body, $fromEmail, $fromName, $reply, $attachments, \'\', \'\'' => $service,
    '\'[TEST] \'' => $service,
    'INSERT INTO leads' => $service,
    '"mail","open"' => $service,
    '"weconnect_mail_draft"' => $service,
    'SET status_code="completed",source="weconnect_mail"' => $service,
    'parent_lead_id' => $service,
    'LeadDocumentStorageService::upload' => $service,
    "LeadMailWriteScope::append(\$pdo,'lead_mail_log'" => $service,
    'App\\Core\\DatabaseSchema::hasColumn($pdo, \'lead_mail_log\', \'bcc_email\')' => $service,
    'enctype="multipart/form-data"' => $view,
    'name="customer_id"' => $view,
    'name="customer_contact_id"' => $view,
    'name="body"' => $view,
    'name="cc_email"' => $view,
    'name="bcc_email"' => $view,
    'name="documents[]"' => $view,
    'Signatur' => $view,
    'Entwurf speichern' => $view,
    'Mail jetzt senden' => $view,
    'name="mail_action" value="send"' => $view,
    'name="mail_action" value="test"' => $view,
    'Testmail an mich' => $view,
    'test_mail_sent' => $view,
    '/vendor/jodit/jodit.min.js' => $view,
    '/system/leads/send-external?id=' => $detail,
    '/system/leads/send-external?mail_lead_id=' => $detail,
    'Mail an Kunde' => $detail,
    'Mail-Entwurf öffnen' => $detail,
    '$canWriteCustomerMail = $canSendLeadMail && \\App\\Auth\\Auth::can(\'customers.edit\')' => $detail,
    'Ui::button(\'Mail an Kunde\', $leadUrl(\'/system/leads/send-external\')' => $list,
    '$canSendLeadMail = \\App\\Auth\\Auth::can(\'offers.mail\')' => $detail,
    'customer_mail_sent' => $detail,
    '/system/leads/customer-search' => $composeScript,
    '/system/leads/contact-search' => $composeScript,
    'window.Jodit.make' => $composeScript,
    'lead_mail_external_subject' => $settings,
    'lead_mail_external_body' => $settings,
    'lead_mail_external_eyebrow' => file_get_contents($root.'/app/Services/MailBadgeService.php'),
    'function sanitize' => file_get_contents($root.'/app/Services/LeadContentService.php'),
    'return \'<div class="w-editor-content">\'.self::sanitize($value).\'</div>\';' => file_get_contents($root.'/app/Services/LeadContentService.php'),
    'public static function contentHtml' => file_get_contents($root.'/app/Services/LeadMailTemplateService.php'),
    'ADD COLUMN IF NOT EXISTS bcc_email' => $migration,
] as $needle => $source) {
    if (!str_contains($source, $needle)) {
        fwrite(STDERR, "Missing external lead mail invariant: {$needle}\n");
        exit(1);
    }
}

if (str_contains($view, 'name="to_email"') || str_contains($view, 'name="document_ids[]"')) {
    fwrite(STDERR, 'Customer mail must derive its recipient from the selected contact and use uploaded attachments.
');
    exit(1);
}

if (str_contains($service, 'TESTMAIL · Kundenmail an')) {
    fwrite(STDERR, 'Test recipient details must not be rendered into the mail body.
');
    exit(1);
}

if (str_contains($service, '\\App\\Services\\MailBadgeService::value(\'lead_mail_external_eyebrow\'')) {
    fwrite(STDERR, 'Customer lead mail must not render the KUNDENMAIL badge.
');
    exit(1);
}

echo 'lead_external_mail_new_structure_test: ok
';
