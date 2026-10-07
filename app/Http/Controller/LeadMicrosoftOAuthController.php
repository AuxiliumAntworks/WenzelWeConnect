<?php
declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadMicrosoftOAuthController
{
    public function connect(): void
    {
    require_login();$mode=(string)($_GET['mode']??'calendar');if($mode==='mail')$mode='personal_mail';if(!in_array($mode,['calendar','additional_calendar','shared_calendar','profile','contacts','personal_mail','shared_mail','renew'],true))$mode='calendar';
    $clientId=\App\Services\M365UserOAuthConfig::clientId();if($clientId==='')redirect(($mode==='profile'?'/system/profile?m365_error=':'/system/system/oauth-login?calendar_error=').urlencode('Microsoft Client ID fehlt.'));
    $isMailMode=in_array($mode,['personal_mail','shared_mail','renew','additional_calendar','shared_calendar'],true);$defaultReturn=$mode==='profile'?'/system/profile?m365_connected=1':($isMailMode?'/system/leads/mail-accounts?connected=1':'/system/system/oauth-login?calendar_connected=1');$return=(string)($_GET['return']??$defaultReturn);if(!str_starts_with($return,'/system/')&&$return!=='/mail'&&!str_starts_with($return,'/mail?'))$return='/system/leads/mail-accounts';
    $requestedScope=\App\Services\M365ScopeService::forMode($mode);$renewConnectionId=0;$renewExpectedMicrosoftId='';$renewExpectedEmail='';$renewSyncCalendar=false;$forceConsent=false;
    if($mode==='contacts'){
        $pdo=Database::pdo();$connection=\App\Services\M365ProfileService::connection($pdo,(int)current_user_id(),(int)($_GET['connection_id']??0));
        if($connection){
            $profile=\App\Services\M365ConnectionService::reconnectProfile($pdo,(int)current_user_id(),(int)$connection['id']);
            $requestedScope=\App\Services\M365ScopeService::join([(string)$profile['scope'],'Contacts.ReadWrite']);
            $renewConnectionId=(int)$connection['id'];$renewExpectedMicrosoftId=(string)($connection['microsoft_user_id']??'');$renewExpectedEmail=mb_strtolower(trim((string)($connection['microsoft_email']??'')),'UTF-8');$renewSyncCalendar=!empty($profile['sync_calendar']);
        }
    }
    if(in_array($mode,['renew','shared_calendar'],true)){
        $pdo=Database::pdo();$renewConnectionId=(int)($_GET['connection_id']??0);$profile=\App\Services\M365ConnectionService::reconnectProfile($pdo,(int)current_user_id(),$renewConnectionId);$requestedScope=(string)$profile['scope'];$renewSyncCalendar=!empty($profile['sync_calendar']);$renewExpectedMicrosoftId=(string)($profile['connection']['microsoft_user_id']??'');$renewExpectedEmail=mb_strtolower(trim((string)($profile['connection']['microsoft_email']??'')),'UTF-8');$grantedScopes=(string)($profile['connection']['granted_scopes']??'');$forceConsent=!\App\Services\M365ScopeService::has($grantedScopes,'Mail.ReadWrite')||(!empty($profile['uses_shared'])&&!\App\Services\M365ScopeService::has($grantedScopes,'Mail.ReadWrite.Shared'));
    }
    if($mode==='shared_calendar'){$requestedScope=\App\Services\M365ScopeService::join([$requestedScope,'Calendars.ReadWrite Calendars.ReadWrite.Shared']);$renewSyncCalendar=false;$forceConsent=true;}
    $state=bin2hex(random_bytes(24));$_SESSION['lead_m365_oauth']=['state'=>$state,'mode'=>$mode,'return'=>$return,'scope'=>$requestedScope,'connection_id'=>$renewConnectionId,'expected_microsoft_user_id'=>$renewExpectedMicrosoftId,'expected_email'=>$renewExpectedEmail,'sync_calendar'=>$renewSyncCalendar];$_SESSION['lead_m365_state']=$state;
    $params=['client_id'=>$clientId,'response_type'=>'code','redirect_uri'=>\App\Services\M365UserOAuthConfig::redirectUri($_SERVER),'response_mode'=>'query','scope'=>$requestedScope,'state'=>$state,'prompt'=>$forceConsent?'consent':'select_account'];
    $loginHint=trim((string)($_GET['login_hint']??''));if(filter_var($loginHint,FILTER_VALIDATE_EMAIL))$params['login_hint']=$loginHint;
    redirect('https://login.microsoftonline.com/'.\App\Services\M365UserOAuthConfig::tenant().'/oauth2/v2.0/authorize?'.http_build_query($params));
    }

    public function callback(): void
    {
    require_login();$pdo=Database::pdo();
    try{$oauth=is_array($_SESSION['lead_m365_oauth']??null)?$_SESSION['lead_m365_oauth']:[];$state=(string)($_GET['state']??'');$expected=(string)($oauth['state']??$_SESSION['lead_m365_state']??'');if($state===''||$expected===''||!hash_equals($expected,$state))throw new RuntimeException('OAuth-State ist ungültig.');unset($_SESSION['lead_m365_oauth'],$_SESSION['lead_m365_state']);if(!empty($_GET['error']))throw new RuntimeException((string)($_GET['error_description']??$_GET['error']));$code=(string)($_GET['code']??'');if($code==='')throw new RuntimeException('Microsoft hat keinen Autorisierungscode geliefert.');$requestedScope=(string)($oauth['scope']??\App\Services\M365ScopeService::forMode((string)($oauth['mode']??'calendar')));$token=\App\Services\GraphClient::postForm('https://login.microsoftonline.com/'.\App\Services\M365UserOAuthConfig::tenant().'/oauth2/v2.0/token',['client_id'=>\App\Services\M365UserOAuthConfig::clientId(),'client_secret'=>\App\Services\M365UserOAuthConfig::clientSecret(),'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>\App\Services\M365UserOAuthConfig::redirectUri($_SERVER),'scope'=>$requestedScope]);$access=(string)($token['access_token']??'');if($access==='')throw new RuntimeException('Microsoft hat kein Access Token geliefert.');$me=\App\Services\GraphClient::request('GET','https://graph.microsoft.com/v1.0/me?$select=id,mail,userPrincipalName,displayName',$access);$mode=(string)($oauth['mode']??'calendar');
        if(in_array($mode,['renew','shared_calendar'],true)||$mode==='contacts'){
            \App\Services\M365ConnectionService::assertRenewedIdentity($oauth, $me);
        }
        $mailConnectionId=$mode==='profile'?\App\Services\M365ProfileService::saveConnection($pdo,(int)current_user_id(),$token,$me):\App\Services\M365ConnectionService::save($pdo,(int)current_user_id(),$token,$me,false);$syncCalendar=$mode==='calendar'||((in_array($mode,['renew','shared_calendar'],true)||$mode==='contacts')&&!empty($oauth['sync_calendar']));if($syncCalendar){\App\Services\M365ConnectionService::setDefaultCalendar($pdo, (int)current_user_id(), $mailConnectionId);\App\Services\M365LegacyCalendarConnectionService::save($pdo,current_user_id(),$token,$me);\App\Services\LeadCalendarProvisionService::ids(\current_user_id(), $pdo,current_user_id(),true);}Audit::log('lead.outlook.connected',current_user_id(),'user',(string)current_user_id(),['email'=>$me['mail']??$me['userPrincipalName']??'','mode'=>$mode,'mail_connection_id'=>$mailConnectionId,'requested_scope'=>$requestedScope]);$return=(string)($oauth['return']??($mode==='profile'?'/system/profile?m365_connected=1':(in_array($mode,['personal_mail','shared_mail','renew','additional_calendar','shared_calendar'],true)?'/system/leads/mail-accounts?connected=1':'/system/system/oauth-login?calendar_connected=1')));redirect($return);
    }catch(Throwable $e){
        $failedMode=(string)($oauth['mode']??'calendar');
        if($failedMode==='contacts'){
            $return=(string)($oauth['return']??'');
            if(str_starts_with($return,'/system/'))redirect($return.(str_contains($return,'?')?'&':'?').'address_book_error=oauth');
        }
        $target=$failedMode==='calendar'?'/system/system/oauth-login?calendar_error=':($failedMode==='profile'?'/system/profile?m365_error=':'/system/leads/mail-accounts?error=');
        redirect($target.urlencode($e->getMessage()));
    }
    }

    public function disconnect(): void
    {
    require_login();csrf_check();$pdo=Database::pdo();\App\Services\M365LegacyCalendarConnectionService::disconnect($pdo, (int)current_user_id());redirect('/system/system/oauth-login?calendar_disconnected=1');
    }
}
