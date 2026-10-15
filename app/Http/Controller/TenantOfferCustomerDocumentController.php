<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferCustomerDocument};
use DomainException;
use RuntimeException;

final class TenantOfferCustomerDocumentController extends AbstractController
{
    public function download(): ?string
    {
        if (!OfferReadMode::enabled()) {
            http_response_code(404);
            return 'Dokument nicht gefunden.';
        }
        Auth::requireLogin();
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        $stream = null;
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) {
                throw new DomainException('Dokumentabruf ist im Ansichtswechsel gesperrt.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $offerId = filter_var($_GET['offer_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
            $documentId = filter_var($_GET['document_id'] ?? 0, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) ?: 0;
            $document = (new TenantOfferCustomerDocument($pdo, dirname(__DIR__, 3)))->open(
                (int)$context['actor'], (int)$context['tenant'], $offerId, $documentId);
            $stream = $document['stream'];
            $name = $document['filename'];
            $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'dokument';
            $inline = (string)($_GET['disposition'] ?? '') === 'inline';
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            while (ob_get_level() > 0) ob_end_clean();
            @set_time_limit(0);
            header('Content-Type: '.$document['mime']);
            header('Content-Length: '.$document['size']);
            header('Content-Disposition: '.($inline ? 'inline' : 'attachment').'; filename="'.$ascii.'"; filename*=UTF-8\'\''.rawurlencode($name));
            header('X-Content-Type-Options: nosniff');
            while (!feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) break;
                echo $chunk;
                flush();
            }
            fclose($stream);
            return null;
        } catch (PermissionConflict $error) {
            http_response_code(409);
            return 'Arbeitsmandant wurde zwischenzeitlich geändert.';
        } catch (DomainException $error) {
            http_response_code(404);
            return 'Dokument nicht gefunden.';
        } catch (RuntimeException $error) {
            if ($error->getCode() !== 403 && $error->getCode() !== 404) throw $error;
            http_response_code(404);
            return 'Dokument nicht gefunden.';
        } finally {
            if (is_resource($stream)) fclose($stream);
        }
    }
}
