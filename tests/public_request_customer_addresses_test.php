<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerAccessService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');

foreach ([
    'function addresses',
    '$row[\'addresses\'] = \\App\\Services\\CustomerAccessService::addresses($pdo, $row);',
    "\$accessAddresses = is_array(\$accessContext['addresses'] ?? null)",
    'id="publicCustomerPickupAddress"',
    'Hauptadresse, Niederlassung oder eine andere gespeicherte Kundenadresse',
    "document.getElementById('publicCustomerPickupAddress')",
    'selectedAddress.dataset.street',
    'id="publicCustomerDeliveryAddress"',
    'id="copyCustomerAddressToDelivery"',
    "document.getElementById('publicCustomerDeliveryAddress')",
    "document.getElementById('copyCustomerAddressToDelivery')",
    "copyCustomerAddressToDelivery.addEventListener('click'",
    "setNamedField('delivery_street',selectedAddress.dataset.street||'')",
    "setCountry('delivery_country',selectedAddress.dataset.country||'AT')",
] as $needle) {
    if (!str_contains($public, $needle)) {
        throw new RuntimeException('Öffentliche Anfrage bietet Kundenadressen nicht vollständig an: '.$needle);
    }
}

echo "public request customer addresses test passed\n";
