<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\{Database,Audit};
use App\Services\{TenderPortalService,TenderCredentialService,CustomerLiveSearchService};
use App\Tenancy\{TenantCustomerRelation,TenantTenderPortalAccess,PermissionFormContext,PermissionConflict};

final class TenantTenderPortalController extends AbstractController
{
    public function index(): string {return $this->dispatch('index');}
    public function customers(): string {return $this->dispatch('customers');}
    public function login(): string {return $this->dispatch('login');}
    public function credentials(): string {return $this->dispatch('credentials');}
    public function tenderCredentials(): string {if(!\App\Tenancy\TenantTenderMode::enabled())(new TenderController())->credentials();return $this->dispatch('tenderCredentials');}

    private function dispatch(string $action): string
    {
        $json=in_array($action,['customers','credentials','tenderCredentials'],true);
        header('Cache-Control: no-store, private');
        if($json)header('Content-Type: application/json; charset=utf-8');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            $pdo=Database::pdo();$context=TenantCustomerRelation::tenderContext($pdo);
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace]=$context;
            $access=new TenantTenderPortalAccess($actor,$tenant);$access->require($pdo);
            $service=new TenderPortalService($access);
            $post=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
            if($post){
                \csrf_check();
                if(Auth::isViewAsActive()||Auth::isImpersonating())throw new \DomainException('Änderung im Ansichtswechsel gesperrt.');
                Auth::requirePermission(in_array($action,['credentials','tenderCredentials'],true)?'tenders.credentials.reveal':'tenders.edit');
                if(!in_array($action,['credentials','tenderCredentials'],true))$access->require($pdo,3);
                $signed=PermissionFormContext::verify((string)($_POST['context']??''),(string)($_POST['signature']??''),$_SESSION['tenant_permission_form_key']??'',$actor);
                if(($signed['tenant']??null)!==$tenant||($signed['workspace']??null)!==$workspace)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                if(($signed['type']??null)!=='tender_portal_'.$action||($signed['subject']??null)!==(int)($_POST['id']??0))throw new \DomainException('Falscher Formularbezug.');
                if(in_array($action,['credentials','tenderCredentials'],true)){
                    $pdo->beginTransaction();
                    try{
                        Auth::requirePermission('tenders.credentials.reveal');
                        if($action==='tenderCredentials'){
                            (new \App\Tenancy\TenantTenderWorkspace($pdo))->find($actor,$tenant,(int)$signed['subject'],true);
                            $s=$pdo->prepare('SELECT id,portal_password_encrypted AS password_encrypted FROM tenders WHERE id=? AND tenant_id=?');$s->execute([$signed['subject'],$tenant]);$row=$s->fetch(\PDO::FETCH_ASSOC);
                        }else{
                            $row=$service->find($pdo,(int)$signed['subject']);
                            if((int)$row['revision']!==($signed['revision']??null))throw new PermissionConflict('Portal wurde geändert. Bitte neu laden.');
                        }
                        $password=TenderCredentialService::portalPasswordDecrypt((string)($row['password_encrypted']??''),$pdo);
                        Audit::log('tender.portal.credentials.viewed',$actor,'tender_portal',(string)$row['id']);
                        $pdo->commit();return json_encode(['ok'=>true,'password'=>$password],JSON_THROW_ON_ERROR);
                    }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
                }
                // Bind revision to the signed form, not the editable hidden input.
                $_POST['revision']=$signed['revision']??0;
                try{
                $payload=$_POST;unset($payload['_csrf'],$payload['context'],$payload['signature']);
                $hash=hash_hmac('sha256',json_encode($payload,JSON_THROW_ON_ERROR),$_SESSION['tenant_permission_form_key']);
                $id=$access->writeOnce($pdo,(string)($signed['request']??''),$hash,$action,function()use($service,$pdo,$actor,$action,$signed):int{
                    if($action==='login'){$id=(int)$signed['subject'];$service->loggedIn($pdo,$id,(int)$signed['revision'],$actor);}
                    else $id=$service->save($pdo,$_POST,$actor);
                    Audit::log($action==='login'?'tender.portal.login.confirmed':'tender.portal.saved',$actor,'tender_portal',(string)$id);
                    return $id;
                });
                $this->redirect('/system/tenders/portals?'.http_build_query(['tenant'=>$tenant,'id'=>$id,$action==='login'?'login_saved':'saved'=>1]).'#portal-editor',303);
                }catch(\DomainException|\InvalidArgumentException|PermissionConflict $e){if($action!=='index')throw $e;$formError=$e->getMessage();http_response_code($e instanceof PermissionConflict?409:422);}
            }
            if(in_array($action,['login','credentials','tenderCredentials'],true))throw new \DomainException('POST erforderlich.');
            if($action==='customers')return json_encode(['items'=>$service->customers($pdo,is_string($_GET['q']??null)?mb_substr($_GET['q'],0,200):'')],JSON_THROW_ON_ERROR);
            $id=max(0,(int)($_GET['id']??0));$record=$id?$service->find($pdo,$id):[];$error=$formError??'';
            if(isset($formError))$record=array_intersect_key($_POST,array_flip(['id','revision','name','url','username','customer_id','responsible_user_id','login_interval_days','next_login_due','reminder_enabled','is_active']))+['is_active'=>0,'reminder_enabled'=>0];
            $record['has_password']=!empty($record['password_encrypted']);unset($record['password_encrypted']);
            $selected=(new CustomerLiveSearchService())->selected($pdo,(int)($record['customer_id']??0));
            $record['customer_name']=$selected['name']??'';$record['customer_subline']=$selected['subline']??'';
            $query=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,200):'';$dueOnly=!empty($_GET['due']);
            $listing=$service->listing($pdo,$query,$dueOnly,max(1,(int)($_GET['page']??1)));
            $canEdit=Auth::can('tenders.edit')&&!Auth::isViewAsActive()&&!Auth::isImpersonating();
            try{$access->require($pdo,3);}catch(\DomainException){$canEdit=false;}
            $canReveal=Auth::can('tenders.credentials.reveal')&&!Auth::isViewAsActive()&&!Auth::isImpersonating();
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
            $portalFields=static function(string $operation,array $row=[])use($actor,$tenant,$workspace):string{
                $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace,'type'=>'tender_portal_'.$operation,'subject'=>(int)($row['id']??0),'revision'=>(int)($row['revision']??0),'request'=>bin2hex(random_bytes(16))],$_SESSION['tenant_permission_form_key']);
                $html='';foreach($fields as $name=>$value)$html.='<input type="hidden" name="'.\e($name).'" value="'.\e($value).'">';return $html;
            };
            return $this->render('tenders/portals/index',compact('tenant','record','error','query','dueOnly','listing','canEdit','canReveal','portalFields')+['users'=>$service->users($pdo),'currentUserId'=>$actor]);
        }catch(\Throwable $e){
            $status=$e instanceof PermissionConflict?409:($e instanceof \DomainException||$e->getCode()===403?403:($e instanceof \InvalidArgumentException?422:0));
            if(!$status)throw $e;
            http_response_code($status);return $json?json_encode(['items'=>[],'error'=>$e->getMessage()],JSON_THROW_ON_ERROR):\e($e->getMessage());
        }
    }
}
