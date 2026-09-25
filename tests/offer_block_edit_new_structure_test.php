<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$controller = file_get_contents($root.'/app/Http/Controller/OfferController.php');
$legacy = file_get_contents($root.'/public/index.php');
$saveService = file_get_contents($root.'/app/Services/OfferBlockEditSaveService.php');
$view = file_get_contents($root.'/app/Views/offers/block-edit.php');

foreach (['controller' => $controller, 'legacy' => $legacy, 'save service' => $saveService, 'view' => $view] as $label => $source) {
    if (!is_string($source)) {
        throw new RuntimeException('offer block edit '.$label.' unavailable');
    }
}
if (str_contains($legacy, 'function wenzel_offer_block_edit_dispatch')) {
    throw new RuntimeException('legacy offer block edit dispatcher must be removed');
}
if (!str_contains($controller, 'public function blockEdit(): void')
    || !str_contains($controller, "render('offers/block-edit'")
    || !str_contains($controller, 'new \\App\\Services\\OfferBlockEditSaveService()')) {
    throw new RuntimeException('offer block edit controller orchestration missing');
}
if (!str_contains($controller, 'csrf_check();')) {
    throw new RuntimeException('offer block edit POST orchestration must enforce CSRF');
}
foreach ([
    'OfferValidationService::isCoverCustomerBlock($block)',
    '\\App\\Services\\CustomerAddressService::applyOfferRecipient($pdo, $coverOffer)',
    'OfferPdfDocumentService::coverCustomerLines($coverOffer)',
    "'customer_lines'=>\$coverCustomerLines",
] as $coverCustomerLoadInvariant) {
    if (!str_contains($controller, $coverCustomerLoadInvariant)) {
        throw new RuntimeException('cover customer master-data loading missing: '.$coverCustomerLoadInvariant);
    }
}
if (str_contains($view, 'Dynamische Kundendaten')
    || str_contains($view, 'Dieser Systembaustein wird direkt aus dem Kundenstamm')) {
    throw new RuntimeException('removed dynamic customer data notice must not reappear');
}
foreach ([
    'Vorschau der geladenen Stammdaten',
    'Kundenstamm bearbeiten',
    '$isCoverCustomerBlock',
] as $coverCustomerViewInvariant) {
    if (!str_contains($view, $coverCustomerViewInvariant)) {
        throw new RuntimeException('cover customer master-data preview missing: '.$coverCustomerViewInvariant);
    }
}
foreach ([
    '/system/offers/pdf?id=',
    'target="_blank"',
    'rel="noopener"',
    'aria-label="Angebots-PDF öffnen"',
    'uk-icon="file-pdf"',
] as $pdfActionInvariant) {
    if (!str_contains($view, $pdfActionInvariant)) {
        throw new RuntimeException('offer block edit PDF action missing: '.$pdfActionInvariant);
    }
}
if (!str_contains($saveService, 'final class OfferBlockEditSaveService')
    || !str_contains($view, "page_start('Baustein bearbeiten'")) {
    throw new RuntimeException('offer block edit service/view split incomplete');
}

echo "offer block edit new structure test passed\n";
