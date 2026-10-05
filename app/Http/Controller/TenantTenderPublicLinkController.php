<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{TenantTenderMode,PermissionConflict,PermissionFormContext,TenantCustomerRelation,TenantTenderApproval,TenantTenderDocuments,TenantTenderPublicLink,TenantTenderWorkspace};

final class TenantTenderPublicLinkController extends AbstractController
{
    public function index(bool $embedded = false, int $guideStep = 6): string
    {
        if($embedded&&($_SERVER['REQUEST_METHOD']??'GET')!=='GET')throw new \LogicException('Workflow fragments are read-only.');
        if(!TenantTenderMode::enabled()){http_response_code(404);return '';}
        header('Cache-Control: no-store');
        try{
            Auth::requireLogin();Auth::requirePermission('tenders.view');
            ['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$revision]=TenantCustomerRelation::tenderContext(Database::pdo());
            $id=filter_var($_GET['id']??null,FILTER_VALIDATE_INT);if(!$id||$id<1)throw new \InvalidArgumentException('Ungültige Ausschreibung.');
            $pdo=Database::pdo();$root=dirname(__DIR__,3);$service=new TenantTenderPublicLink($pdo,$root);$approval=new TenantTenderApproval($pdo,$root);
            $row=(new TenantTenderDocuments($pdo,$root))->authorize($actor,$tenant,$id);$round=$approval->current($actor,$tenant,$id);
            $originalsAvailable=(new \App\Tenancy\TenantTenderRequests($pdo))->originalsAvailable($actor,(new TenantTenderDocuments($pdo,$root))->listing($actor,$tenant,$id));
            $canAct=!Auth::isViewAsActive()&&!Auth::isImpersonating()&&Auth::can('tenders.edit');$canWrite=false;if($canAct)try{(new TenantTenderWorkspace($pdo))->requireWrite($actor,$tenant);$canWrite=true;}catch(\DomainException){}
            $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new \InvalidArgumentException('Ungültiges Formular.');
                $signed=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($signed['type']??null)!=='tender_public_link'||($signed['tenant']??null)!==$tenant||($signed['subject']??null)!==$id||($signed['workspace']??null)!==$revision||!is_string($signed['request']??null))throw new \DomainException('Falscher Formularbezug.');
                if(!$canWrite)throw new \DomainException('Kein Schreibrecht für diese Ausschreibung.');
                if(($signed['operation']??null)==='create'&&is_int($signed['round']??null)&&is_string($signed['expected']??null)){
                    (new \App\Tenancy\TenantTenderRequests($pdo))->requireOriginalDocuments($actor,$tenant,$id);
                    $contact=filter_var($_POST['recipient_contact_id']??null,FILTER_VALIDATE_INT);$days=filter_var($_POST['valid_days']??null,FILTER_VALIDATE_INT);
                    if(!$contact||$contact<1||!$days)throw new \InvalidArgumentException('Empfänger und Laufzeit prüfen.');
                    $created=$service->create($actor,$tenant,$id,$signed['round'],$signed['expected'],$signed['request'],$contact,$days);
                    if($created['token']!==null)$_SESSION['tenant_tender_public_link_once']=['actor'=>$actor,'tenant'=>$tenant,'tender'=>$id,'link'=>$created['id'],'token'=>$created['token']];
                    $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/public-links?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'result'=>'created']),$_GET),303);
                }
                if(($signed['operation']??null)==='revoke'&&is_int($signed['link']??null)&&is_string($_POST['revoke_reason']??null)){
                    $service->revoke($actor,$tenant,$id,$signed['link'],$_POST['revoke_reason'],$signed['request']);
                    $this->redirect(\App\Views\TenderGuide::returnUrl('/system/tenders/public-links?'.http_build_query(['tenant'=>$tenant,'id'=>$id,'result'=>'revoked']),$_GET),303);
                }
                throw new \DomainException('Ungültige Aktion.');
            }
            $createdUrl=null;$once=$_SESSION['tenant_tender_public_link_once']??null;unset($_SESSION['tenant_tender_public_link_once']);
            if(is_array($once)&&($once['actor']??null)===$actor&&($once['tenant']??null)===$tenant&&($once['tender']??null)===$id&&is_int($once['link']??null)&&is_string($once['token']??null))$createdUrl=$service->url($tenant,$once['link'],$once['token']);
            $links=$service->listing($actor,$tenant,$id);$recipients=[];$forms=[];
            $submissionRound=$approval->submissionRound($actor,$tenant,$id);
            if($submissionRound===null&&$round&&in_array($round['status'],['approved','prepared'],true))$submissionRound=(int)$round['id'];
            if($canWrite&&$submissionRound!==null&&$service->allowed($actor,$tenant,$id)){
                if($originalsAvailable&&!$embedded){
                $recipients=$service->recipients($actor,$tenant,$id);
                $forms['create']=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'tender_public_link','operation'=>'create','round'=>$submissionRound,'workspace'=>$revision,'expected'=>$approval->version($actor,$tenant,$id),'request'=>bin2hex(random_bytes(16))],$secret);
                }
                foreach($links as $link)if($link['revoked_at']===null)$forms['revoke'][(int)$link['id']]=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'subject'=>$id,'type'=>'tender_public_link','operation'=>'revoke','link'=>(int)$link['id'],'workspace'=>$revision,'request'=>bin2hex(random_bytes(16))],$secret);
            }
            return $this->render('tenancy/tender-public-links',compact('originalsAvailable','embedded','guideStep','tenant','id','row','round','recipients','forms','links','createdUrl'));
        }catch(\Throwable $error){$status=$error instanceof PermissionConflict?409:($error instanceof \DomainException?403:($error instanceof \InvalidArgumentException?422:($error->getCode()===403?403:0)));if(!$status)throw $error;http_response_code($status);return \e($error->getMessage());}
    }

    public function page(): string
    {
        $this->publicHeaders();
        $portal=\App\Services\CustomerPortalPresentationService::forHost(Database::pdo(),(string)($_SERVER['HTTP_HOST']??''));
        $link=filter_var($_GET['link']??null,FILTER_VALIDATE_INT);
        if(!TenantTenderMode::enabled()||!$link||$link<1){http_response_code(404);return $this->render('tenancy/tender-public-package',['linkId'=>null,'portal'=>$portal]);}
        return $this->render('tenancy/tender-public-package',['linkId'=>$link,'portal'=>$portal]);
    }

    public function access(): string
    {
        $this->publicHeaders();header('Content-Type: application/json; charset=utf-8');
        $link=filter_var($_POST['link']??null,FILTER_VALIDATE_INT);$token=is_string($_POST['token']??null)?$_POST['token']:'';
        try{
            if(!TenantTenderMode::enabled()||!$link||$link<1)throw new \DomainException('Kundenlink nicht verfügbar.');
            $service=new TenantTenderPublicLink(Database::pdo(),dirname(__DIR__,3));
            $host=(string)($_SERVER['HTTP_HOST']??'');$remote=(string)($_SERVER['REMOTE_ADDR']??'');$agent=(string)($_SERVER['HTTP_USER_AGENT']??'');
            if(isset($_POST['token'])&&!is_string($_POST['token']))throw new \DomainException('Ungültiger Kundenlink.');
            if($token!==''){
                $package=$service->publicAccess($link,$token,'page',$host,$remote,$agent);
                $_SESSION['tenant_tender_public_grants'][(string)$link]=['token_hash'=>hash('sha256',$token),'until'=>time()+1800];
            }else{
                $hash=\App\Services\TenderPublicLinkSession::hash($_SESSION,$link,time());
                $package=$service->publicPageGrantAccess($link,$hash,$host,$remote,$agent);
            }
            return (string)json_encode(['ok'=>true,'template'=>(new \App\Services\TenderPackageTemplateService(Database::pdo()))->forPackage($package),'title'=>$package['title'],'tenant_name'=>$package['tenant_name'],'expires_label'=>(new \DateTimeImmutable($package['expires_at'],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Vienna'))->format('d.m.Y H:i'),'package_sha256'=>$package['package_sha256'],'download_url'=>'/portal/tender/download?'.http_build_query(['link'=>$link])],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }catch(\Throwable){if($link&&$link>0)unset($_SESSION['tenant_tender_public_grants'][(string)$link]);http_response_code(404);return (string)json_encode(['ok'=>false,'message'=>'Der Kundenlink ist ungültig, abgelaufen oder wurde widerrufen.'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
    }

    public function download(): string
    {
        $this->publicHeaders();
        try{
            $link=filter_var($_GET['link']??null,FILTER_VALIDATE_INT);
            if(!TenantTenderMode::enabled()||!$link||$link<1)throw new \DomainException('Kundenlink nicht verfügbar.');
            $hash=\App\Services\TenderPublicLinkSession::hash($_SESSION,$link,time());
            $package=(new TenantTenderPublicLink(Database::pdo(),dirname(__DIR__,3)))->publicGrantAccess($link,$hash,(string)($_SERVER['HTTP_HOST']??''),(string)($_SERVER['REMOTE_ADDR']??''),(string)($_SERVER['HTTP_USER_AGENT']??''));
            header('Content-Type: application/zip');header('X-Content-Type-Options: nosniff');header('Content-Length: '.strlen($package['bytes']));
            header('Content-Disposition: attachment; filename="'.rawurlencode($package['file_name']).'"; filename*=UTF-8\'\''.rawurlencode($package['file_name']));return $package['bytes'];
        }catch(\Throwable){
            if($link&&$link>0)unset($_SESSION['tenant_tender_public_grants'][(string)$link]);
            http_response_code(404);
            $portal=\App\Services\CustomerPortalPresentationService::forHost(Database::pdo(),(string)($_SERVER['HTTP_HOST']??''));
            return $this->render('tenancy/tender-public-package',['linkId'=>null,'portal'=>$portal]);
        }
    }

    private function publicHeaders(): void
    {
        header('Cache-Control: private, no-store, max-age=0');header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
    }
}
