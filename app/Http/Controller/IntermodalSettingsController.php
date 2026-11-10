<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Core\Audit;
use App\Services\IntermodalCompanyLockOverride;
use DomainException;

final class IntermodalSettingsController extends AbstractController
{
    /**
     * Einstellungen → Intermodal: Firmensperre und Katalog „Enthaltene Leistungen“.
     * Streckenabschnitte, Bahnverbindungen, Streckensuche und Kartendienste sind seit 05.11.2026
     * entfernt (keine Karte/kein Transportdiagramm mehr); gespeicherte Daten bleiben unverändert.
     */
    public function index(): void
    {
        \require_login(); Auth::requirePermission('offers.templates'); \App\Http\OfferModuleAccess::requireReady();
        $pdo=Database::pdo();
        $error=''; $post=[];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
            \csrf_check(); $post=$_POST;
            try {
                if (($post['action'] ?? '')==='company_lock') {
                    if (!Auth::isSysadmin() || Auth::viewAsRoleId() !== null || Auth::isImpersonating()) {
                        http_response_code(403); echo 'Diese Einstellung darf nur ein Sysadmin ändern.'; return;
                    }
                    IntermodalCompanyLockOverride::save($pdo,(int)\current_user_id(),$post['company_lock_lifted'] ?? null,$post['company_lock_expected'] ?? null,$_SESSION);
                    $this->redirect('/system/settings/intermodal?saved=1#company-lock');
                } elseif (($post['action'] ?? '')==='included_services') {
                    $result=\App\Services\IntermodalIncludedServiceCatalog::save($pdo,$post['included_services'] ?? [],(int)\current_user_id());
                    Audit::log('intermodal.included_services.saved',\current_user_id(),\App\Services\IntermodalIncludedServiceCatalog::TABLE,null,$result);
                    $this->redirect('/system/settings/intermodal?saved=1#included-services');
                } else { throw new DomainException('Unbekannte Aktion.'); }
            } catch (DomainException $exception) { $error=$exception->getMessage();http_response_code(422); }
        }
        $includedServicesReady=\App\Services\IntermodalIncludedServiceCatalog::ready($pdo);
        $includedServices=\App\Services\IntermodalIncludedServiceCatalog::rows($pdo);
        if ($error!=='' && ($post['action'] ?? '')==='included_services') { $includedServices=array_values(array_filter((array)($post['included_services'] ?? []),'is_array')); }
        $companyLockLifted=IntermodalCompanyLockOverride::lifted($pdo);
        $canManageCompanyLock=Auth::isSysadmin() && Auth::viewAsRoleId()===null && !Auth::isImpersonating();
        echo $this->render('settings/intermodal',compact('error','post','includedServicesReady','includedServices','companyLockLifted','canManageCompanyLock'));
    }
}
