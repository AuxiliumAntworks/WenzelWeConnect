<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$addressService = (string)file_get_contents(__DIR__.'/../app/Services/CustomerAddressEditService.php');
$customerService = (string)file_get_contents(__DIR__.'/../app/Services/CustomerFormService.php');
$addressView = (string)file_get_contents(__DIR__.'/../app/Views/customer-addresses/edit.php');
$customerView = (string)file_get_contents(__DIR__.'/../app/Views/customers/form.php');
$quarterTimeScript = (string)file_get_contents(__DIR__.'/../public/assets/public-quarter-time.js');
$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/265_customer_address_default_loading_times.sql');

$assert = static function(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

foreach (['default_loading_time_from TIME NULL','default_loading_time_to TIME NULL'] as $column) {
    $assert(str_contains($migration, $column) && str_contains($public, $column), 'Schema für Ladezeit fehlt: '.$column);
}
foreach ([$addressService,$customerService] as $service) {
    $assert(str_contains($service, "wenzel_public_request_quarter_time_normalize((string)(\$_POST['default_loading_time_from']"), 'Ladezeit von wird nicht normalisiert gespeichert.');
    $assert(str_contains($service, "wenzel_public_request_quarter_time_normalize((string)(\$_POST['default_loading_time_to']"), 'Ladezeit bis wird nicht normalisiert gespeichert.');
}
foreach ([$addressView,$customerView] as $view) {
    $assert(str_contains($view, 'name="default_loading_time_from"'), 'Administratives Feld Ladezeit von fehlt.');
    $assert(str_contains($view, 'name="default_loading_time_to"'), 'Administratives Feld Ladezeit bis fehlt.');
}
foreach (['data-loading-from','data-loading-to',"setNamedField('pickup_time_from',selectedAddress.dataset.loadingFrom", "setNamedField('delivery_time_to',selectedAddress.dataset.loadingTo"] as $needle) {
    $assert(str_contains($public, $needle), 'Übernahme der adressbezogenen Ladezeit fehlt: '.$needle);
}
$assert(str_contains($public, "'pickup_time_from'=>wenzel_public_request_quarter_time_normalize((string)(\$orderPickupAddress['default_loading_time_from']"), 'Bestellvorlage übernimmt Ladezeit von der Absenderadresse nicht.');
$assert(str_contains($public, "'delivery_time_to'=>wenzel_public_request_quarter_time_normalize((string)(\$orderDeliveryAddress['default_loading_time_to']"), 'Bestellvorlage übernimmt Ladezeit bis der Empfängeradresse nicht.');
$assert(substr_count($public, "'pickup_time_from'=>wenzel_public_request_quarter_time_normalize((string)(\$orderPickupAddress['default_loading_time_from']") >= 2, 'Ladezeit der Absenderadresse fehlt in der initialen Vorbelegung.');
$assert(substr_count($public, "'pickup_time_to'=>wenzel_public_request_quarter_time_normalize((string)(\$orderPickupAddress['default_loading_time_to']") >= 2, 'Ladezeit bis der Absenderadresse fehlt in der initialen Vorbelegung.');
$assert(substr_count($public, "'delivery_time_from'=>wenzel_public_request_quarter_time_normalize((string)(\$orderDeliveryAddress['default_loading_time_from']") >= 2, 'Ladezeit der Empfängeradresse fehlt in der initialen Vorbelegung.');
$assert(substr_count($public, "'delivery_time_to'=>wenzel_public_request_quarter_time_normalize((string)(\$orderDeliveryAddress['default_loading_time_to']") >= 2, 'Ladezeit bis der Empfängeradresse fehlt in der initialen Vorbelegung.');
$assert(str_contains($quarterTimeScript, "valueInput.addEventListener('quarter-time:set'"), 'Sichtbares Zeitfeld wird nach Adressübernahme nicht aktualisiert.');

echo "customer default loading times test passed\n";
