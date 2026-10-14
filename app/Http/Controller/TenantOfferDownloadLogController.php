<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferDownloadLog};

/** Prepared for the full offer route switch; the existing route remains active meanwhile. */
final class TenantOfferDownloadLogController extends AbstractController
{
    public function index(): ?string
    {
        if (!OfferReadMode::enabled()) {
            (new OfferController())->downloadLog();
            return null;
        }
        Auth::requireLogin();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $offerId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $data = (new TenantOfferDownloadLog($pdo))->data($context['actor'], $context['tenant'], $offerId);
            return $this->render('offers/download-log', $data);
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
