<?php
declare(strict_types=1);

$public = (string)file_get_contents(__DIR__.'/../public/index.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerAccessSchemaService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerOrderAccessPolicy.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestRepository.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestFormatter.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Services/PublicRequestValidationService.php');
$public .= (string)file_get_contents(__DIR__.'/../app/Views/public-request.php');
$service = (string)file_get_contents(__DIR__.'/../app/Services/CustomerActionService.php');
$service .= (string)file_get_contents(__DIR__.'/../app/Services/CustomerAccessConfigurationService.php');
$formService = (string)file_get_contents(__DIR__.'/../app/Services/CustomerFormService.php');
$view = (string)file_get_contents(__DIR__.'/../app/Views/customers/form.php');
$migration = (string)file_get_contents(__DIR__.'/../_database/migrations/264_customer_order_access.sql');
$deliveryDateMigration = (string)file_get_contents(__DIR__.'/../_database/migrations/266_public_request_delivery_date_mode.sql');
$availabilityMigration = (string)file_get_contents(__DIR__.'/../_database/migrations/267_customer_order_access_availability.sql');
$stackableMigration = (string)file_get_contents(__DIR__.'/../_database/migrations/268_customer_order_access_default_stackable.sql');

$assert = static function(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
};

foreach (['access_type','pickup_address_id','delivery_address_id','uq_customer_request_access_customer_type'] as $needle) {
    $assert(str_contains($migration, $needle) && str_contains($public, $needle), 'Bestellzugang-Schema fehlt: '.$needle);
}
$assert(str_contains($formService, '\\App\\Services\\CustomerAccessService::find($pdo, $id, \'order\')'), 'Bestellzugang wird in der Kundenbearbeitung nicht geladen.');
foreach (['Bestellformular','Bestellcode generieren','name="pickup_address_id"','name="delivery_address_id"','name="access_type" value="order"'] as $needle) {
    $assert(str_contains($view, $needle), 'Bestellzugang-Einstellung fehlt: '.$needle);
}
$assert(str_contains($view, 'data-customer-edit-section="access"') && str_contains($view, 'Anfrage- &amp; Bestellzugang'), 'Eigener Bearbeitungsbereich für Anfrage- und Bestellzugang fehlt.');
$assert(str_contains($view, 'w-customer-edit-section w-customer-edit-access-section'), 'Zugangsbereich verwendet nicht dieselbe Bereichsdarstellung wie die Stammdaten.');
$assert(str_contains($view, 'w-customer-edit-summary') && str_contains($view, 'w-customer-edit-section-body'), 'Aufklappbare Bereichsstruktur des Zugangs fehlt.');
$assert(strpos($view, 'data-customer-edit-section="access"') > strpos($view, 'w-customer-edit-layout-js-v1454'), 'Zugangsformulare dürfen nicht in das Kundendatenformular verschachtelt werden.');
$assert(str_contains($view, "isset(\$_GET['access_generated'])") && str_contains($view, "isset(\$_GET['access_saved'])"), 'Zugangsbereich wird nach einer Zugangsaktion nicht automatisch geöffnet.');
$assert(!str_contains($view, 'data-customer-edit-tabs'), 'Die fälschliche Reiterstruktur darf nicht mehr vorhanden sein.');
foreach (['validatedRequestAccessAddressId','pickup_address_id=:pickup_address_id','delivery_address_id=:delivery_address_id'] as $needle) {
    $assert(str_contains($service, $needle), 'Adressvorauswahl wird nicht sicher gespeichert: '.$needle);
}
foreach (['$isOrderAccess','Transport bestellen','Bestellvorlage','data-order-page="1"','data-order-page="2"','Weiter zu den Lieferdetails','orderPickupDate','orderDeliveryDate','orderPickupFrom','orderPickupTo','orderDeliveryFrom','orderDeliveryTo','orderPackageCount','orderPackageType','orderWeightKg','orderStackable','goods_description'] as $needle) {
    $assert(str_contains($public, $needle), 'Reduziertes Bestellformular fehlt: '.$needle);
}
$assert(str_contains($deliveryDateMigration, 'delivery_date_mode') && str_contains($public, "'delivery_date_mode' => \"VARCHAR(20) NOT NULL DEFAULT 'specific'\""), 'Speicherung der Lieferdatum-Auswahl fehlt.');
foreach (['orderDeliveryDateMode','Regellaufzeit','Spezielles Lieferdatum','orderSpecificDeliveryDate','updateDeliveryDateMode'] as $needle) {
    $assert(str_contains($public, $needle), 'Auswahl des Lieferdatums fehlt: '.$needle);
}
$assert(str_contains($public, "if(\$isOrderAccess && \$deliveryDateMode === 'specific' && empty(\$data['delivery_date']))"), 'Spezielles Lieferdatum wird nicht bedingt validiert.');
$assert(str_contains($public, "Liefertermin: Regellaufzeit"), 'Regellaufzeit wird nicht in die Bestellzusammenfassung übernommen.');
$assert(!str_contains($public, 'Lieferdetails unvollständig.'), 'Lieferdetails dürfen nicht als interne Voreinstellung verlangt werden.');
$assert(str_contains($public, 'Ausstattung:'), 'Adressbezogene Ausstattung wird in der Bestellvorlage nicht angezeigt.');
$assert(str_contains($public, "'pickup_equipment'=>\\App\\Services\\PublicRequestFormatter::equipmentNormalize((string)(\$orderPickupAddress['default_delivery_equipment'] ?? ''))"), 'Ausstattung der Absenderadresse wird nicht übernommen.');
$assert(str_contains($public, "'delivery_equipment'=>\\App\\Services\\PublicRequestFormatter::equipmentNormalize((string)(\$orderDeliveryAddress['default_delivery_equipment'] ?? ''))"), 'Ausstattung der Empfängeradresse wird nicht übernommen.');
$assert(str_contains($public, '.w-order-access-card{width:100%;max-width:1160px'), 'Die Breite des Bestellformulars ist nicht eindeutig auf das Anfrage-Layout abgestimmt.');
$assert(str_contains($public, 'class="wc-switch__control" type="checkbox" name="dangerous_goods"'), 'Gefahrgut verwendet in der Bestellvorlage nicht den definierten Schalter.');
$assert(str_contains($public, 'class="w-order-confirmation-note" role="note"'), 'Der Dispositionshinweis ist nicht als eigenes Hinweisfeld positioniert.');
$assert(str_contains($public, 'Die Durchführung gilt erst nach Rückbestätigung durch die Disposition als bestätigt.'), 'Der Dispositionshinweis verwendet nicht den abgestimmten Wortlaut.');
$assert(str_contains($public, 'background:var(--wc-color-warning-surface);color:#704400'), 'Der Dispositionshinweis verwendet nicht die Farbe für „Prüfung notwendig“.');
$assert(str_contains($public, '.w-order-steps,.w-order-date-grid{column-gap:82px}'), 'Schritte und Terminbereiche verwenden nicht denselben Mittelabstand wie die Route.');
$assert(!str_contains($public, '$quarterHourOptions'), 'Die Zeitangabe darf kein Dropdown mit Viertelstunden sein.');
foreach (['id="orderPickupFrom" type="time" name="pickup_time_from"','id="orderPickupTo" type="time" name="pickup_time_to"','id="orderDeliveryFrom" type="time" name="delivery_time_from"','id="orderDeliveryTo" type="time" name="delivery_time_to"'] as $needle) {
    $assert(str_contains($public, $needle), 'Verpflichtendes normales Zeitfeld fehlt: '.$needle);
}
$assert(str_contains($public, "return \\App\\Services\\PublicRequestFormatter::quarterTimeNormalize((string)\$value) ?: '00:00';"), 'Fehlende Zeitdefinition wird nicht mit 00:00 vorbelegt.');
$assert(!str_contains($public, 'muss in 15-Minuten-Schritten angegeben werden.'), 'Die serverseitige Prüfung auf 15-Minuten-Sprünge darf nicht aktiv sein.');
$assert(str_contains($public, "if (\$value(\$prefix.'_time_'.\$part)==='')"), 'Die Zeitangabe muss weiterhin verpflichtend sein.');
$assert(!str_contains($public, "\$quarterTimeControlHtml('pickup_time_from','orderPickupFrom'"), 'Die Bestellvorlage verwendet noch das benutzerdefinierte Abholzeitfeld.');
$assert(!str_contains($public, "\$quarterTimeControlHtml('delivery_time_from','orderDeliveryFrom'"), 'Die Bestellvorlage verwendet noch das benutzerdefinierte Lieferzeitfeld.');
$assert(str_contains($public, 'wenzel.publicOrderTemplate.step:'), 'Der aktuelle Schritt der Bestellvorlage wird bei einem Reload nicht gespeichert.');
$assert(str_contains($public, 'sessionStorage.getItem(orderStepStorageKey)'), 'Der gespeicherte Schritt der Bestellvorlage wird nach einem Reload nicht geladen.');
$assert(str_contains($public, "'request_kind'=>'order'"), 'Bestellzugang erzwingt die Formularart Bestellung nicht.');
$assert(str_contains($public, "if(\$isOrderAccess && empty(\$data['pickup_date']))"), 'Abholdatum ist im Bestellformular nicht verpflichtend.');

foreach (['allowed_service_types','allowed_package_types','allow_dangerous_goods'] as $needle) {
    $assert(str_contains($availabilityMigration, $needle) && str_contains($public, $needle), 'Freigabe-Schema der Bestellvorlage fehlt: '.$needle);
}
foreach (['Verfügbare Eingaben','name="allowed_service_types[]"','name="allowed_package_types[]"','name="allow_dangerous_goods"'] as $needle) {
    $assert(str_contains($view, $needle), 'Konfiguration der verfügbaren Bestellfelder fehlt: '.$needle);
}
$assert(str_contains($service, '\\App\\Services\\CustomerOrderAccessPolicy::selected'), 'Freigegebene Leistungen und Lademittel werden nicht serverseitig validiert.');
$assert(str_contains($public, '$orderAllowedServiceCodes') && str_contains($public, '$orderAllowedPackageCodes'), 'Die Bestellvorlage filtert Leistungen oder Lademittel nicht anhand der Einstellungen.');
$assert(str_contains($public, "(\$orderAllowsDangerousGoods?'<div class=\"w-order-col-4\""), 'Gefahrgut wird in der Bestellvorlage nicht anhand der Einstellung ein- oder ausgeblendet.');
$orderDetailsStart = strpos($public, '<section class="w-order-page" data-order-page="2"');
$orderDetailsEnd = $orderDetailsStart === false ? false : strpos($public, '</form>', $orderDetailsStart);
$assert($orderDetailsStart !== false && $orderDetailsEnd !== false, 'Die Lieferdetails der Bestellvorlage wurden nicht gefunden.');
$orderDetailsMarkup = substr($public, (int)$orderDetailsStart, (int)$orderDetailsEnd - (int)$orderDetailsStart);
$assert(!str_contains($orderDetailsMarkup, 'name="loading_meter"'), 'Lademeter darf in der Bestellvorlage nicht mehr verfügbar sein.');
$assert(!str_contains($orderDetailsMarkup, 'name="volume_m3"'), 'Volumen darf in der Bestellvorlage nicht mehr verfügbar sein.');
$assert(str_contains($stackableMigration, 'default_stackable') && str_contains($public, 'default_stackable'), 'Schema für die Stapelbar-Voreinstellung fehlt.');
$assert(str_contains($view, 'name="default_stackable"') && str_contains($view, 'Stapelbar – Voreinstellung'), 'Stapelbar kann in den Einstellungen der Bestellvorlage nicht voreingestellt werden.');
$assert(str_contains($service, '\\App\\Services\\CustomerOrderAccessPolicy::stackable'), 'Die Stapelbar-Voreinstellung wird nicht serverseitig normalisiert.');
$assert(str_contains($public, "\$old['stackable'] ?? \$orderDefaultStackable ?? ''"), 'Die Stapelbar-Voreinstellung wird nicht in das Bestellformular übernommen.');

echo "customer order access test passed\n";
