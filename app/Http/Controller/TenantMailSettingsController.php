<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Services\{TenantMailConfiguration as Config,TenantMailConfigurationAdministration as Administration,TenantMailTemplateStore,SettingsSnapshot,MailSignatureService,SystemMailTemplateService,OfferReminderDiagnosticService,TenantMailSettingsActions};
use App\Tenancy\{PermissionFormContext,PermissionConflict,TenantWorkspace,TenantM365Connection};
use DomainException;
use InvalidArgumentException;
use Throwable;

final class TenantMailSettingsController extends AbstractController
{
    public function index(): string
    {
        Auth::requireLogin();Auth::requirePermission('settings.mail');\App\Http\OfferModuleAccess::requireReady();header('Cache-Control: no-store');
        $pdo=Database::pdo();$actor=(int)Auth::user()['id'];$service=new Administration($pdo);
        $contexts=$service->contexts($actor);
        $tenant=filter_var($_GET['tenant']??null,FILTER_VALIDATE_INT);
        if($tenant===false){$current=TenantWorkspace::enabled()?(new TenantWorkspace($pdo))->state($actor,$_SESSION)['current']:null;$tenant=(int)($current['id']??Config::binding($pdo)['legacy_tenant_id']??0);}
        try{$panel=$service->load($actor,$tenant);}catch(DomainException $e){http_response_code(403);return \e($e->getMessage());}
        $target=array_values(array_filter($contexts,static fn($c)=>(int)$c['id']===$tenant))[0];
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));$secret=$_SESSION['tenant_permission_form_key'];
        $expected=$panel['revision'];$baseExpected=$panel['base_revision'];$profileExpected=$panel['profile_revision'];$error='';
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            \csrf_check();
            try{
                if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('Speichern im Ansichtswechsel gesperrt.');
                if(!is_string($_POST['context']??null)||!is_string($_POST['signature']??null))throw new PermissionConflict('Dieses Formular wurde vor der Mandantenumstellung geöffnet. Ihre Eingaben bleiben erhalten; bitte den aktuellen Stand in einem weiteren Tab vergleichen.');
                $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
                if(($c['type']??null)!=='mail_configuration'||($c['tenant']??null)!==$tenant||!is_int($c['expected']??null)||!is_int($c['base_expected']??null)||!is_string($c['profile_expected']??null))throw new DomainException('Falscher Mailformularbezug.');
                $expected=$c['expected'];$baseExpected=$c['base_expected'];$profileExpected=$c['profile_expected'];
                $action=$_POST['mail_settings_action']??'save_mail_settings';
                if(!in_array($action,['save_mail_settings','send_test_mail','test_smtp_connection'],true))throw new InvalidArgumentException('Unbekannte Mailaktion.');
                if($tenant===0&&$action!=='save_mail_settings')throw new DomainException('Grundwerte haben keinen Versandzugang.');
                $service->save($actor,$tenant,$expected,$baseExpected,$profileExpected,$_POST);
                $result=['saved'=>1];
                if($action==='send_test_mail')$result+=(new TenantMailSettingsActions($pdo))->test($actor,$tenant,$_POST,Auth::user()?:[]);
                if($action==='test_smtp_connection')$result+=(new TenantMailSettingsActions($pdo))->smtp($actor,$tenant);
                $this->redirect('/system/settings/mail?'.http_build_query(['tenant'=>$tenant]+$result),303);
            }catch(PermissionConflict|DomainException|InvalidArgumentException $e){
                http_response_code($e instanceof PermissionConflict?409:($e instanceof DomainException?403:422));$error=$e->getMessage();
                if(!isset($c)||($c['tenant']??null)!==$tenant){$expected=-1;$baseExpected=-1;$profileExpected='-1';}
                foreach($panel['values'] as $key=>&$value)if(is_string($_POST[$key]??null))$value=$_POST[$key];unset($value);
                foreach(Config::DEFAULTS as $key=>$default){
                    if(($tenant===0||($_POST['sources'][$key]??'own')==='own')&&(str_ends_with($key,'_enabled')||$key==='offer_mail_test_mode'))$panel['values'][$key]=isset($_POST[$key])?'1':'0';
                    if(($_POST['sources'][$key]??'own')==='base')unset($panel['own'][$key]);else $panel['own'][$key]=$panel['values'][$key];
                }
            }
        }
        $fields=PermissionFormContext::sign(['actor'=>$actor,'type'=>'mail_configuration','tenant'=>$tenant,'expected'=>$expected,'base_expected'=>$baseExpected,'profile_expected'=>$profileExpected],$secret);
        $query=http_build_query(['tenant'=>$tenant]+$fields);
        $oauthStartUrl='/system/settings/mail/oauth/start?'.$query;
        $oauthDisconnectUrl='/system/settings/mail/oauth/disconnect?'.$query;
        $reminderRunUrl='/system/settings/mail/run-sales-reminders?'.$query;
        $logoService=new \App\Services\TenantMailHeaderLogoService($pdo);
        if($logoService->ready())$mailHeaderLogoChoices=$logoService->choices($actor,$tenant);
        $settingsSnapshot=SettingsSnapshot::fromValues($panel['values']);
        $systemMailRedirectUri=$tenant>0?(new TenantM365Connection($pdo))->redirectUri($tenant):'';
        $prepare=function()use($pdo,$tenant){return [SystemMailTemplateService::html('Beispielmail aus WeConnect','<p>So werden allgemeine Systemmails künftig formatiert.</p>'),MailSignatureService::html(['tenant_id'=>$tenant],Auth::user()?:[])];};
        [$systemMailPreview,$signaturePreview]=$tenant>0?TenantMailTemplateStore::within($pdo,$tenant,$prepare):TenantMailSettingsActions::basePreview($panel['values']);
        $reminderDiagnostics=$tenant>0?TenantMailTemplateStore::within($pdo,$tenant,fn()=>OfferReminderDiagnosticService::rows($pdo,50,null,$tenant)):[];
        $recentTests=$tenant>0?(new TenantMailSettingsActions($pdo))->recent($actor,$tenant):[];
        $mailHealth=['problems'=>[],'transport'=>$panel['values']['offer_mail_transport'],'smtpHost'=>$panel['values']['offer_mail_smtp_host'],'smtpPort'=>$panel['values']['offer_mail_smtp_port'],'smtpEnc'=>$panel['values']['offer_mail_smtp_encryption']];
        $testReplyTo=$panel['values']['offer_mail_reply_to_mode']==='fixed'?$panel['values']['offer_mail_reply_to_email']:($panel['values']['offer_mail_reply_to_mode']==='user'?(string)(Auth::user()['email']??''):'');
        return $this->render('settings/mail',get_defined_vars());
    }
    private function actionContext(): array
    {
        Auth::requireLogin();Auth::requirePermission('settings.mail');\App\Http\OfferModuleAccess::requireReady();
        if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('Aktionen im Ansichtswechsel gesperrt.');
        $actor=(int)Auth::user()['id'];$secret=(string)($_SESSION['tenant_permission_form_key']??'');
        if(!is_string($_GET['context']??null)||!is_string($_GET['signature']??null)||$secret==='')throw new PermissionConflict('Bitte die Maileinstellungen neu öffnen.');
        $c=PermissionFormContext::verify($_GET['context'],$_GET['signature'],$secret,$actor);
        if(($c['type']??null)!=='mail_configuration'||!is_int($c['tenant']??null)||$c['tenant']<1||filter_var($_GET['tenant']??null,FILTER_VALIDATE_INT)!==$c['tenant'])throw new DomainException('Falscher Mailaktionsbezug.');
        $panel=(new Administration(Database::pdo()))->load($actor,$c['tenant']);
        if($panel['revision']!==($c['expected']??null)||$panel['base_revision']!==($c['base_expected']??null)||$panel['profile_revision']!==($c['profile_expected']??null))throw new PermissionConflict('Einstellungen inzwischen geändert. Bitte neu laden.');
        return [$actor,$c['tenant'],$panel];
    }
    public function oauthStart(): never
    {
        $tenant=0;
        try{
            [$actor,$tenant,$panel]=$this->actionContext();
            (new \App\Tenancy\TenantOperationSettings(Database::pdo()))->authorize($actor,$tenant,'mail',true);
            $state=bin2hex(random_bytes(24));
            $_SESSION['tenant_m365_oauth'][$state]=['actor'=>$actor,'tenant'=>$tenant,'expected'=>$panel['profile_revision'],'expires'=>time()+600,'return_mail_settings'=>true];
            $this->redirect((new TenantM365Connection(Database::pdo()))->authorizationUrl($tenant,$state));
        }catch(Throwable $e){$this->redirect('/system/settings/mail?'.http_build_query(['tenant'=>$tenant,'oauth_error'=>$e->getMessage()]));}
    }
    public function oauthDisconnect(): never
    {
        $tenant=0;
        try{
            [$actor,$tenant,$panel]=$this->actionContext();
            (new TenantM365Connection(Database::pdo()))->disconnect($tenant,$actor,$panel['profile_revision']);
            $result=['oauth_disconnected'=>1];
        }catch(Throwable $e){$result=['oauth_error'=>$e->getMessage()];}
        $this->redirect('/system/settings/mail?'.http_build_query(['tenant'=>$tenant]+$result));
    }
    public function runSalesReminders(): never
    {
        $tenant=0;
        try{
            Auth::requirePermission('offers.mail');
            [$actor,$tenant,$panel]=$this->actionContext();
            $result=TenantMailTemplateStore::within(Database::pdo(),$tenant,fn()=>\App\Services\OfferReminderProcessor::process(Database::pdo(),50,server:$_SERVER,tenant:$tenant));
            $query=['saved'=>1];foreach(['customer','sales'] as $kind)foreach(['checked','sent','failed'] as $key)$query[$kind.'_reminders_'.$key]=(int)$result[$kind][$key];
        }catch(Throwable $e){$query=['test_failed'=>$e->getMessage()];}
        $this->redirect('/system/settings/mail?'.http_build_query(['tenant'=>$tenant]+$query));
    }

}
