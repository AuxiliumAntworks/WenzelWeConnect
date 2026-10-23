<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\AddressMapSnapshotService;
use App\Tenancy\{OfferReadMode, TenantCustomerRelation, TenantOfferAddressMaps};
use DomainException;
use Throwable;

/** Preserve the existing POST and old open form fields; production offer switch remains separate. */
final class TenantOfferAddressMapController extends AbstractController
{
    public function assign(): void
    {
        if (!OfferReadMode::enabled()) {
            (new OfferAddressMapController())->assign();
            return;
        }
        Auth::requireLogin();
        Auth::requirePermission('offers.edit');
        Auth::requirePermission('customers.view');
        \App\Http\OfferModuleAccess::requireReady();
        \csrf_check();
        header('Cache-Control: private, no-store');
        $offerId = filter_var($_POST['offer_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        $mapId = filter_var($_POST['map_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
        $remove = ($_POST['action'] ?? '') === 'remove';
        $tenant = 0;
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                throw new DomainException('Kartenzuordnung ist im Ansichtswechsel gesperrt.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $tenant = (int)$context['tenant'];
            (new TenantOfferAddressMaps($pdo, new AddressMapSnapshotService()))->assign(
                (int)$context['actor'], $tenant, $offerId, $mapId, $remove,
                $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
            $target = '/system/offers/documents?tenant='.$tenant.'&id='.$offerId.'&map_saved=1';
        } catch (Throwable $error) {
            if (!$error instanceof DomainException) error_log('Offer tenant map assignment failed: '.get_class($error));
            $target = '/system/offers/documents?'.($tenant > 0 ? 'tenant='.$tenant.'&' : '').'id='.$offerId
                .'&map_error='.rawurlencode($error instanceof DomainException ? $error->getMessage() : 'Die Karte konnte nicht zugeordnet werden.');
        }
        $this->redirect($target);
    }
}
