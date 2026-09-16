<?php
declare(strict_types=1);
require __DIR__.'/support/offer_service_options_fixture.php';

$html = App\Views\OfferServiceOptionsRenderer::pdfHtml(
    ['id'=>11, 'offer_id'=>1, 'block_code'=>'surcharge.transit_time'],
    App\Services\OfferServiceOptionsService::outputItems(['id'=>11, 'offer_id'=>1, 'block_code'=>'surcharge.transit_time'], ['selected_service_id'=>1])
);
if (!str_contains($html, 'service-options-transit-clean') || !str_contains($html, 'Standard AT') || !str_contains($html, '24/48h')) {
    throw new RuntimeException('Transit PDF is incomplete.');
}
if (str_contains($html, 'Gültig für') || str_contains($html, 'Österreich') || str_contains($html, 'Aufpreis:')) {
    throw new RuntimeException('Included transit PDF must not contain country validity or surcharge lines.');
}
echo "offer transit PDF country label test passed\n";
