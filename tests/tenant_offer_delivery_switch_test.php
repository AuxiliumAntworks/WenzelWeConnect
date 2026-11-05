<?php
declare(strict_types=1);
// Decision C3/V3: offer delivery in the tenant path stays closed until TENANT_OFFER_DELIVERY=1; the previous path is
// never affected, customer links need TENANT_PUBLIC_OFFER_LINKS=1. No database, no network.
spl_autoload_register(static function(string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) { require_once $file; }
    }
});
function switchAssert(bool $ok, string $message): void { if (!$ok) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } }
use App\Http\TenantOfferRouteBoundary as Boundary;

$_ENV['APP_ENV'] = 'local';
$_ENV['TENANT_OFFER_READS'] = '0';
foreach (Boundary::DELIVERY as $path) switchAssert(!Boundary::deliveryClosed($path), 'Previous path must not be closed: '.$path);

$_ENV['TENANT_OFFER_READS'] = '1';
unset($_ENV['TENANT_OFFER_DELIVERY']);
foreach (Boundary::DELIVERY as $path) {
    switchAssert(Boundary::deliveryClosed($path), 'Delivery must be closed without switch: '.$path);
    switchAssert(Boundary::deliveryClosed($path.'/'), 'Trailing slash must not bypass: '.$path);
}
switchAssert(!Boundary::deliveryClosed('/system/offers/show'), 'Non-delivery route closed');
$_ENV['TENANT_OFFER_DELIVERY'] = '0';
switchAssert(Boundary::deliveryClosed('/system/offers/send-mail'), 'Switch value 0 opened delivery');
$_ENV['TENANT_OFFER_DELIVERY'] = '1';
foreach (Boundary::DELIVERY as $path) switchAssert(!Boundary::deliveryClosed($path), 'Switch must open delivery: '.$path);
switchAssert(in_array('/system/offers/cooperation-mail', Boundary::DELIVERY, true) && in_array('/system/offers/send-link-mail', Boundary::DELIVERY, true), 'Delivery list incomplete');

// Customer links: own switch on top of the tenant read mode.
$_ENV['TENANT_PUBLIC_OFFER_LINKS'] = '0';
switchAssert(!App\Tenancy\TenantPublicOfferAccess::enabled(), 'Customer links open without switch');
$_ENV['TENANT_PUBLIC_OFFER_LINKS'] = '1';
switchAssert(App\Tenancy\TenantPublicOfferAccess::enabled(), 'Customer link switch ignored');
$_ENV['TENANT_OFFER_READS'] = '0';
switchAssert(!App\Tenancy\TenantPublicOfferAccess::enabled(), 'Customer links open without tenant read mode');
echo "tenant_offer_delivery_switch_test OK\n";
