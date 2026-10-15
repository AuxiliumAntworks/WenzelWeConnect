<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\OfferReadMode;
use App\Tenancy\TenantCustomerRelation;
use App\Tenancy\TenantOfferFullPageData;
use App\Tenancy\TenantWorkspace;
use DomainException;

/** Prepared full original offer view entry; the live read route remains unchanged. */
final class TenantOfferFullPageController extends AbstractController
{
    public function show(): string
    {
        if (!OfferReadMode::enabled() || !TenantWorkspace::enabled()) {
            http_response_code(404);
            return 'Angebot nicht gefunden.';
        }
        Auth::requireLogin();
        Auth::requirePermission('offers.view');
        header('Cache-Control: private, no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403);
            return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';
        }
        $offer = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        if ($offer < 1) {
            http_response_code(404);
            return 'Angebot nicht gefunden.';
        }
        try {
            $pdo = Database::pdo();
            $workspace = TenantCustomerRelation::context($pdo, requireWorkspace: true);
            if (!is_array($workspace)) {
                throw new DomainException('Arbeitsmandant fehlt.');
            }
            $draftToken = is_string($_GET['group_draft'] ?? null) ? $_GET['group_draft'] : '';
            $data = (new TenantOfferFullPageData($pdo))->data(
                $workspace['actor'], $workspace['tenant'], $offer, $workspace,
                $_SESSION, \csrf_field(), $_GET, (string)($_SERVER['REQUEST_URI'] ?? ''), $draftToken);
            return $this->render('offers/show', $data);
        } catch (\App\Tenancy\PermissionConflict $error) {
            http_response_code(409);
            return \e($error->getMessage());
        } catch (DomainException $error) {
            http_response_code(403);
            return \e($error->getMessage());
        } catch (\RuntimeException $error) {
            if ($error->getCode() !== 403) { throw $error; }
            http_response_code(403);
            return \e($error->getMessage());
        }
    }
}
