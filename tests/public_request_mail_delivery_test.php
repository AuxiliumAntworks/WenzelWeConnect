<?php
declare(strict_types=1);

$mail = (string)file_get_contents(dirname(__DIR__).'/app/Services/PublicRequestMailService.php');
$service = (string)file_get_contents(dirname(__DIR__).'/app/Services/PublicRequestService.php');

foreach (['offer_mail_m365_connected_email', 'microsoft_graph_system', '\App\Services\MailAddressService::validOrEmpty'] as $required) {
    if (!str_contains($mail, $required)) {
        throw new RuntimeException('Public request Graph sender guard missing: '.$required);
    }
}
foreach (['if (!\App\Services\MailDeliveryService::attachments', "':status'=>\$status", 'INSERT INTO lead_mail_log'] as $required) {
    if (!str_contains($mail, $required)) {
        throw new RuntimeException('Public request mail delivery tracking missing: '.$required);
    }
}
if (substr_count($service, 'PublicRequestMailService::sendNotification(') < 2) {
    throw new RuntimeException('Customer and internal public-request mails must use tracked delivery');
}
if (str_contains($service, "'m3m@auxilium.email'")) {
    throw new RuntimeException('Legacy public-request sender fallback remains active');
}

echo "public request mail delivery test passed\n";
