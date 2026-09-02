<?php

declare(strict_types=1);

require __DIR__.'/../app/bootstrap.php';

use App\Services\OfferValidationService;

$source = (string)file_get_contents(__DIR__.'/../app/Services/OfferValidationService.php');
if (str_contains($source, "'offer_validation_spot_row_complete'")) {
    throw new RuntimeException('Angebotsprüfung verwendet noch den entfernten globalen Spot-Callback.');
}
if (substr_count($source, "[self::class, 'spotRowComplete']") !== 3) {
    throw new RuntimeException('Angebotsprüfung verwendet den modularen Spot-Callback nicht in allen Bereichen.');
}

$complete = [
    'spot_type' => 'other',
    'price' => '125,00',
    'description' => 'Seefracht Nebenkosten',
];
if (!OfferValidationService::spotRowComplete($complete)) {
    throw new RuntimeException('Vollständige Tagespreisposition wird nicht mehr erkannt.');
}
$complete['price'] = '0';
if (OfferValidationService::spotRowComplete($complete)) {
    throw new RuntimeException('Tagespreisposition ohne positiven Verkaufspreis gilt fälschlich als vollständig.');
}

echo "offer validation service callback test passed\n";
