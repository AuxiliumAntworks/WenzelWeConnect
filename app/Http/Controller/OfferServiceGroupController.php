<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\OfferServiceGroupService;
use App\Services\OfferServiceGroupPolicy;
use App\Services\OfferServiceGroupLayout;
use DomainException;

final class OfferServiceGroupController extends AbstractController
{
    public function index(): string
    {
        // Further tenants: signed, tenant-bound service groups (Paket C-I); the previous path stays unchanged.
        if(\App\Tenancy\OfferReadMode::enabled())return (new TenantOfferServiceGroupController())->index();
        \require_login();Auth::requirePermission('offers.edit');\App\Http\OfferModuleAccess::requireReady();
        $pdo=Database::pdo();$service=new OfferServiceGroupService($pdo);
        $offerId=(int)($_POST['offer_id']??$_GET['offer_id']??0);
        if(!OfferServiceGroupPolicy::ready($pdo)){http_response_code(409);return $this->render('offers/show-error',['message'=>'Leistungsgruppen sind noch nicht aktiviert.']);}
        try{$offer=$service->authorize((int)\current_user_id(),$offerId);}catch(DomainException $e){http_response_code(403);$error=$e->getMessage();return $this->render('offers/service-groups/error',compact('offerId','error'));}
        if(\App\Services\OfferEditLockService::isLocked($offer)){http_response_code(409);$error='Das Angebot ist für die Bearbeitung gesperrt.';return $this->render('offers/service-groups/error',compact('offerId','error'));}
        $action=(string)($_POST['action']??$_GET['action']??'create');$error='';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try{
                $service->mutate((int)\current_user_id(),$offerId,(string)($_POST['revision']??''),$action,$_POST);
                $this->redirect('/system/offers/show?id='.$offerId.'&saved=1#offer-blocks',303);
            }catch(\Throwable $e){
                $expected=$e instanceof DomainException || $e instanceof \App\Services\OfferCompanyRuleViolation;
                $error=$expected?$e->getMessage():'Die Änderung konnte nicht gespeichert werden. Bitte erneut versuchen.';
                if(!$expected)error_log('Offer service group mutation failed: '.$e->getMessage());
                http_response_code($expected?409:500);
                if(!in_array($action,['create','assign','move_group','delete'],true))return $this->render('offers/service-groups/error',compact('offerId','error'));}
        }
        $rows=$service->rows($offerId);$revision=$service::revision($rows);
        $groups=OfferServiceGroupLayout::ordered(array_values(array_filter($rows,fn($r)=>OfferServiceGroupPolicy::isGroup($r)&&(int)$r['is_enabled']===1)));
        $id=(int)($_POST['group_id']??$_GET['group_id']??0);$blockId=(int)($_POST['block_id']??$_GET['block_id']??0);
        $affected=$id>0?$service::affected($rows,$id):[];
        $block=null;foreach($rows as $r)if((int)$r['id']===$blockId&&(int)$r['is_enabled']===1)$block=$r;
        $catalog=[];foreach($pdo->query('SELECT id,code,service_group_kinds,service_group_terms FROM offer_blocks')->fetchAll(\PDO::FETCH_ASSOC) as $library)$catalog[(int)$library['id']]=$library;
        $legacyGroups=array_filter($rows,fn($r)=>!OfferServiceGroupPolicy::isGroup($r)&&OfferServiceGroupPolicy::code($r)==='logistics.services'&&(int)$r['is_enabled']===1);
        if($action==='assign')$groups=array_merge($groups,array_values($legacyGroups));
        return $this->render('offers/service-groups/action',compact('offer','offerId','action','error','revision','groups','rows','id','blockId','affected','block','legacyGroups','catalog'));
    }
}
