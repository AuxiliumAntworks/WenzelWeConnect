<?php
declare(strict_types=1);
namespace App\Http\Controller;

use App\Auth\Auth;
use App\Core\Database;
use App\Tenancy\{PermissionFormContext,TenantM365Connection,TenantOperationSettings};
use DomainException;
use InvalidArgumentException;
use Throwable;

final class TenantM365ConnectionController extends AbstractController
{
    private bool $mailSettingsReturn=false;
    public function start(): never
    {
        $tenant=0;$state='';try{
            $tenant=$this->tenant();$actor=$this->guard($tenant,true);$panel=(new TenantOperationSettings(Database::pdo()))->load($actor,$tenant,'mail');$state=bin2hex(random_bytes(24));
            $_SESSION['tenant_m365_oauth']??=[];$_SESSION['tenant_m365_oauth'][$state]=['actor'=>$actor,'tenant'=>$tenant,'expected'=>$panel['version'],'expires'=>time()+600];
            while(count($_SESSION['tenant_m365_oauth'])>5)array_shift($_SESSION['tenant_m365_oauth']);
            $this->redirect((new TenantM365Connection(Database::pdo()))->authorizationUrl($tenant,$state));
        }catch(Throwable $e){if($state!=='')unset($_SESSION['tenant_m365_oauth'][$state]);$this->redirect($this->returnUrl($tenant,['oauth_error'=>$e->getMessage()]));}
    }

    public function callback(): never
    {
        Auth::requireLogin();header('Cache-Control: no-store');$state=(string)($_GET['state']??'');$oauth=preg_match('/^[a-f0-9]{48}$/D',$state)&&is_array($_SESSION['tenant_m365_oauth'][$state]??null)?$_SESSION['tenant_m365_oauth'][$state]:null;if($state!=='')unset($_SESSION['tenant_m365_oauth'][$state]);
        $tenant=(int)($oauth['tenant']??0);
        $this->mailSettingsReturn=(bool)($oauth['return_mail_settings']??false);
        try{
            if($state===''||!$oauth||($oauth['expires']??0)<time()||($oauth['actor']??0)!==(int)Auth::user()['id'])throw new DomainException('OAuth-State ist ungültig oder abgelaufen. Bitte Verbindung erneut starten.');
            $actor=$this->guard($tenant,true);if(!empty($_GET['error']))throw new DomainException((string)($_GET['error_description']??$_GET['error']));
            $code=(string)($_GET['code']??'');if($code==='')throw new InvalidArgumentException('Microsoft hat keinen Autorisierungscode geliefert.');
            if(!is_string($oauth['expected']??null))throw new DomainException('OAuth-State besitzt keinen Einstellungsstand. Bitte Verbindung erneut starten.');
            (new TenantM365Connection(Database::pdo()))->complete($tenant,$code,$actor,$oauth['expected']);$this->redirect($this->returnUrl($tenant,['oauth_connected'=>1]));
        }catch(Throwable $e){$this->redirect($this->returnUrl($tenant,['oauth_error'=>$e->getMessage()]));}
    }

    public function disconnect(): never
    {
        $tenant=0;try{
            Auth::requireLogin();header('Cache-Control: no-store');\csrf_check();$tenant=$this->tenant();$actor=$this->guard($tenant,true);
            $secret=(string)($_SESSION['tenant_permission_form_key']??'');if($secret==='')throw new DomainException('Formularsitzung ist abgelaufen.');
            foreach(['context','signature'] as $key)if(!is_string($_POST[$key]??null))throw new InvalidArgumentException('Ungültiges Formular.');
            $c=PermissionFormContext::verify($_POST['context'],$_POST['signature'],$secret,$actor);
            if(($c['type']??null)!=='tenant_operation'||($c['scope']??null)!=='mail'||($c['tenant']??null)!==$tenant)throw new DomainException('Falscher Formularbezug.');
            $panel=(new TenantOperationSettings(Database::pdo()))->load($actor,$tenant,'mail');if(!is_string($c['expected']??null)||!hash_equals($panel['version'],$c['expected']))throw new DomainException('Die Einstellungen wurden inzwischen geändert. Bitte neu laden.');
            (new TenantM365Connection(Database::pdo()))->disconnect($tenant,$actor,$panel['version']);$this->redirect($this->returnUrl($tenant,['oauth_disconnected'=>1]),303);
        }catch(Throwable $e){$this->redirect($this->returnUrl($tenant,['oauth_error'=>$e->getMessage()]));}
    }

    private function tenant(): int
    {
        $value=filter_var($_GET['tenant']??$_POST['tenant']??0,FILTER_VALIDATE_INT);if($value===false||$value<1)throw new InvalidArgumentException('Ungültiger Mandantenbezug.');return $value;
    }

    private function guard(int $tenant,bool $write): int
    {
        if(!TenantOperationSettingsController::enabled()&&!\App\Services\TenantMailConfiguration::active(Database::pdo()))throw new DomainException('Mandanteneinstellungen sind nicht freigeschaltet.');
        Auth::requireLogin();if(Auth::isViewAsActive()||Auth::isImpersonating())throw new DomainException('Mandanteneinstellungen sind im Ansichtswechsel gesperrt.');
        $actor=(int)Auth::user()['id'];(new TenantOperationSettings(Database::pdo()))->authorize($actor,$tenant,'mail',$write);return $actor;
    }

    private function returnUrl(int $tenant,array $query=[]): string
    {
        if($this->mailSettingsReturn)return '/system/settings/mail?'.http_build_query(['tenant'=>$tenant]+$query);
        return '/system/settings/tenant-operations?'.http_build_query(['tenant'=>$tenant,'area'=>'mail']+$query);
    }
}
