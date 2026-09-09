<?php
declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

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

$_GET = [];
$_POST = [];
$_SERVER['REQUEST_METHOD'] = 'GET';

$html = (new App\Views\ViewRenderer())->render('public-request', [
    'countryOptions' => ['AT'=>'Österreich', 'DE'=>'Deutschland'],
    'logoUrl' => '/asset/portal-logo',
    'requestLogoHeight' => 88,
    'requestLogoHeightMobile' => 58,
    'requestPrimary' => '#82BC21',
    'requestDark' => '#111429',
    'requestLight' => '#F5F5F5',
    'requestText' => '#000000',
    'requestFont' => 'Montserrat',
    'old' => ['request_kind' => '', 'delivery_customer_type' => 'company', 'delivery_date_mode' => ''],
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

foreach (['id="publicRequestWizard"', 'name="delivery_aviso_type"', 'Transportanfrage oder Bestellung'] as $needle) {
    if (!str_contains($html, $needle)) {
        throw new RuntimeException('Öffentliches Anfrageformular wurde nicht vollständig gerendert: '.$needle);
    }
}

echo "public request view render test passed\n";
