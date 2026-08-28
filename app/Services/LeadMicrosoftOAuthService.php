<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Database;
use RuntimeException;
use Throwable;

final class LeadMicrosoftOAuthService
{
    public function connect(): void
    {
    require_login();$mode=(string)($_GET['mode']??'calendar');if($mode==='mail')$mode='personal_mail';if(!in_array($mode,['calendar','profile','contacts','personal_mail','shared_mail','renew'],true))$mode='calendar';
    $clientId=wenzel_lead_m365_client_id();if($clientId==='')redirect(($mode==='profile'?'/admin/profile?m365_error=':'/admin/system/oauth-login?calendar_error=').urlencode('Microsoft Client ID fehlt.'));
    $isMailMode=in_array($mode,['personal_mail','shared_mail','renew'],true);$defaultReturn=$mode==='profile'?'/admin/profile?m365_connected=1':($isMailMode?'/admin/leads/mail-accounts?connected=1':'/admin/system/oauth-login?calendar_connected=1');$return=(string)($_GET['return']??$defaultReturn);if(!str_starts_with($return,'/admin/')&&$return!=='/mail'&&!str_starts_with($return,'/mail?'))$return='/admin/leads/mail-accounts';
    $requestedScope=wenzel_lead_m365_scope_for_mode($mode);$renewConnectionId=0;$renewExpectedMicrosoftId='';$renewExpectedEmail='';$renewSyncCalendar=false;$forceConsent=false;
    if($mode==='contacts'){
        $pdo=Database::pdo();$connection=wenzel_m365_profile_connection($pdo,(int)current_user_id(),(int)($_GET['connection_id']??0));
        if($connection){
            $profile=wenzel_m365_reconnect_profile($pdo,(int)current_user_id(),(int)$connection['id']);
            $requestedScope=wenzel_m365_scope_join([(string)$profile['scope'],'Contacts.ReadWrite']);
            $renewConnectionId=(int)$connection['id'];$renewExpectedMicrosoftId=(string)($connection['microsoft_user_id']??'');$renewExpectedEmail=mb_strtolower(trim((string)($connection['microsoft_email']??'')),'UTF-8');$renewSyncCalendar=!empty($profile['sync_calendar']);
        }
    }
    if($mode==='renew'){
        $pdo=Database::pdo();$renewConnectionId=(int)($_GET['connection_id']??0);$profile=wenzel_m365_reconnect_profile($pdo,(int)current_user_id(),$renewConnectionId);$requestedScope=(string)$profile['scope'];$renewSyncCalendar=!empty($profile['sync_calendar']);$renewExpectedMicrosoftId=(string)($profile['connection']['microsoft_user_id']??'');$renewExpectedEmail=mb_strtolower(trim((string)($profile['connection']['microsoft_email']??'')),'UTF-8');$grantedScopes=(string)($profile['connection']['granted_scopes']??'');$forceConsent=!wenzel_m365_scope_has($grantedScopes,'Mail.ReadWrite')||(!empty($profile['uses_shared'])&&!wenzel_m365_scope_has($grantedScopes,'Mail.ReadWrite.Shared'));
    }
    $state=bin2hex(random_bytes(24));$_SESSION['lead_m365_oauth']=['state'=>$state,'mode'=>$mode,'return'=>$return,'scope'=>$requestedScope,'connection_id'=>$renewConnectionId,'expected_microsoft_user_id'=>$renewExpectedMicrosoftId,'expected_email'=>$renewExpectedEmail,'sync_calendar'=>$renewSyncCalendar];$_SESSION['lead_m365_state']=$state;
    $params=['client_id'=>$clientId,'response_type'=>'code','redirect_uri'=>wenzel_lead_m365_redirect_uri(),'response_mode'=>'query','scope'=>$requestedScope,'state'=>$state,'prompt'=>$forceConsent?'consent':'select_account'];
    $loginHint=trim((string)($_GET['login_hint']??''));if(filter_var($loginHint,FILTER_VALIDATE_EMAIL))$params['login_hint']=$loginHint;
    redirect('https://login.microsoftonline.com/'.wenzel_lead_m365_tenant().'/oauth2/v2.0/authorize?'.http_build_query($params));
    }

    public function callback(): void
    {
    require_login();$pdo=Database::pdo();
    try{$oauth=is_array($_SESSION['lead_m365_oauth']??null)?$_SESSION['lead_m365_oauth']:[];$state=(string)($_GET['state']??'');$expected=(string)($oauth['state']??$_SESSION['lead_m365_state']??'');if($state===''||$expected===''||!hash_equals($expected,$state))throw new RuntimeException('OAuth-State ist ungültig.');unset($_SESSION['lead_m365_oauth'],$_SESSION['lead_m365_state']);if(!empty($_GET['error']))throw new RuntimeException((string)($_GET['error_description']??$_GET['error']));$code=(string)($_GET['code']??'');if($code==='')throw new RuntimeException('Microsoft hat keinen Autorisierungscode geliefert.');$requestedScope=(string)($oauth['scope']??wenzel_lead_m365_scope_for_mode((string)($oauth['mode']??'calendar')));$token=wenzel_http_post_form('https://login.microsoftonline.com/'.wenzel_lead_m365_tenant().'/oauth2/v2.0/token',['client_id'=>wenzel_lead_m365_client_id(),'client_secret'=>wenzel_lead_m365_client_secret(),'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>wenzel_lead_m365_redirect_uri(),'scope'=>$requestedScope]);$access=(string)($token['access_token']??'');if($access==='')throw new RuntimeException('Microsoft hat kein Access Token geliefert.');$me=wenzel_graph_request('GET','https://graph.microsoft.com/v1.0/me?$select=id,mail,userPrincipalName,displayName',$access);$mode=(string)($oauth['mode']??'calendar');
        if($mode==='renew'||$mode==='contacts'){
            $expectedId=trim((string)($oauth['expected_microsoft_user_id']??''));$expectedEmail=mb_strtolower(trim((string)($oauth['expected_email']??'')),'UTF-8');$actualId=trim((string)($me['id']??''));$actualEmail=mb_strtolower(trim((string)($me['mail']??$me['userPrincipalName']??'')),'UTF-8');
            if($expectedId!==''&&!str_starts_with($expectedId,'legacy:')&&!str_starts_with($expectedId,'email:')&&$actualId!==''&&!hash_equals($expectedId,$actualId))throw new RuntimeException('Es wurde ein anderes Microsoft-Konto ausgewählt. Bitte die Verbindung mit '.$expectedEmail.' erneuern.');
            if($expectedEmail!==''&&$actualEmail!==''&&!hash_equals($expectedEmail,$actualEmail))throw new RuntimeException('Es wurde ein anderes Microsoft-Konto ausgewählt. Bitte die Verbindung mit '.$expectedEmail.' erneuern.');
        }
        $mailConnectionId=$mode==='profile'?wenzel_m365_profile_save_connection($pdo,(int)current_user_id(),$token,$me):wenzel_m365_mail_save_connection($pdo,(int)current_user_id(),$token,$me,false);$syncCalendar=$mode==='calendar'||(($mode==='renew'||$mode==='contacts')&&!empty($oauth['sync_calendar']));if($syncCalendar){$pdo->prepare('UPDATE user_m365_connections SET is_default_calendar=(id=:connection_id) WHERE user_id=:user_id')->execute([':connection_id'=>$mailConnectionId,':user_id'=>(int)current_user_id()]);wenzel_lead_m365_save_connection($pdo,current_user_id(),$token,$me);wenzel_lead_m365_calendar_ids($pdo,current_user_id(),true);}Audit::log('lead.outlook.connected',current_user_id(),'user',(string)current_user_id(),['email'=>$me['mail']??$me['userPrincipalName']??'','mode'=>$mode,'mail_connection_id'=>$mailConnectionId,'requested_scope'=>$requestedScope]);$return=(string)($oauth['return']??($mode==='profile'?'/admin/profile?m365_connected=1':(in_array($mode,['personal_mail','shared_mail','renew'],true)?'/admin/leads/mail-accounts?connected=1':'/admin/system/oauth-login?calendar_connected=1')));redirect($return);
    }catch(Throwable $e){
        $failedMode=(string)($oauth['mode']??'calendar');
        if($failedMode==='contacts'){
            $return=(string)($oauth['return']??'');
            if(str_starts_with($return,'/admin/'))redirect($return.(str_contains($return,'?')?'&':'?').'address_book_error=oauth');
        }
        $target=$failedMode==='calendar'?'/admin/system/oauth-login?calendar_error=':($failedMode==='profile'?'/admin/profile?m365_error=':'/admin/leads/mail-accounts?error=');
        redirect($target.urlencode($e->getMessage()));
    }
    }

    public function disconnect(): void
    {
    require_login();csrf_check();$pdo=Database::pdo();wenzel_lead_calendar_schema_ensure($pdo);$pdo->prepare('DELETE FROM user_m365_calendar_connections WHERE user_id=:user_id')->execute([':user_id'=>current_user_id()]);redirect('/admin/system/oauth-login?calendar_disconnected=1');
    }
}
