<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerAddressSchemaService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestFormatter.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');
$addressService = (string)file_get_contents(__DIR__.'/../app/Services/CustomerAddressEditService.php');
$customerService = (string)file_get_contents(__DIR__.'/../app/Services/CustomerFormService.php');
$addressView = (string)file_get_contents(__DIR__.'/../app/Views/customer-addresses/edit.php');
$customerView = (string)file_get_contents(__DIR__.'/../app/Views/customers/form.php');
$quarterTimeScript = (string)file_get_contents(__DIR__.'/../public/assets/public-quarter-time.js');
$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/265_customer_address_default_loading_times.sql');
$scheduleMigration = (string)file_get_contents(__DIR__.'/../_database/migrations/296_customer_address_weekday_loading_windows.sql');

$assert = static function(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

foreach (['default_loading_time_from TIME NULL','default_loading_time_to TIME NULL'] as $column) {
    $assert(str_contains($migration, $column) && str_contains($public, $column), 'Schema für Ladezeit fehlt: '.$column);
}
foreach ([$addressService,str_replace('$input', '$_POST', $customerService)] as $service) {
    $assert(str_contains($service, "LoadingScheduleService::fromInput(\$_POST['default_loading_schedule']"), 'Wochenzeitfenster werden nicht normalisiert gespeichert.');
    $assert(str_contains($service, 'default_loading_schedule_json'), 'Wochenzeitfenster werden nicht in der Adresse gespeichert.');
}
foreach ([$addressView,$customerView] as $view) {
    $assert(str_contains($view, 'name="default_loading_time_from"'), 'Administratives Feld Ladezeit von fehlt.');
    $assert(str_contains($view, 'name="default_loading_time_to"'), 'Administratives Feld Ladezeit bis fehlt.');
}
foreach (['data-loading-from','data-loading-to',"setNamedField('pickup_time_from',selectedAddress.dataset.loadingFrom", "setNamedField('delivery_time_to',selectedAddress.dataset.loadingTo"] as $needle) {
    $assert(str_contains($public, $needle), 'Übernahme der adressbezogenen Ladezeit fehlt: '.$needle);
}
$assert(str_contains($public, "'pickup_time_from'=>\\App\\Services\\PublicRequestFormatter::quarterTimeNormalize((string)(\$orderPickupAddress['default_loading_time_from']"), 'Bestellvorlage übernimmt Ladezeit von der Absenderadresse nicht.');
$assert(str_contains($public, "'delivery_time_to'=>\\App\\Services\\PublicRequestFormatter::quarterTimeNormalize((string)(\$orderDeliveryAddress['default_loading_time_to']"), 'Bestellvorlage übernimmt Ladezeit bis der Empfängeradresse nicht.');
$assert(substr_count($public, "'pickup_time_from'=>\\App\\Services\\PublicRequestFormatter::quarterTimeNormalize((string)(\$orderPickupAddress['default_loading_time_from']") >= 2, 'Ladezeit der Absenderadresse fehlt in der initialen Vorbelegung.');
$assert(substr_count($public, "'pickup_time_to'=>\\App\\Services\\PublicRequestFormatter::quarterTimeNormalize((string)(\$orderPickupAddress['default_loading_time_to']") >= 2, 'Ladezeit bis der Absenderadresse fehlt in der initialen Vorbelegung.');
$assert(substr_count($public, "'delivery_time_from'=>\\App\\Services\\PublicRequestFormatter::quarterTimeNormalize((string)(\$orderDeliveryAddress['default_loading_time_from']") >= 2, 'Ladezeit der Empfängeradresse fehlt in der initialen Vorbelegung.');
$assert(substr_count($public, "'delivery_time_to'=>\\App\\Services\\PublicRequestFormatter::quarterTimeNormalize((string)(\$orderDeliveryAddress['default_loading_time_to']") >= 2, 'Ladezeit bis der Empfängeradresse fehlt in der initialen Vorbelegung.');
$assert(str_contains($quarterTimeScript, "valueInput.addEventListener('quarter-time:set'"), 'Sichtbares Zeitfeld wird nach Adressübernahme nicht aktualisiert.');
$assert(substr_count($scheduleMigration, 'default_loading_schedule_json JSON NULL') === 2, 'JSON-Schema für Wochenzeitfenster fehlt.');
$assert(str_contains((string)file_get_contents(__DIR__.'/../app/Services/LoadingScheduleService.php'), 'function normalize('), 'Normalisierung der Wochenzeitfenster fehlt.');
$assert(str_contains($public, 'data-order-window-options'), 'Datumsabhängige Zeitfensterauswahl im Bestellformular fehlt.');
$assert(str_contains($public, 'Verfügbare Zeitfenster für diesen Werktag'), 'Hinweis für passende Werktags-Zeitfenster fehlt.');
$assert(str_contains($customerView, 'Ladezeiten je Werktag – Hauptadresse'), 'Wochenzeitfenster fehlen bei der Hauptadresse.');
$assert(str_contains($addressView, 'Ladezeiten je Werktag'), 'Wochenzeitfenster fehlen bei Zusatzadressen.');

echo "customer default loading times test passed\n";
