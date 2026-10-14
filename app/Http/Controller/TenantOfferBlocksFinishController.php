<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferBlocksFinish};
use DomainException;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/** Register with the complete original offer view; existing form and route remain active meanwhile. */
final class TenantOfferBlocksFinishController extends AbstractController
{
    public function finish(): string
    {
        if (!OfferReadMode::enabled()) { (new OfferController())->blocksFinishAll(); return ''; }
        Auth::requireLogin();
        header('Cache-Control: no-store');
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403); return 'Bausteine sind im Ansichtswechsel gesperrt.';
        }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405); return 'Ungültiger Bausteinaufruf.';
        }
        \App\Http\OfferModuleAccess::requireReady();
        \csrf_check();
        try {
            if (array_diff(array_keys($_POST), ['_csrf','offer_id'])) {
                throw new InvalidArgumentException('Nicht unterstützte Formularfelder.');
            }
            $rawId = $_POST['offer_id'] ?? null;
            if (!is_string($rawId) || !ctype_digit($rawId) || (int)$rawId < 1 || (string)(int)$rawId !== $rawId) {
                throw new InvalidArgumentException('Ungültiges Bausteinformular.');
            }
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            $tenant = (int)$context['tenant'];
            $offerId = (int)$rawId;
            $result = (new TenantOfferBlocksFinish($pdo))->finish((int)$context['actor'], $tenant, $offerId,
                $_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_USER_AGENT'] ?? null);
            $target = '/system/offers/show?tenant='.$tenant.'&id='.$offerId.'&'.($result['status']==='saved'
                ? 'blocks_finished='.$result['changed'] : 'blocks_finish_error='.$result['status']).'#offer-blocks';
        } catch (PermissionConflict $error) { http_response_code(409); return \e($error->getMessage()); }
        catch (DomainException $error) { http_response_code(403); return \e($error->getMessage()); }
        catch (InvalidArgumentException $error) { http_response_code(422); return \e($error->getMessage()); }
        catch (RuntimeException $error) {
            if ($error->getCode() === 403) { http_response_code(403); return \e($error->getMessage()); }
            error_log('Tenant offer blocks finish failed: '.get_class($error));
            http_response_code(500); return 'Die Bausteine konnten nicht gesammelt als fertig markiert werden.';
        } catch (Throwable $error) {
            error_log('Tenant offer blocks finish failed: '.get_class($error));
            http_response_code(500); return 'Die Bausteine konnten nicht gesammelt als fertig markiert werden.';
        }
        $this->redirect($target, 303);
    }
}
