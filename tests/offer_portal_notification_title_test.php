<?php

declare(strict_types=1);

$source = (string)file_get_contents(dirname(__DIR__).'/app/Services/OfferPortalNotificationService.php');

foreach ([
    "\$offerTitle = trim((string)(\$offer['title'] ?? ''))",
    '$subjectParts = array_values(array_filter([',
    '$offerTitle,',
    "implode(' · ', \$subjectParts)",
    '"Angebotstitel: " . $offerTitle',
] as $needle) {
    if (!str_contains($source, $needle)) {
        throw new RuntimeException('offer title missing from portal notification mail: '.$needle);
    }
}

if (str_contains($source, "(string)\$offer['offer_number'] . ' · ' . (string)\$offer['customer_name']")) {
    throw new RuntimeException('portal notification still uses the old subject without offer title');
}

echo "offer portal notification title test passed\n";
