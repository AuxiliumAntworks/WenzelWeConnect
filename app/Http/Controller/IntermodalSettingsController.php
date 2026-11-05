<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Core\Audit;
use App\Services\IntermodalCompanyLockOverride;
use App\Services\IntermodalConnectionService;
use App\Services\IntermodalMapService;
use App\Services\IntermodalRouteProposalService;
use App\Services\IntermodalRoutingService;
use App\Services\OfferSettingStore;
use DomainException;

final class IntermodalSettingsController extends AbstractController
{
    public function template(): void
    {
        \require_login(); Auth::requirePermission('offers.templates');
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        $template=IntermodalConnectionService::templates()[(string)($_GET['key'] ?? '')] ?? null;
        header('Content-Type: application/json; charset=utf-8');
        if (!$template) { http_response_code(404); echo '{"error":"Vorlage fehlt"}'; return; }
        echo json_encode(['coords'=>$template['path']], JSON_THROW_ON_ERROR);
    }

    public function proposal(): void
    {
        \require_login(); Auth::requirePermission('offers.templates');
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
        header('Content-Type: application/json; charset=utf-8');
        $source=(string)($_GET['source'] ?? 'auto');
        try {
            $result=(new IntermodalRouteProposalService())->resolve(Database::pdo(),(int)($_GET['from'] ?? 0),(int)($_GET['to'] ?? 0),$source,(int)($_GET['exclude_id'] ?? 0));
            echo json_encode($result,JSON_THROW_ON_ERROR);
        } catch (DomainException $error) {
            http_response_code(422); echo json_encode(['error'=>$error->getMessage(),'source'=>$source],JSON_UNESCAPED_UNICODE);
        }
    }

    public function index(): void
    {
        \require_login(); Auth::requirePermission('offers.templates'); \App\Http\OfferModuleAccess::requireReady();
        $pdo=Database::pdo(); $service=new IntermodalConnectionService();
        if (!$service->ready($pdo)) {
            echo $this->render('settings/migration-required',['title'=>'Intermodal-Verbindungen einrichten','subtitle'=>'Die Streckenverwaltung benötigt ein Datenbankupdate.','migration'=>'316_intermodal_segment_status.sql (setzt Migrationen 314 und 315 voraus)']); return;
        }
        $error=''; $post=[];
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
            \csrf_check(); $post=$_POST;
            try {
                if (($post['action'] ?? '')==='segment') {
                    $upload='';$file=$_FILES['geometry_file'] ?? null;
                    if ($file && (int)$file['error'] !== UPLOAD_ERR_NO_FILE) {
                        if ((int)$file['error'] !== UPLOAD_ERR_OK || (int)$file['size']>5_000_000 || !is_uploaded_file($file['tmp_name'])) { throw new DomainException('Die GeoJSON-Datei konnte nicht hochgeladen werden (maximal 5 MB).'); }
                        $upload=(string)file_get_contents($file['tmp_name']);
                    }
                    $id=$service->saveSegment($pdo,$post,$upload,(int)\current_user_id());$kind='segment';
                } elseif (($post['action'] ?? '')==='connection') {
                    $id=$service->saveConnection($pdo,$post,(int)\current_user_id());$kind='connection';
                } elseif (($post['action'] ?? '')==='generate_connections') {
                    $result=(new \App\Services\IntermodalConnectionGenerationService())->generate($pdo,(int)\current_user_id());
                    Audit::log('intermodal.connections.generated',\current_user_id(),'offer_intermodal_connections',null,$result);
                    $_SESSION['intermodal_generation_result']=$result;
                    $this->redirect('/system/settings/intermodal#connections');
                } elseif (($post['action'] ?? '')==='company_lock') {
                    if (!Auth::isSysadmin() || Auth::viewAsRoleId() !== null || Auth::isImpersonating()) {
                        http_response_code(403); echo 'Diese Einstellung darf nur ein Sysadmin ändern.'; return;
                    }
                    IntermodalCompanyLockOverride::save($pdo,(int)\current_user_id(),$post['company_lock_lifted'] ?? null,$post['company_lock_expected'] ?? null,$_SESSION);
                    $this->redirect('/system/settings/intermodal?saved=1#company-lock');
                } elseif (($post['action'] ?? '')==='included_services') {
                    $result=\App\Services\IntermodalIncludedServiceCatalog::save($pdo,$post['included_services'] ?? [],(int)\current_user_id());
                    Audit::log('intermodal.included_services.saved',\current_user_id(),\App\Services\IntermodalIncludedServiceCatalog::TABLE,null,$result);
                    $this->redirect('/system/settings/intermodal?saved=1#included-services');
                } elseif (($post['action'] ?? '')==='services') {
                    $profile=strtolower(trim((string)($post['intermodal_rail_router_profile'] ?? '')));
                    if ($profile!=='' && !preg_match('/^[a-z_]{1,30}$/',$profile)) { throw new DomainException('Ungültiges Bahn-Router-Profil (nur Kleinbuchstaben und _).'); }
                    OfferSettingStore::save($pdo,'intermodal_overpass_url',IntermodalRoutingService::normalizeServiceUrl((string)($post['intermodal_overpass_url'] ?? '')),'text','Intermodal: Overpass-URL','Bahnnetz-Suche; leer = öffentlicher Server overpass-api.de');
                    OfferSettingStore::save($pdo,'intermodal_railway_overlay_url',IntermodalRoutingService::normalizeServiceUrl((string)($post['intermodal_railway_overlay_url'] ?? ''),true),'text','Intermodal: OpenRailwayMap-Overlay','Kachel-URL mit {z}/{x}/{y}; leer = OpenRailwayMap-Standard');
                    OfferSettingStore::save($pdo,'intermodal_rail_router_url',IntermodalRoutingService::normalizeServiceUrl((string)($post['intermodal_rail_router_url'] ?? '')),'text','Intermodal: Bahn-Router-Basis-URL','OSRM-kompatibel; leer = kein Bahn-Router');
                    OfferSettingStore::save($pdo,'intermodal_rail_router_profile',$profile,'text','Intermodal: Bahn-Router-Profil','z. B. train');
                    Audit::log('intermodal.services.saved',\current_user_id(),'offer_settings','intermodal_services');
                    $this->redirect('/system/settings/intermodal?saved=1#services');
                } else { throw new DomainException('Unbekannte Aktion.'); }
                Audit::log('intermodal.'.$kind.'.saved',\current_user_id(),'intermodal_'.$kind,(string)$id);
                $this->redirect('/system/settings/intermodal?'.$kind.'='.$id.'&saved=1#'.$kind.'-editor');
            } catch (DomainException $exception) { $error=$exception->getMessage();http_response_code(422); }
        }
        $segments=$service->segments($pdo);$connections=$service->connections($pdo);$terminals=$service->terminals($pdo);
        $segment=null;$connection=null;
        foreach ($segments as $row) { if ((int)$row['id']===(int)($_GET['segment'] ?? 0)) { $segment=$row; } }
        foreach ($connections as $row) { if ((int)$row['id']===(int)($_GET['connection'] ?? 0)) { $connection=$row; } }
        if ($error!=='') {
            if (($post['action'] ?? '')==='segment') {
                $segment=$post+['is_active'=>0,'status'=>'unreviewed'];
                $storedJson='[]';
                foreach ($segments as $row) { if ((int)$row['id']===(int)($post['id'] ?? 0)) { $storedJson=(string)($row['geometry_json'] ?? '[]'); } }
                $segment['geometry_json']=IntermodalConnectionService::editorPreviewGeometry((string)($post['geometry_geojson'] ?? ''), $storedJson);
            }
            elseif (($post['action'] ?? '')==='connection') { $connection=$post+['is_active'=>0];$connection['segment_ids_json']=json_encode($post['segment_ids'] ?? []); }
        }
        $generationResult=$_SESSION['intermodal_generation_result'] ?? null;
        unset($_SESSION['intermodal_generation_result']);
        $templates=IntermodalConnectionService::templates();
        $availableConnectionIds=array_column($service->options($pdo),'id');
        $serviceSettings=[
            'overpass'=>IntermodalMapService::overpassUrl(),
            'overlay'=>IntermodalRoutingService::railwayOverlayUrl(),
            'router'=>IntermodalRoutingService::railRouterBaseUrl(),
            'profile'=>IntermodalRoutingService::railRouterProfile(),
        ];
        $includedServicesReady=\App\Services\IntermodalIncludedServiceCatalog::ready($pdo);
        $includedServices=\App\Services\IntermodalIncludedServiceCatalog::rows($pdo);
        if ($error!=='' && ($post['action'] ?? '')==='included_services') { $includedServices=array_values(array_filter((array)($post['included_services'] ?? []),'is_array')); }
        $companyLockLifted=IntermodalCompanyLockOverride::lifted($pdo);
        $canManageCompanyLock=Auth::isSysadmin() && Auth::viewAsRoleId()===null && !Auth::isImpersonating();
        echo $this->render('settings/intermodal',get_defined_vars());
    }
}
