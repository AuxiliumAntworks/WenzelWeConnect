<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Database;
use App\Services\TenderPortalService;
use App\Services\TenderCredentialService;
use DomainException;

final class TenderPortalController extends AbstractController
{
    public function index(): string
    {
        if(\App\Tenancy\TenantTenderMode::enabled()){return (new TenantTenderPortalController())->index();}

        return \App\Http\CustomerLookupResponse::run(fn(): string => $this->indexResponse(), null);
    }

    private function indexResponse(): string
    {
        \require_login();Auth::requirePermission('tenders.view');
        header('Cache-Control: no-store, private');
        $pdo=Database::pdo();
        if (!TenderPortalService::ready($pdo)) { return $this->render('settings/migration-required',['title'=>'Ausschreibungsportale','subtitle'=>'Die Portalverwaltung benötigt ein Datenbankupdate.','migration'=>'318_tender_portals.sql']); }
        $service=new TenderPortalService();$error='';$record=[];
        $id=max(0,(int)($_GET['id'] ?? 0));
        if ($id) { try { $record=$service->find($pdo,$id); } catch (DomainException $e) { http_response_code(404);$error=$e->getMessage(); } }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
            Auth::requirePermission('tenders.edit');\csrf_check();
            try {
                $id=$service->save($pdo,$_POST,(int)\current_user_id());
                Audit::log('tender.portal.saved',\current_user_id(),'tender_portal',(string)$id);
                $this->redirect('/system/tenders/portals?id='.$id.'&saved=1#portal-editor');
            } catch (DomainException $e) {
                http_response_code(422);$error=$e->getMessage();
                // Preserve ordinary input, never echo passwords or ciphertext back into the page.
                $record=array_intersect_key($_POST,array_flip(['id','revision','name','url','username','customer_id','responsible_user_id','login_interval_days','next_login_due','reminder_enabled','is_active']));
                $record+=['is_active'=>0,'reminder_enabled'=>0];
            }
        }
        $record['has_password']=!empty($record['password_encrypted']);unset($record['password_encrypted']);
        $selectedCustomer=(new \App\Services\CustomerLiveSearchService())->selected($pdo,(int)($record['customer_id'] ?? 0));
        $record['customer_name']=$selectedCustomer['name'] ?? '';
        $record['customer_subline']=$selectedCustomer['subline'] ?? '';
        $query=is_scalar($_GET['q'] ?? '')?mb_substr(trim((string)($_GET['q'] ?? '')),0,200):'';$dueOnly=!empty($_GET['due']);
        $listing=$service->listing($pdo,$query,$dueOnly,max(1,(int)($_GET['page'] ?? 1)));
        return $this->render('tenders/portals/index',compact('record','error','query','dueOnly','listing')+['users'=>$service->users($pdo),'canEdit'=>Auth::can('tenders.edit'),'canReveal'=>Auth::can('tenders.credentials.reveal'),'currentUserId'=>(int)\current_user_id()]);
    }

    public function customers(): string
    {
        if(\App\Tenancy\TenantTenderMode::enabled()){return (new TenantTenderPortalController())->customers();}

        return \App\Http\CustomerLookupResponse::run(fn(): string => $this->customersResponse(), ['items'=>[]]);
    }

    private function customersResponse(): string
    {
        \require_login();Auth::requirePermission('tenders.view');header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');
        $query=is_scalar($_GET['q'] ?? '')?mb_substr((string)($_GET['q'] ?? ''),0,200):'';
        return json_encode(['items'=>(new TenderPortalService())->customers(Database::pdo(),$query)],JSON_THROW_ON_ERROR);
    }

    public function login(): void
    {
        if(\App\Tenancy\TenantTenderMode::enabled()){(new TenantTenderPortalController())->login();return;}

        \require_login();Auth::requirePermission('tenders.view');Auth::requirePermission('tenders.edit');\csrf_check();
        $id=(int)($_POST['id'] ?? 0);
        try {
            (new TenderPortalService())->loggedIn(Database::pdo(),$id,(int)($_POST['revision'] ?? 0),(int)\current_user_id());
            Audit::log('tender.portal.login.confirmed',\current_user_id(),'tender_portal',(string)$id);
            $this->redirect('/system/tenders/portals?login_saved=1');
        } catch (DomainException $e) { http_response_code(422);echo $this->render('tenders/portals/error',['message'=>$e->getMessage()]); }
    }

    public function credentials(): string
    {
        if(\App\Tenancy\TenantTenderMode::enabled()){return (new TenantTenderPortalController())->credentials();}

        \require_login();Auth::requirePermission('tenders.view');Auth::requirePermission('tenders.credentials.reveal');\csrf_check();
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, no-cache, must-revalidate, private');header('Pragma: no-cache');
        $id=(int)($_POST['id'] ?? 0);
        try {
            $row=(new TenderPortalService())->find(Database::pdo(),$id);
            $password=TenderCredentialService::portalPasswordDecrypt((string)($row['password_encrypted'] ?? ''),Database::pdo());
            if ($password==='') { throw new DomainException('Kein lesbares Passwort hinterlegt.'); }
            Audit::log('tender.portal.credentials.viewed',\current_user_id(),'tender_portal',(string)$id);
            return json_encode(['password'=>$password],JSON_THROW_ON_ERROR);
        } catch (DomainException $e) { http_response_code(404);return json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR); }
    }
}
