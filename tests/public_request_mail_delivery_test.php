<?php
declare(strict_types=1);

$source = (string) file_get_contents(dirname(__DIR__).'/public/index.php');
$source .= (string)file_get_contents(dirname(__DIR__).'/app/Services/RouteHandlers/public-request.php');
$senderStart = strpos($source, 'function wenzel_public_request_mail_sender_context');
$senderEnd = strpos($source, 'function wenzel_public_request_send_notification_mail', is_int($senderStart) ? $senderStart : 0);
$sendStart = $senderEnd;
$sendEnd = strpos($source, 'function wenzel_lead_documents_schema_ensure', is_int($sendStart) ? $sendStart : 0);
$formStart = strpos($source, "\$token=(\$requestKind === 'order' ? 'ORD-' : 'REQ-')");
$formEnd = strpos($source, '$accessPrefill = [];', is_int($formStart) ? $formStart : 0);
$formStart = $formStart === false ? false : strrpos(substr($source, 0, $formStart), 'if(!$errors){');
if ($senderStart === false || $senderEnd === false || $sendEnd === false || $formStart === false || $formEnd === false) {
    throw new RuntimeException('Public request mail sections could not be located');
}
$sender = substr($source, $senderStart, $senderEnd - $senderStart);
$send = substr($source, $sendStart, $sendEnd - $sendStart);
$form = substr($source, $formStart, $formEnd - $formStart);

foreach (['offer_mail_m365_connected_email', 'microsoft_graph_system', 'wenzel_valid_email_or_empty'] as $required) {
    if (!str_contains($sender, $required)) {
        throw new RuntimeException('Public request Graph sender guard missing: '.$required);
    }
}
foreach (['if (!wenzel_send_mail_with_attachments', "':status'=>\$status", 'INSERT INTO lead_mail_log'] as $required) {
    if (!str_contains($send, $required)) {
        throw new RuntimeException('Public request mail delivery tracking missing: '.$required);
    }
}
if (substr_count($form, 'wenzel_public_request_send_notification_mail(') < 2) {
    throw new RuntimeException('Customer and internal public-request mails must use tracked delivery');
}
if (str_contains($form, "'m3m@auxilium.email'")) {
    throw new RuntimeException('Legacy public-request sender fallback remains active');
}

echo "public request mail delivery test passed\n";
