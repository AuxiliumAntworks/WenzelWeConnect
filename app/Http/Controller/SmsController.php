<?php
declare(strict_types=1);
namespace App\Http\Controller;
use App\Auth\Auth;
use App\Core\Database;
use App\Services\{SmsAccess,SmsAdministration,SmsContacts,SmsService};
use App\Tenancy\{TenantWorkspace,PermissionFormContext,PermissionConflict};
use DomainException;
use InvalidArgumentException;

final class SmsController extends AbstractController
{
    private function start():array
    {
        Auth::requireLogin();header('Cache-Control: no-store');
        if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('SMS ist im Ansichtswechsel gesperrt.');
        $pdo=Database::pdo();if(!SmsAccess::ready($pdo))throw new DomainException('Das SMS-Tool ist noch nicht eingerichtet.');
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        return [$pdo,(int)(Auth::user()['id']??0),$_SESSION['tenant_permission_form_key']];
    }
    private function workspace(\PDO $pdo,int $actor):array
    {
        $workspace=(new TenantWorkspace($pdo))->state($actor,$_SESSION);
        $tenant=(int)($workspace['current']['id']??0);
        if(!$tenant)throw new DomainException('Bitte zuerst einen freigegebenen Arbeitsmandanten wählen.');
        if(isset($_GET['tenant'])&&self::id($_GET['tenant'])!==$tenant)throw new PermissionConflict('Bitte zum passenden Arbeitsmandanten wechseln und neu laden.');
        return [$tenant,$workspace['revision']];
    }
    private static function id(mixed $value):int
    {
        $v=filter_var($value,FILTER_VALIDATE_INT);if($v===false||$v<0)throw new InvalidArgumentException('Ungültiger Datensatzbezug.');return $v;
    }
    private function verify(string $type,int $actor,string $key,string $prefix=''):array
    {
        foreach(['context','signature'] as $field)if(!is_string($_POST[$prefix.$field]??null))throw new InvalidArgumentException('Unvollständiges Formular.');
        $f=PermissionFormContext::verify($_POST[$prefix.'context'],$_POST[$prefix.'signature'],$key,$actor);
        if(($f['type']??null)!==$type)throw new DomainException('Falscher Formularbezug.');return $f;
    }
    private function error(\Throwable $e):string
    {
        http_response_code($e instanceof PermissionConflict?409:($e instanceof InvalidArgumentException?422:403));
        return \e($e->getMessage());
    }
    public function index():string
    {
        try{
            [$pdo,$actor,$key]=$this->start();[$tenant,$workspace]=$this->workspace($pdo,$actor);
            $access=new SmsAccess($pdo);$rights=$access->rights($actor,$tenant);
            if(!$rights['send']&&!$rights['others']&&!$access->hasOwnMessages($actor,$tenant))throw new DomainException('Keine SMS-Berechtigung.');
            $admin=new SmsAdministration($pdo);$settings=$admin->settings($tenant);unset($settings['token_cipher']);
            $service=new SmsService($pdo);$error='';$body='';$selected=null;$company=null;
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();$f=$this->verify('sms_send',$actor,$key);$c=$this->verify('sms_contact',$actor,$key,'recipient_');
                if(($f['tenant']??null)!==$tenant||($c['tenant']??null)!==$tenant||($f['workspace']??null)!==$workspace||($c['workspace']??null)!==$workspace)throw new PermissionConflict('Arbeitsmandant wurde gewechselt. Bitte neu laden.');
                if(!is_string($_POST['body']??null))throw new InvalidArgumentException('Ungültiger SMS-Text.');$body=$_POST['body'];
                try{
                    $id=$service->send($actor,$tenant,$f,$c,$body);
                    $this->redirect('/system/tools/sms?tenant='.$tenant.'&sent='.$id,303);
                }catch(DomainException|InvalidArgumentException|PermissionConflict $e){
                    $error=$e->getMessage();http_response_code($e instanceof PermissionConflict?409:422);
                    $selected=(new SmsContacts($pdo))->search($actor,$tenant,$c['customer'],'',$c['id'])[0]??null;
                    if($selected){$selected['fields']=PermissionFormContext::sign(['actor'=>$actor,'type'=>'sms_contact','tenant'=>$tenant,'workspace'=>$workspace,'customer'=>$selected['customer_id'],'id'=>$selected['id'],'identity'=>$selected['identity']],$key);$company=['id'=>$selected['customer_id'],'name'=>$selected['company']];}
                }
            }
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace,'type'=>'sms_send','revision'=>(int)$settings['revision'],'request'=>bin2hex(random_bytes(16))],$key);
            $rows=$service->history($actor,$tenant,self::id($_GET['before']??0));$more=count($rows)>30;$rows=array_slice($rows,0,30);
            return $this->render('sms/index',compact('tenant','workspace','rights','settings','fields','rows','more','error','body','selected','company'));
        }catch(DomainException|InvalidArgumentException|PermissionConflict $e){return $this->error($e);}
    }
    public function search():string
    {
        header('Content-Type: application/json; charset=utf-8');
        try{
            [$pdo,$actor,$key]=$this->start();[$tenant,$workspace]=$this->workspace($pdo,$actor);
            if(!is_string($_GET['q']??null))throw new InvalidArgumentException('Ungültige Suche.');
            $contacts=new SmsContacts($pdo);
            if(($_GET['kind']??'')==='company')$items=$contacts->companies($actor,$tenant,$_GET['q']);
            else{
                $items=$contacts->search($actor,$tenant,self::id($_GET['customer']??0),$_GET['q']);
                foreach($items as &$r)$r['fields']=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'workspace'=>$workspace,'type'=>'sms_contact','customer'=>$r['customer_id'],'id'=>$r['id'],'identity'=>$r['identity']],$key);
            }
            return json_encode(['items'=>$items],JSON_THROW_ON_ERROR);
        }catch(DomainException|InvalidArgumentException|PermissionConflict $e){$this->error($e);return json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR);}
    }
    public function settings():string
    {
        try{
            [$pdo,$actor,$key]=$this->start();$access=new SmsAccess($pdo);$contexts=$access->adminTenants($actor,'settings.manage');
            $tenant=self::id($_GET['tenant']??($contexts[0]['id']??0));$admin=new SmsAdministration($pdo);
            $values=$admin->publicSettings($actor,$tenant);$error='';
            if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
                \csrf_check();$f=$this->verify('sms_settings',$actor,$key);
                if(($f['tenant']??null)!==$tenant)throw new DomainException('Falscher Mandantenbezug.');
                foreach($_POST as $v)if(!is_string($v))throw new InvalidArgumentException('Ungültiges Formular.');
                try{$admin->saveSettings($actor,$tenant,$f['revision'],$_POST);$this->redirect('/system/settings/sms?tenant='.$tenant.'&saved=1',303);}
                catch(InvalidArgumentException|PermissionConflict $e){$error=$e->getMessage();http_response_code($e instanceof PermissionConflict?409:422);$values=array_replace($values,array_intersect_key($_POST,SmsAdministration::DEFAULTS));}
            }
            $fields=PermissionFormContext::sign(['actor'=>$actor,'tenant'=>$tenant,'type'=>'sms_settings','revision'=>(int)$values['revision']],$key);
            return $this->render('sms/settings',compact('tenant','contexts','values','fields','error'));
        }catch(DomainException|InvalidArgumentException|PermissionConflict $e){return $this->error($e);}
    }
    public function userPermissions():string
    {
        try{
            [$pdo,$actor,$key]=$this->start();\csrf_check();$f=$this->verify('sms_user',$actor,$key);
            foreach(['can_send','view_others'] as $field)if(isset($_POST[$field])&&$_POST[$field]!=='1')throw new InvalidArgumentException('Ungültige Berechtigung.');
            (new SmsAdministration($pdo))->saveUser($actor,$f['tenant'],$f['user'],$f['revision'],isset($_POST['can_send']),isset($_POST['view_others']));
            $this->redirect('/system/users/edit/?id='.$f['user'].'&sms_saved=1#sms-permissions',303);
        }catch(DomainException|InvalidArgumentException|PermissionConflict $e){return $this->error($e);}
    }
}
