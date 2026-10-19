<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\CustomerDocumentService;
use App\Tenancy\{OfferReadMode, PermissionConflict, TenantCustomerRelation};
use DomainException;
use RuntimeException;
use Throwable;

final class TenantOfferCustomerLetterController extends AbstractController
{
    public function pdf(): ?string
    {
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/plain; charset=UTF-8');
        if (!OfferReadMode::enabled()) {
            http_response_code(404);
            return 'Dokument nicht gefunden.';
        }
        Auth::requireLogin();
        $bufferLevel = ob_get_level();
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                throw new DomainException('Dokumentabruf ist im Ansichtswechsel gesperrt.');
            }
            $pdo = Database::pdo();
            if (!\App\Services\OfferModuleReadinessService::ready($pdo)) {
                http_response_code(503);
                return 'Dokumentenbereich ist noch nicht verfügbar.';
            }
            // An old tab must not silently follow a newly selected workspace.
            $context = TenantCustomerRelation::context($pdo, requireExplicitTenant: true);
            $offerId = filter_var($_GET['offer_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
            $documentId = filter_var($_GET['document_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            ob_start();
            [$filename, $binary, $mime] = CustomerDocumentService::offerLetterPdfBinary(
                $pdo, (int)$context['actor'], (int)$context['tenant'], $offerId, $documentId);
            $unexpectedOutput = ob_get_clean();
            if ($unexpectedOutput !== '' || $mime !== 'application/pdf' || !str_starts_with($binary, '%PDF-')) {
                throw new RuntimeException('Ungültige PDF-Ausgabe.');
            }
            // Keep the established filename, attachment default and UTF-8 download name.
            $safe = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'dokument';
            $inline = (string)($_GET['disposition'] ?? '') === 'inline';
            while (ob_get_level() > 0) ob_end_clean();
            header('Content-Type: application/pdf');
            header('Content-Length: '.strlen($binary));
            header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.$safe.'"; filename*=UTF-8\'\''.rawurlencode($filename));
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') echo $binary;
            return null;
        } catch (PermissionConflict $error) {
            http_response_code(409);
            return 'Arbeitsmandant wurde zwischenzeitlich geändert.';
        } catch (DomainException $error) {
            http_response_code(404);
            return 'Dokument nicht gefunden.';
        } catch (Throwable $error) {
            if ($error instanceof RuntimeException && in_array($error->getCode(), [403, 404], true)) {
                http_response_code(404);
                return 'Dokument nicht gefunden.';
            }
            // No document contents, filesystem paths or credentials in the response/log.
            error_log('Offer letter PDF failed: '.get_class($error).'; offer='.(int)($offerId ?? 0).'; document='.(int)($documentId ?? 0));
            http_response_code(500);
            return 'Das PDF konnte nicht erstellt werden.';
        } finally {
            while (ob_get_level() > $bufferLevel) ob_end_clean();
        }
    }
}
