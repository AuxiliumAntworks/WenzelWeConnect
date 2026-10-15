<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferSourceMail};
use DomainException;
use RuntimeException;

final class TenantOfferSourceMailController extends AbstractController
{
    public function download(): ?string
    {
        if (!OfferReadMode::enabled()) {
            (new OfferController())->sourceMailDownload();
            return null;
        }
        Auth::requireLogin();
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new DomainException('Im Ansichtswechsel gesperrt.');
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $documentId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
            $result = (new TenantOfferSourceMail($pdo, dirname(__DIR__, 3)))->download($context['actor'], $context['tenant'], $documentId);
            $filename = $result['filename'];
            header('Content-Type: message/rfc822');
            header('Content-Length: '.strlen($result['binary']));
            header('Content-Disposition: attachment; filename="'.str_replace('"', '', $filename).'"; filename*=UTF-8\'\''.rawurlencode($filename));
            header('X-Content-Type-Options: nosniff');
            echo $result['binary'];
            return null;
        } catch (PermissionConflict $error) {
            http_response_code(409);
            return $this->render('offers/source-mail-error', ['message'=>$error->getMessage()]);
        } catch (DomainException $error) {
            http_response_code(404);
            return $this->render('offers/source-mail-error', ['message'=>'Originalmail nicht verfügbar.']);
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 403 && $error->getCode() !== 404) throw $error;
            http_response_code($error->getCode());
            return $this->render('offers/source-mail-error', ['message'=>'Originalmail nicht verfügbar.']);
        }
    }
}
