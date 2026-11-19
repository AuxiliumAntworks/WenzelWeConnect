<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\Auth;
use PDO;

/**
 * Nutzerauftrag 12.11.2026: Anzeige des PDF-Icons in den Bausteinleisten.
 * Gleiche Regel wie der direkte Aufruf von /system/offers/pdf (TenantOfferPdfController):
 * Wenzel-Weg ohne Mandanten-Lesemodus wie bisher sichtbar (Angebotsseite zeigt „PDF öffnen“ dort ebenfalls immer),
 * im Mandantenbetrieb nur mit aktueller Aktion „pdf.open“ auf genau diesem Angebot.
 */
final class OfferPdfOpenVisibility
{
    public static function allowed(PDO $pdo, int $offerId): bool
    {
        if ($offerId <= 0) return false;
        if (!OfferReadMode::enabled()) return true;
        if (Auth::isViewAsActive() || Auth::isImpersonating()) return false;
        try {
            $context = TenantCustomerRelation::context($pdo);
            if (!is_array($context)) return false;
            (new TenantOfferAccess($pdo))->offer((int)$context['actor'], (int)$context['tenant'], $offerId, 'pdf.open');
            return true;
        } catch (\DomainException|\RuntimeException) {
            return false;
        } catch (\Throwable $error) {
            // Reine Anzeigeentscheidung: im Zweifel Icon ausblenden, Bearbeitungsseite nicht abbrechen; der PDF-Aufruf prüft selbst.
            error_log('Offer PDF icon visibility check failed for offer '.$offerId.': '.$error->getMessage());
            return false;
        }
    }
}
