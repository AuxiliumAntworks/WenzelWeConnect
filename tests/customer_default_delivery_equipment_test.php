<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerAddressSchemaService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerAccessService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestFormatter.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');
$service = (string)file_get_contents(__DIR__.'/../app/Services/CustomerAddressEditService.php');
$view = (string)file_get_contents(__DIR__.'/../app/Views/customer-addresses/edit.php');
$customerService = (string)file_get_contents(__DIR__.'/../app/Services/CustomerFormService.php');
$customerView = (string)file_get_contents(__DIR__.'/../app/Views/customers/form.php');
$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/263_customer_default_delivery_equipment.sql');

foreach ([$migration, $public] as $schemaSource) {
    if (!str_contains($schemaSource, 'default_delivery_equipment VARCHAR(80) NULL')) {
        throw new RuntimeException('Datenbankfeld für die Standard-Lieferausstattung fehlt.');
    }
}
if (!str_contains($migration, 'ALTER TABLE customer_addresses')) {
    throw new RuntimeException('Die Standard-Lieferausstattung muss an der Kundenadresse gespeichert werden.');
}
if (!str_contains($migration, 'ALTER TABLE customers')) {
    throw new RuntimeException('Die Hauptadresse benötigt ebenfalls eine Standard-Lieferausstattung.');
}
foreach ([
    "':default_delivery_equipment' => \\App\\Services\\PublicRequestFormatter::equipmentNormalize",
    'default_delivery_equipment=:default_delivery_equipment',
    'is_default,default_delivery_equipment,default_loading_time_from,default_loading_time_to,default_loading_schedule_json,note',
] as $needle) {
    if (!str_contains($service, $needle)) { throw new RuntimeException('Speicherung der Standard-Lieferausstattung fehlt: '.$needle); }
}
foreach (['Ausstattung Lieferung – Voreinstellung','name="default_delivery_equipment"','PublicRequestFormatter::equipmentOptions()'] as $needle) {
    if (!str_contains($view, $needle)) { throw new RuntimeException('Kundenformular für die Standard-Lieferausstattung fehlt: '.$needle); }
}
foreach ([
    "isset(\$columns['default_delivery_equipment']) ? 'default_delivery_equipment'",
    'c.default_delivery_equipment',
    "PublicRequestFormatter::equipmentNormalize((string)(\$customer['default_delivery_equipment'] ?? ''))",
    "[''=>'Keine Angabe'] + \\App\\Services\\PublicRequestFormatter::equipmentOptions()",
    "PublicRequestFormatter::equipmentNormalize((string)(\$addressRow['default_delivery_equipment'] ?? ''))",
    "setNamedField('delivery_equipment',selectedAddress.dataset.equipment||'')",
] as $needle) {
    if (!str_contains($public, $needle)) { throw new RuntimeException('Übernahme der Standard-Lieferausstattung fehlt: '.$needle); }
}
foreach ([
    [$customerService, "'default_delivery_equipment'=>\\App\\Services\\PublicRequestFormatter::equipmentNormalize"],
    [$customerView, 'Voreinstellung für Lieferungen an die Hauptadresse.'],
] as [$customerSource,$needle]) {
    if (!str_contains($customerSource, $needle)) {
        throw new RuntimeException('Voreinstellung der Hauptadresse fehlt: '.$needle);
    }
}

echo "customer address default delivery equipment test passed\n";
