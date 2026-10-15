<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\OfferReadMode;
use App\Tenancy\TenantContactScope;
use DomainException;

/** Guard the shared offer/contact-settings asset URL by the contact's own tenant. */
final class TenantOfferContactAssetController extends AbstractController
{
    public function open(): ?string
    {
        if (!OfferReadMode::enabled()) {
            (new OfferController())->contactAsset();
            return null;
        }
        Auth::requireLogin();
        Auth::requirePermission('offers.view');
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Ansichtswechsel ist gesperrt.');
            $id = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $type = $_GET['type'] ?? '';
            if ($id < 1 || !is_string($type) || !in_array($type, ['photo','signature'], true)) {
                throw new DomainException('Kontaktdatei nicht verfügbar.');
            }
            $pdo = Database::pdo();
            if (!TenantContactScope::enabled($pdo)) throw new DomainException('Kontakt-Mandantenzuordnung fehlt.');
            TenantContactScope::requireAsset($pdo, (int)(Auth::user()['id'] ?? 0), $id);
            (new OfferController())->contactAsset();
            return null;
        } catch (DomainException $error) {
            http_response_code(404);
            return null;
        }
    }
}
