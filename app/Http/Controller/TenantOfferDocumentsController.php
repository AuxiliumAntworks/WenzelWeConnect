<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferDocumentPage};

/**
 * Paket C-II-d, decision D9 (12.11.2026): offer document overview in the tenant offer mode via the prepared read model
 * TenantOfferDocumentPage (one read-only snapshot, current tenant rights). Outside offer mode the existing page stays.
 */
final class TenantOfferDocumentsController extends AbstractController
{
    public function index(): ?string
    {
        if (!OfferReadMode::enabled()) {
            (new OfferController())->documents();
            return null;
        }
        Auth::requireLogin();
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            if ($context === null) throw new \DomainException('Angebotsdokumente sind nicht freigegeben.');
            $offerId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
            $secret = $_SESSION['tenant_permission_form_key'] ??= bin2hex(random_bytes(32));
            $data = (new TenantOfferDocumentPage($pdo))->data($context, $offerId, (string)$secret);
            return $this->render('offers/documents', $data);
        } catch (PermissionConflict $error) {
            http_response_code(409);
            return \e($error->getMessage());
        } catch (\DomainException $error) {
            http_response_code(403);
            return \e($error->getMessage());
        } catch (\RuntimeException $error) {
            if ($error->getCode() !== 403) throw $error;
            http_response_code(403);
            return \e($error->getMessage());
        }
    }
}
