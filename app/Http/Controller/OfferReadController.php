<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferListPageService;
use App\Tenancy\{TenantAccess,OfferActionPermissionResolver};
use DomainException;
use InvalidArgumentException;

/** Opt-in local migration of the existing list/detail entry points. No production activation. */
final class OfferReadController extends AbstractController
{
    public static function enabled(): bool
    {
        return \App\Tenancy\OfferReadMode::enabled();
    }

    public function index(): string
    {
        if (!self::enabled()) { return (new OfferController())->index(); }
        Auth::requireLogin();
        header('Cache-Control: no-store');
        // Links without tenant (e.g. from the customer page) open the list of the current workspace tenant; access is checked below.
        if (!isset($_GET['tenant']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $target = \App\Views\TenantWorkspaceRenderer::offersUrl('/system/offers'.(($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?'.$_SERVER['QUERY_STRING'] : ''), Auth::user());
            if (str_contains($target, 'tenant=') || $target === '/system/tenant-home') { $this->redirect($target, 303); }
        }
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403); return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';
        }
        try {
            $pdo = Database::pdo();
            $actor = Auth::user(); $user = (int)$actor['id'];
            $tenantId = filter_var($_GET['tenant'] ?? null, FILTER_VALIDATE_INT) ?: 0;
            $tenant = (new TenantAccess($pdo))->requireForUser($user, $tenantId);
            if (\App\Tenancy\TenantWorkspace::enabled()) { (new \App\Tenancy\TenantWorkspace($pdo))->requireCurrent($user,$tenantId,$_SESSION); }
            if (!(new OfferActionPermissionResolver($pdo))->resolve($user, $tenantId, 'action.offers.view')->permissionGranted) {
                throw new DomainException('Kein Angebotsleserecht.');
            }
            foreach ($_GET as $value) {
                if (!is_scalar($value)) { throw new InvalidArgumentException('Ungültiger Filter.'); }
            }
            if (mb_strlen((string)($_GET['q'] ?? '')) > 200) { throw new InvalidArgumentException('Suchtext ist zu lang.'); }
            $canCreateTenantOffer=Auth::can('offers.edit')&&(new OfferActionPermissionResolver($pdo))->resolve($user,$tenantId,'action.offers.create')->permissionGranted;
            $canViewTenantTrash=\App\Tenancy\TenantOfferTrash::enabled()&&\App\Auth\TrashPermission::can(\App\Auth\TrashPermission::OFFERS)&&(new OfferActionPermissionResolver($pdo))->resolve($user,$tenantId,'action.offers.trash.view')->permissionGranted;
            return $this->render('offers/index', (new OfferListPageService())->data($pdo, $_GET, $user, $actor, $tenantId) + compact('tenant','tenantId','canViewTenantTrash','canCreateTenantOffer'));
        } catch (\App\Tenancy\PermissionConflict $e) { http_response_code(409); return \e($e->getMessage()); }
        catch (DomainException $e) { http_response_code(403); return \e($e->getMessage()); }
        catch (InvalidArgumentException $e) { http_response_code(422); return \e($e->getMessage()); }
    }

    public function show(): ?string
    {
        if (!self::enabled()) { (new OfferController())->show(); return null; }
        if (!isset($_GET['id'])) { http_response_code(404); return 'Angebot nicht gefunden.'; }
        // Never invoke legacy detail maintenance, token creation or GET-based unlock here.
        // Paket C-I (decision C4): the unchanged full view with tenant data and rights.
        return (new TenantOfferFullPageController())->show();
    }
}
