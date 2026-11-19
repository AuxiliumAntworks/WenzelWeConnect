<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,PermissionConflict,TenantCustomerRelation,TenantOfferSalesDefaults};

/**
 * Paket C-II-d, decision D8 (12.11.2026): "Kundenbetreuer übernehmen" per tenant. Outside the offer mode the existing
 * controller runs (now limited to the legacy owner's offers).
 */
final class TenantOfferSalesDefaultsController extends AbstractController
{
    public function apply(): ?string
    {
        if (!OfferReadMode::enabled()) {
            (new OfferController())->assignDefaultSalesContacts();
            return null;
        }
        Auth::requireLogin();
        Auth::requirePermission('offers.edit');
        if (!\App\Services\SalesAssignmentPolicy::canManage()) { http_response_code(403); return 'Nicht berechtigt.'; }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { $this->redirect('/system/offers'); }
        \csrf_check();
        \App\Http\OfferModuleAccess::requireReady();
        header('Cache-Control: private, no-store');
        try {
            if (Auth::isViewAsActive() || Auth::isImpersonating()) throw new \DomainException('Im Ansichtswechsel gesperrt.');
            $pdo = Database::pdo();
            $context = TenantCustomerRelation::context($pdo);
            if ($context === null) throw new \DomainException('Der Mandanten-Angebotsbetrieb ist nicht freigegeben.');
            $result = (new TenantOfferSalesDefaults($pdo))->apply((int)$context['actor'], (int)$context['tenant']);
            $this->redirect('/system/offers?'.http_build_query([
                'tenant'=>(int)$context['tenant'],
                'sales_defaults_assigned'=>$result['assigned'],
                'sales_defaults_missing'=>$result['missing'],
                'sales_defaults_without_default'=>$result['without_default'],
            ]));
        } catch (PermissionConflict $error) {
            http_response_code(409);
            return \e($error->getMessage());
        } catch (\DomainException $error) {
            http_response_code(403);
            return \e($error->getMessage());
        }
        return null;
    }
}
