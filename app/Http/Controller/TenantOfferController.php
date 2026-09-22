<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\{Database,Env};
use App\Tenancy\{TenantAccess,OfferActionPermissionResolver,TenantOfferReader,TenantOfferDetailReader};
use DomainException;
use InvalidArgumentException;

/** Local read pilot only; legacy offer routes remain outside this boundary. */
final class TenantOfferController extends AbstractController
{
    public function index(string $listPath = '/admin/tenant-offers'): string
    {
        if(Env::get('APP_ENV')!=='local'||Env::get('TENANT_PERMISSION_UI')!=='1'){http_response_code(404);return 'Nicht gefunden.';}
        Auth::requireLogin();
        if(Auth::isViewAsActive()||Auth::isImpersonating()){http_response_code(403);return 'Mandantenprüfung ist im Ansichtswechsel gesperrt.';}
        header('Cache-Control: no-store');$user=(int)Auth::user()['id'];$pdo=Database::pdo();
        $tenantId=filter_var($_GET['tenant']??null,FILTER_VALIDATE_INT)?:0;
        try {
            $tenant=(new TenantAccess($pdo))->requireForUser($user,$tenantId);
            if (\App\Tenancy\TenantWorkspace::enabled()) { (new \App\Tenancy\TenantWorkspace($pdo))->requireCurrent($user,$tenantId,$_SESSION); }
            if(!(new OfferActionPermissionResolver($pdo))->resolve($user,$tenantId,'action.offers.view')->permissionGranted)throw new DomainException('Kein Angebotsleserecht.');
            $query=$_GET['q']??'';$after=filter_var($_GET['after']??0,FILTER_VALIDATE_INT);
            if(!is_string($query)||$after===false)throw new InvalidArgumentException('Ungültige Suchanfrage.');
            $reader=new TenantOfferReader($pdo);$offer=null;$page=null;
            if(isset($_GET['id'])) {
                $id=filter_var($_GET['id'],FILTER_VALIDATE_INT)?:0;
                $detail=(new TenantOfferDetailReader($pdo))->find($user,$tenantId,$id);
                if(!$detail){http_response_code(404);return 'Angebot nicht gefunden.';}
                $comments=(new \App\Tenancy\TenantOfferCommentReader($pdo))->read($user,$tenantId,$id);
                $offer=$detail['offer'];$items=$detail['items'];$blocks=$detail['blocks'];$freight=$detail['freight'];
                $tenantCloneActions=[];
                if(Auth::can('offers.edit')&&(new \App\Tenancy\OfferActionPermissionResolver($pdo))->resolve($user,$tenantId,'action.offers.create')->permissionGranted){
                    foreach(['duplicate'=>'Duplizieren','version.create'=>'Neue Version'] as $action=>$label)try{(new \App\Tenancy\TenantOfferAccess($pdo))->sameTenantSource($user,$tenantId,$id,$action);$tenantCloneActions[$action]=$label;}catch(\DomainException){}
                }
                $canViewTenantArchives=false;
                if(Auth::can('offers.view'))try{(new \App\Tenancy\TenantOfferAccess($pdo))->offer($user,$tenantId,$id,'archives.view');$canViewTenantArchives=true;}catch(\DomainException){}
                $canEditTenantOffer=false;
                if(Auth::can('offers.edit'))try{(new \App\Tenancy\TenantOfferAccess($pdo))->editable($user,$tenantId,$id);$canEditTenantOffer=true;}catch(\DomainException){}
                $statusFields=[];$statusOptions=[];
                if(\App\Tenancy\TenantOfferStatus::enabled()) {
                    $context=(new \App\Tenancy\TenantOfferStatus($pdo))->context($user,$tenantId,$id);
                    if($context){
                        $statusOptions=$context['options'];
                        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
                        $workspace=(new \App\Tenancy\TenantWorkspace($pdo))->state($user,$_SESSION);
                        $statusFields=\App\Tenancy\PermissionFormContext::sign(['actor'=>$user,'tenant'=>$tenantId,'scope'=>'offers','type'=>'offer_status','subject'=>$id,'expected'=>$context['expected'],'workspace'=>$workspace['revision']],$_SESSION['tenant_permission_form_key']);
                    }
                }
                $commentFields=[];
                if(\App\Tenancy\TenantOfferComment::enabled()&&(new \App\Tenancy\TenantOfferComment($pdo))->allowed($user,$tenantId,$id)){
                    $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
                    $workspace=(new \App\Tenancy\TenantWorkspace($pdo))->state($user,$_SESSION);
                    $commentFields=\App\Tenancy\PermissionFormContext::sign(['actor'=>$user,'tenant'=>$tenantId,'scope'=>'offers','type'=>'offer_comment','subject'=>$id,'request'=>bin2hex(random_bytes(16)),'workspace'=>$workspace['revision']],$_SESSION['tenant_permission_form_key']);
                }
                $trashFields=[];
                if(\App\Tenancy\TenantOfferTrash::enabled()){
                    $expected=(new \App\Tenancy\TenantOfferTrash($pdo))->context($user,$tenantId,$id,false);
                    if($expected!==null){
                        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
                        $workspace=(new \App\Tenancy\TenantWorkspace($pdo))->state($user,$_SESSION);
                        $trashFields=\App\Tenancy\PermissionFormContext::sign(['actor'=>$user,'tenant'=>$tenantId,'scope'=>'offers','type'=>'offer_trash_hide','subject'=>$id,'expected'=>$expected,'workspace'=>$workspace['revision']],$_SESSION['tenant_permission_form_key']);
                    }
                }
                return $this->render('tenancy/offer-detail',compact('tenant','tenantId','offer','items','blocks','freight','comments','listPath','statusFields','statusOptions','commentFields','trashFields','canEditTenantOffer','tenantCloneActions','canViewTenantArchives'));
            } else {$page=$reader->page($user,$tenantId,$query,$after);}
            return $this->render('tenancy/offers',compact('tenant','tenantId','query','offer','page','listPath'));
        } catch(\App\Tenancy\PermissionConflict $e){http_response_code(409);return \e($e->getMessage());}
        catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        catch(InvalidArgumentException $e){http_response_code(422);return \e($e->getMessage());}
    }
}
