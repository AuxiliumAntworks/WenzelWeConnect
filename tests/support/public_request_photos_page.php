<?php
declare(strict_types=1);

require __DIR__.'/../../vendor/autoload.php';

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function selected(mixed $actual, mixed $expected): string
{
    return (string)$actual === (string)$expected ? ' selected' : '';
}

function checked(bool $state): string
{
    return $state ? ' checked' : '';
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="test">';
}

function country_options(bool $includeEmpty = false): array
{
    return ($includeEmpty ? ['' => 'Bitte wählen'] : []) + ['AT' => 'Österreich', 'DE' => 'Deutschland'];
}

$baselineViews = isset($_GET['baseline']) ? (getenv('WC_PHOTO_BASELINE_VIEW_ROOT') ?: null) : null;
$_GET = [];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';

$html = (new App\Views\ViewRenderer($baselineViews))->render('public-request', [
    'countryOptions' => ['AT'=>'Österreich', 'DE'=>'Deutschland'],
    'logoUrl' => '/asset/portal-logo',
    'requestLogoHeight' => 88,
    'requestLogoHeightMobile' => 58,
    'requestPrimary' => '#82BC21',
    'requestDark' => '#111429',
    'requestLight' => '#F5F5F5',
    'requestText' => '#000000',
    'requestFont' => 'Montserrat',
    'old' => ['request_kind'=>'request', 'company_name'=>'Testfirma mit einem besonders langen Unternehmensnamen GmbH', 'contact_name'=>'Test Person', 'email'=>'test@example.test', 'phone'=>'+43 123 456', 'service_type'=>'general_cargo', 'pickup_country'=>'AT', 'pickup_zip'=>'8010', 'pickup_city'=>'Graz', 'pickup_time_from'=>'08:00', 'pickup_time_to'=>'16:00', 'delivery_country'=>'DE', 'delivery_zip'=>'20095', 'delivery_city'=>'Hamburg', 'delivery_time_from'=>'08:00', 'delivery_time_to'=>'16:00', 'package_count'=>'1', 'package_type'=>'euro_pallet', 'weight_kg'=>'100', 'stackable'=>'no', 'delivery_customer_type'=>'company', 'delivery_date_mode'=>''],
    'errors' => [],
    'accessContext' => null,
    'accessError' => '',
    'accessCodeInput' => '',
    'accessContacts' => [],
    'accessAddresses' => [],
    'accessSelectedContactId' => 0,
    'publicRequestPath' => '/anfrage',
    'isOrderAccess' => false,
    'orderPickupAddress' => null,
    'orderDeliveryAddress' => null,
    'orderServiceOptions' => [],
    'orderDefaultStackable' => null,
    'orderAllowsDangerousGoods' => true,
    'publicPackageTypes' => [
        ['code' => 'euro_pallet', 'name' => 'Europalette', 'length_cm' => 120, 'width_cm' => 80],
    ],
]);

echo $html;
