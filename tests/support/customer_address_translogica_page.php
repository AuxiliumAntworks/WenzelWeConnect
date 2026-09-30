<?php
declare(strict_types=1);
$scenario = $argv[1] ?? 'standard';
ob_start(); $argv[1]='/system/customer-address/edit'; require __DIR__.'/settings_navigation_page.php'; ob_end_clean();
function selected(mixed $a, mixed $b): string { return (string)$a === (string)$b ? ' selected' : ''; }
function checked(bool $value): string { return $value ? ' checked' : ''; }
$id = 0; // New-address fixture needs no logged-in user or database for the delete action.
$customerId = 1;
$customerAddressTypeLabels = App\Services\CustomerAddressService::typeLabels();
$addressData = ['address_type'=>'branch','label'=>'Niederlassung Kapfenberg – synthetische Testdaten','name'=>'Testunternehmen mit langer Firmenbezeichnung GmbH','street'=>'Teststraße 123','zip'=>'00123','city'=>'Testort','country_code'=>'AT','region_id'=>0,'is_default'=>0,'default_delivery_equipment'=>'','default_loading_schedule_json'=>'','default_loading_note'=>'','note'=>''];
$addressData['name_addition'] = match ($scenario) {
    'empty'=>'',
    'long'=>str_repeat('Weiterer Firmenname mit langem Zusatz ', 6),
    'escape'=>'Firma & Partner "<script>alert(1)</script>',
    default=>'Bereich Forschung & Entwicklung',
};
$countryOptions = ['AT'=>'Österreich (AT)'];
$regionOptions = [];
$translogicaAddress = ['source_customer_number'=>'00123456','external_address_id'=>'NIEDERLASSUNG-001'];
if ($scenario === 'long') $translogicaAddress = ['source_customer_number'=>str_repeat('1234567890',10),'external_address_id'=>str_repeat('Standort-Referenz-',11)];
if ($scenario === 'empty') $translogicaAddress = [];
if ($scenario === 'escape') $translogicaAddress = ['source_customer_number'=>'"<script>alert(1)</script>','external_address_id'=>'A&B"<>'];
$shippingnetAddress = ['source_customer_number'=>'0098765','external_address_id'=>'SN-001'];
echo (new App\Views\ViewRenderer())->render('customer-addresses/edit',get_defined_vars());
