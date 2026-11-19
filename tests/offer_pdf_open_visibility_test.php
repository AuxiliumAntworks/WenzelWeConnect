<?php
declare(strict_types=1);
// Nutzerauftrag 12.11.2026: PDF-Icon in der Bausteinleiste nutzt dieselbe Regel wie /system/offers/pdf.
require __DIR__.'/../app/bootstrap.php';
use App\Core\Env;
use App\Tenancy\OfferPdfOpenVisibility;
function visibilityCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$_ENV['TENANT_OFFER_READS'] = '0';
visibilityCheck(OfferPdfOpenVisibility::allowed($pdo, 486) === true, 'Wenzel path: visible like "PDF öffnen" on the offer page');
visibilityCheck(OfferPdfOpenVisibility::allowed($pdo, 0) === false, 'Invalid offer id must stay hidden');
// Mandantenbetrieb ohne gültigen Kontext/Recht: verborgen statt Fehler.
$_ENV['TENANT_OFFER_READS'] = '1'; $_ENV['APP_ENV'] = 'local';
visibilityCheck(App\Tenancy\OfferReadMode::enabled(), 'Tenant read mode active in test');
$_SESSION = [];
visibilityCheck(OfferPdfOpenVisibility::allowed($pdo, 486) === false, 'Tenant path without actor/right must stay hidden');
unset($_SESSION);
visibilityCheck(OfferPdfOpenVisibility::allowed($pdo, 486) === false, 'Unexpected failure hides icon instead of breaking the page');
$source = file_get_contents(__DIR__.'/../app/Tenancy/OfferPdfOpenVisibility.php');
visibilityCheck(str_contains($source, "->offer((int)\$context['actor'], (int)\$context['tenant'], \$offerId, 'pdf.open')"), 'Same object/action check as TenantOfferPdfController');
visibilityCheck(str_contains($source, 'Auth::isViewAsActive() || Auth::isImpersonating()'), 'View-as lock like the PDF route');
echo "PASS offer PDF open visibility: Wenzel path visible, invalid id hidden, tenant path uses pdf.open object right and view-as lock.\n";
