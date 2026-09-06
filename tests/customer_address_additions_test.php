<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$migration = file_get_contents($root.'/_database/migrations/254_customer_address_additions.sql');
$coreSchema = file_get_contents($root.'/_database/migrations/002_customers.sql');
$documentService = file_get_contents($root.'/app/Services/CustomerDocumentService.php');
$customerShow = file_get_contents($root.'/app/Views/customers/show.php');
$offerPdfService = file_get_contents($root.'/app/Services/OfferPdfService.php');
$offerPdfDocumentService = file_get_contents($root.'/app/Services/OfferPdfDocumentService.php');
$offerPdfDataService = file_get_contents($root.'/app/Services/OfferPdfDataService.php');

foreach ([$migration, $coreSchema, $documentService, $customerShow, $offerPdfService, $offerPdfDocumentService, $offerPdfDataService] as $source) {
    if (!is_string($source)) {
        throw new RuntimeException('customer address addition source unavailable');
    }
}
foreach (['name_addition', 'street_addition'] as $column) {
    if (!str_contains($migration, 'ADD COLUMN IF NOT EXISTS '.$column)
        || !str_contains($coreSchema, $column.' VARCHAR(255) NULL')) {
        throw new RuntimeException('customer address addition schema missing: '.$column);
    }
}
foreach (['customer_name_addition', 'customer_street_addition'] as $alias) {
    if (!str_contains($documentService, $alias)) {
        throw new RuntimeException('customer document address addition missing: '.$alias);
    }
}
if (!str_contains($customerShow, "\$c['name_addition']")
    || !str_contains($customerShow, "\$c['street_addition']")
    || str_contains($customerShow, "\$customer[")) {
    throw new RuntimeException('customer main address does not render both additions');
}
if (!str_contains($offerPdfService, 'c.name_addition AS customer_name_addition')
    || !str_contains($offerPdfService, 'c.street_addition')
    || !str_contains($offerPdfDocumentService, "\$offer['customer_name_addition']")
    || !str_contains($offerPdfDataService, "\$offer['street_addition']")) {
    throw new RuntimeException('offer PDF address does not render both customer additions');
}

echo "customer address additions test passed\n";
