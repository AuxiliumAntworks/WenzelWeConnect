<?php
declare(strict_types=1);

require __DIR__.'/../app/bootstrap.php';

use App\Services\SpotPriceRequestRenderer;
use App\Services\SpotPriceRequestSchemaService;
use App\Services\SpotPriceRequestService;

if (SpotPriceRequestService::typeNormalize('Stückgut') !== 'piecegut') {
    throw new RuntimeException('Stückgut wird nicht mehr auf den internen Tagespreis-Typ normalisiert.');
}
if (SpotPriceRequestService::statusLabel('answered') !== 'Beantwortet') {
    throw new RuntimeException('Statuskatalog der Tagespreis-Preisanfragen ist unvollständig.');
}
if (SpotPriceRequestService::countryTokens("at; DE\nAT") !== ['AT', 'DE']) {
    throw new RuntimeException('Länderwerte der Tagespreis-Preisanfragen werden nicht mehr korrekt normalisiert.');
}
if (!method_exists(SpotPriceRequestRenderer::class, 'typeOptionsHtml')) {
    throw new RuntimeException('Renderer der Tagespreis-Preisanfragen ist unvollständig.');
}
if (!method_exists(SpotPriceRequestSchemaService::class, 'schemaEnsure')) {
    throw new RuntimeException('Schema-Service der Tagespreis-Preisanfragen fehlt.');
}

echo "spot price request service smoke test passed\n";
