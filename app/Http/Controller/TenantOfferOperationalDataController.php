<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferOperationalData};
use DomainException;
use InvalidArgumentException;
use Throwable;

/** Inactive until the complete offer view and its actions switch together. */
final class TenantOfferOperationalDataController extends AbstractController
{
    public function update(): string
    {
        if (!OfferReadMode::enabled()) { (new OfferController())->operationalDataUpdate(); return ''; }
        Auth::requireLogin();
        header('Cache-Control: no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403); return 'Operative Auftragsdaten sind im Ansichtswechsel gesperrt.';
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405); return 'Ungültiger Aufruf.';
        }
        \App\Http\OfferModuleAccess::requireReady();
        \csrf_check();
        try {
            $rawId = $_POST['offer_id'] ?? null;
            if (!is_string($rawId) || !ctype_digit($rawId) || (int)$rawId < 1 || (string)(int)$rawId !== $rawId) {
                throw new InvalidArgumentException('Ungültiges Angebotsformular.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $tenant = (int)$context['tenant'];
            $offerId = (int)$rawId;
            (new TenantOfferOperationalData($pdo))->update((int)$context['actor'], $tenant, $offerId, $_POST);
            $target = '/system/offers/show?tenant='.$tenant.'&id='.$offerId.'&operational_saved=1#offer-operational-data';
        } catch (PermissionConflict $error) { http_response_code(409); return \e($error->getMessage()); }
        catch (DomainException $error) { http_response_code(403); return \e($error->getMessage()); }
        catch (InvalidArgumentException $error) {
            if (!isset($offerId, $tenant)) { http_response_code(422); return \e($error->getMessage()); }
            $target = '/system/offers/show?tenant='.$tenant.'&id='.$offerId.'&operational_error=1#offer-operational-data';
        } catch (Throwable $error) {
            error_log('Tenant offer operational data failed: '.get_class($error));
            if (!isset($offerId, $tenant)) {
                http_response_code(500); return 'Die operativen Auftragsdaten konnten nicht gespeichert werden.';
            }
            $target = '/system/offers/show?tenant='.$tenant.'&id='.$offerId.'&operational_error=1#offer-operational-data';
        }
        $this->redirect($target, 303);
    }
}
