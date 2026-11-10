<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Http\OfferModuleAccess;
use App\Services\PriceRequestConversationNotificationService;
use App\Services\PriceRequestConversationService;
use App\Services\SpotPriceRequestSchemaService;
use InvalidArgumentException;
use Throwable;

final class PriceRequestConversationController extends AbstractController
{
    public function status(): void
    {
        \require_login();
        Auth::requirePermission('offers.view');
        Auth::requirePermission('offers.edit');
        \csrf_check();
        OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $requestId = (int)($_POST['id'] ?? 0);
        // Paket C-II-b2: request of the current tenant (previous path: of the legacy owner) and price request rights.
        \App\Tenancy\TenantPriceRequestAccess::requireRequest($pdo, $requestId, 'participate');
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        try {
            (new PriceRequestConversationService())->changeStatus($pdo, $requestId, (int)\current_user_id(),
                (int)($_POST['last_message_id'] ?? 0), $action);
            $flash = ['status_saved' => $action === 'complete' ? 'Rückfrage abgeschlossen.' : 'Rückfrage erneut geöffnet.'];
        } catch (\DomainException | \InvalidArgumentException | \RuntimeException $e) {
            $flash = ['error' => $e instanceof \PDOException ? 'Der Rückfragestatus konnte nicht gespeichert werden. Bitte erneut versuchen.' : $e->getMessage()];
        } catch (Throwable) {
            $flash = ['error' => 'Der Rückfragestatus konnte nicht gespeichert werden. Bitte erneut versuchen.'];
        }
        if ($action === 'complete' && isset($flash['status_saved'])) {
            try {
                $notified = (new PriceRequestConversationNotificationService())->notifyCompleted($pdo, $requestId, (int)\current_user_id());
            } catch (Throwable) {
                $notified = false;
            }
            if (!$notified) {
                error_log('Price request completion notification failed for request #'.$requestId);
                $flash['warning'] = 'Die Rückfrage ist abgeschlossen, aber die Abschlussbenachrichtigung konnte nicht an alle Beteiligten versendet werden. Bitte diese anderweitig informieren; die Rückfrage nicht erneut abschließen.';
            }
        }
        $_SESSION['price_request_conversation'][$requestId] = $flash;
        $this->redirect('/system/offers/price-requests/show?id='.$requestId.'#rueckfragen', 303);
    }

    public function create(): void
    {
        \require_login();
        Auth::requirePermission('offers.view');
        Auth::requirePermission('offers.edit');
        \csrf_check();
        OfferModuleAccess::requireReady();
        $pdo = Database::pdo();
        SpotPriceRequestSchemaService::schemaEnsure($pdo);
        $requestId = (int)($_POST['id'] ?? 0);
        \App\Tenancy\TenantPriceRequestAccess::requireRequest($pdo, $requestId, 'participate');
        $request = $pdo->prepare('SELECT id FROM spot_price_requests WHERE id=:id');
        $request->execute([':id' => $requestId]);
        if (!$request->fetchColumn()) {
            http_response_code(404);
            echo 'Preisanfrage nicht gefunden.';
            return;
        }
        $message = is_string($_POST['message'] ?? null) ? $_POST['message'] : '';
        $authorId = (int)\current_user_id();
        $flash = ['message' => $message];
        try {
            (new PriceRequestConversationService())->add($pdo, $requestId, $authorId, $message);
            $flash = ['saved' => true];
        } catch (InvalidArgumentException $e) {
            $flash['error'] = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Price request conversation save failed: '.$e->getMessage());
            $flash['error'] = 'Die Nachricht konnte nicht gespeichert werden. Bitte erneut versuchen.';
        }
        if (!empty($flash['saved'])) {
            try {
                $notified = (new PriceRequestConversationNotificationService())->notify($pdo, $requestId, $authorId);
            } catch (Throwable) {
                $notified = false;
            }
            if (!$notified) {
                error_log('Price request conversation notification failed for request #'.$requestId);
                $flash['warning'] = 'Die Nachricht ist gespeichert, aber die E-Mail-Benachrichtigung konnte nicht an alle Empfänger versendet werden. Bitte den Empfänger anderweitig verständigen; die Nachricht nicht erneut absenden.';
            }
        }
        $_SESSION['price_request_conversation'][$requestId] = $flash;
        $this->redirect('/system/offers/price-requests/show?id='.$requestId.'#rueckfragen', 303);
    }
}
