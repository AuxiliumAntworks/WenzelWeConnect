<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy = file_get_contents($root.'/public/index.php');
$service = file_get_contents($root.'/app/Services/OfferPdfService.php');
$diagnostics = file_get_contents($root.'/app/Services/OfferDiagnosticService.php');

foreach ([$controller, $legacy, $service, $diagnostics] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('offer PDF structure source unavailable');
    }
}
if (str_contains($legacy, 'function wenzel_offer_pdf_dispatch')) {
    throw new RuntimeException('legacy offer PDF dispatcher must be removed');
}
if (!str_contains($controller, 'new OfferPdfService()')
    || !str_contains($service, 'final class OfferPdfService')
    || !str_contains($service, 'OfferPdfGenerationService::render(')
    || !str_contains($service, 'PdfResponse::stream(')) {
    throw new RuntimeException('offer PDF service integration incomplete');
}
foreach (['preview'=>$service, 'cooperation'=>(string)file_get_contents($root.'/app/Services/CooperationPdfService.php'), 'mail attachment'=>(string)file_get_contents($root.'/app/Services/OfferPdfAttachmentService.php'), 'diagnostics'=>$diagnostics] as $caller=>$source) {
    if (!str_contains($source, 'OfferPdfDataService::rows($pdo,')) {
        throw new RuntimeException('PDF caller does not use the shared data service: '.$caller);
    }
    if (!preg_match('/OfferPdfDataService::rows\(\$pdo,[^;]*(?:current_user_id\(\)|\$actorId)\)/', $source)) {
        throw new RuntimeException('PDF data caller does not pass its maintenance actor: '.$caller);
    }
    if ($caller !== 'diagnostics' && !preg_match('/OfferPdfGenerationService::render\(\$pdo,[^;]*(?:current_user_id\(\)|\$actorId)\)/', $source)) {
        throw new RuntimeException('PDF caller does not pass its database and actor: '.$caller);
    }
}

echo "offer PDF new structure test passed\n";
