<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy = file_get_contents($root.'/public/index.php');
$service = file_get_contents($root.'/app/Services/OfferPdfService.php');

foreach ([$controller, $legacy, $service] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('offer PDF structure source unavailable');
    }
}
if (str_contains($legacy, 'function wenzel_offer_pdf_dispatch')) {
    throw new RuntimeException('legacy offer PDF dispatcher must be removed');
}
if (!str_contains($controller, 'new OfferPdfService()')
    || !str_contains($service, 'final class OfferPdfService')
    || !str_contains($service, 'render_offer_pdf_mpdf(')
    || !str_contains($service, 'wenzel_pdf_stream_clean(')) {
    throw new RuntimeException('offer PDF service integration incomplete');
}

echo "offer PDF new structure test passed\n";
