<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantLeadReader,TenantWorkspace};

final class TenantLeadController extends AbstractController
{
    public function index(): string
    {
        if(!OfferReadMode::enabled()){(new LeadController())->index();return '';}
        Auth::requireLogin();Auth::requirePermission('customers.view');
        header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';}
        $pdo=Database::pdo();$actor=(int)Auth::user()['id'];
        $state=(new TenantWorkspace($pdo))->state($actor,$_SESSION);
        $tenant=(int)($state['current']['id']??0);
        $requested=isset($_GET['tenant'])?filter_var($_GET['tenant'],FILTER_VALIDATE_INT):$tenant;
        if(!$tenant||$requested!==$tenant){http_response_code(403);return 'Bitte den passenden Arbeitsmandanten wählen.';}
        $query=$_GET['q']??'';$status=$_GET['status']??'';$after=filter_var($_GET['after']??0,FILTER_VALIDATE_INT);
        try {
            if(!is_string($query)||!is_string($status)||$after===false)throw new \InvalidArgumentException('Ungültiger Suchfilter.');
            $page=(new TenantLeadReader($pdo))->page($actor,$tenant,$query,$status,$after);
            $statuses=\App\Services\LeadCatalogService::statuses($pdo,false);
            $canCreate=Auth::can('customers.edit')&&(new \App\Tenancy\TenantLeadWriter($pdo))->allowed($actor,$tenant);
            return $this->render('tenancy/leads',compact('tenant','query','status','after','page','statuses','canCreate'));
        }catch(\InvalidArgumentException $error){http_response_code(422);return \e($error->getMessage());}
    }

    public function show(): string
    {
        if (!OfferReadMode::enabled()) {
            (new LeadController())->show();
            return '';
        }
        Auth::requireLogin();
        Auth::requirePermission('customers.view');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            http_response_code(405);
            header('Allow: GET');
            return 'Diese Leadansicht ist schreibgeschützt.';
        }
        if (Auth::isViewAsActive() || Auth::isImpersonating()) {
            http_response_code(403);
            return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';
        }
        $pdo = Database::pdo();
        $actor = (int)Auth::user()['id'];
        $state = (new TenantWorkspace($pdo))->state($actor, $_SESSION);
        $tenant = (int)($state['current']['id'] ?? 0);
        $requested = isset($_GET['tenant']) ? filter_var($_GET['tenant'], FILTER_VALIDATE_INT) : $tenant;
        if (!$tenant || $requested !== $tenant) {
            http_response_code(403);
            return 'Bitte den passenden Arbeitsmandanten wählen.';
        }
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $lead = (new TenantLeadReader($pdo))->find($actor, $tenant, $id);
        if (!$lead) {
            http_response_code(404);
            return 'Lead nicht gefunden.';
        }
        return $this->render('tenancy/lead-detail', ['lead'=>$lead, 'tenant'=>$tenant, 'canEdit'=>Auth::can('customers.edit') && (new \App\Tenancy\TenantLeadWriter($pdo))->context($actor,$tenant,$id)!==null, 'statusLabel'=>\App\Services\LeadCatalogService::statusLabel($pdo, $lead['status_code'])]);
    }
}
