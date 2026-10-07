<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{OfferReadMode,TenantLeadReader};

final class TenantLeadController extends AbstractController
{
    public function index(): string
    {
        if(\App\Tenancy\LeadTenantMode::enabled() || !OfferReadMode::enabled()){(new LeadController())->index();return '';}
        Auth::requireLogin();Auth::requirePermission('customers.view');
        header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';}
        $pdo=Database::pdo();
        try { $context=\App\Tenancy\TenantCustomerRelation::context($pdo); }
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
        $actor=$context['actor'];$tenant=$context['tenant'];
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
        if (\App\Tenancy\LeadTenantMode::enabled() || !OfferReadMode::enabled()) {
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
        try { $context=\App\Tenancy\TenantCustomerRelation::context($pdo); }
        catch(\RuntimeException $error){if($error->getCode()!==403)throw $error;http_response_code(403);return \e($error->getMessage());}
        $actor=$context['actor'];$tenant=$context['tenant'];
        $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
        $lead = (new TenantLeadReader($pdo))->find($actor, $tenant, $id);
        if (!$lead) {
            http_response_code(404);
            return 'Lead nicht gefunden.';
        }
        return $this->render('tenancy/lead-detail', ['lead'=>$lead, 'entries'=>(new TenantLeadReader($pdo))->entries($actor,$tenant,$id), 'tenant'=>$tenant, 'canEdit'=>Auth::can('customers.edit') && (new \App\Tenancy\TenantLeadWriter($pdo))->context($actor,$tenant,$id)!==null, 'statusLabel'=>\App\Services\LeadCatalogService::statusLabel($pdo, $lead['status_code'])]);
    }
}
