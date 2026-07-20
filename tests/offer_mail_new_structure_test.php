<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy = file_get_contents($root.'/public/index.php');
$pageService = file_get_contents($root.'/app/Services/OfferMailPageService.php');
$sendService = file_get_contents($root.'/app/Services/OfferMailSendService.php');
$view = file_get_contents($root.'/app/Views/offers/send-mail.php');

foreach ([$controller, $legacy, $pageService, $sendService, $view] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('offer mail structure source unavailable');
    }
}
if (str_contains($legacy, 'function wenzel_offer_send_mail_page_dispatch')) {
    throw new RuntimeException('legacy offer mail dispatcher must be removed');
}
foreach (['/admin/offers/send-mail', '/admin/offers/send-link-mail', '/admin/offers/send-internal-mail'] as $path) {
    if (!str_contains($controller, "handle('".$path."')")) {
        throw new RuntimeException('offer mail controller integration missing: '.$path);
    }
}
if (!str_contains($pageService, 'final class OfferMailPageService')
    || !str_contains($sendService, 'final class OfferMailSendService')
    || !str_contains($sendService, 'wenzel_offer_archive_pdf_snapshot(')
    || !str_contains($view, 'wenzel_m365_sender_select_html(')) {
    throw new RuntimeException('offer mail page/service/view split incomplete');
}

echo "offer mail new structure test passed\n";
