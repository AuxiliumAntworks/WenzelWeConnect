<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferCommentService;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferNote};
use DomainException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Prepared legacy-composer note route; register with the complete tenant offer view. */
final class TenantOfferNoteController extends AbstractController
{
    public function create(): string
    {
        if (!OfferReadMode::enabled()) { (new OfferController())->noteCreate(); return ''; }
        Auth::requireLogin();
        header('Cache-Control: no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) { http_response_code(403); return 'Notizen sind im Ansichtswechsel gesperrt.'; }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); return 'Ungültiger Notizaufruf.'; }
        \App\Http\OfferModuleAccess::requireReady();
        \csrf_check();
        try {
            if (array_diff(array_keys($_POST), ['_csrf','offer_id','comment_text'])) { throw new InvalidArgumentException('Nicht unterstützte Formularfelder.'); }
            $rawId = $_POST['offer_id'] ?? null;
            $rawText = $_POST['comment_text'] ?? null;
            if (!is_string($rawId) || !ctype_digit($rawId) || (int)$rawId < 1 || (string)(int)$rawId !== $rawId || !is_string($rawText)) {
                throw new InvalidArgumentException('Ungültiges Notizformular.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $tenant = (int)$context['tenant'];
            $offer = (int)$rawId;
            if (OfferCommentService::normalizeForStorage($rawText) === '') {
                $target = '/system/offers/show?tenant='.$tenant.'&id='.$offer.'&offer_note_error=empty#offer-comments';
            } else {
                $id = (new TenantOfferNote($pdo))->create((int)Auth::user()['id'], $tenant, $offer, $rawText,
                    $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
                $target = '/system/offers/show?tenant='.$tenant.'&id='.$offer.'&offer_note_saved=1&note_id='.$id.'#offer-comments';
            }
        } catch (PermissionConflict $error) { http_response_code(409); return \e($error->getMessage()); }
        catch (DomainException $error) { http_response_code(403); return \e($error->getMessage()); }
        catch (RuntimeException $error) {
            if ($error->getCode() === 403) { http_response_code(403); return \e($error->getMessage()); }
            error_log('Tenant offer note create failed: '.get_class($error));
            http_response_code(500); return 'Angebotsnotiz konnte nicht gespeichert werden.';
        } catch (InvalidArgumentException $error) { http_response_code(422); return \e($error->getMessage()); }
        catch (Throwable $error) {
            error_log('Tenant offer note create failed: '.get_class($error));
            http_response_code(500); return 'Angebotsnotiz konnte nicht gespeichert werden.';
        }
        $this->redirect($target);
    }
}
