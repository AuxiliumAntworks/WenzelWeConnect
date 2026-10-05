<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\{GraphClient,MailAddressService,M365ScopeService};
use PDO;
use RuntimeException;
use Throwable;

final class TenantM365Connection
{
    public const CALLBACK='/system/settings/tenant-operations/oauth/callback';
    public function __construct(private PDO $pdo){}

    public static function scope(): string {return 'openid email offline_access User.Read Mail.Send Mail.Send.Shared';}

    public function status(int $tenant): array
    {
        $s=$this->pdo->prepare('SELECT (client_secret_encrypted IS NOT NULL) has_client_secret,(access_token_encrypted IS NOT NULL AND refresh_token_encrypted IS NOT NULL) connected,connected_email,granted_scopes,token_expires_at FROM tenant_mail_m365_connections WHERE tenant_id=?');$s->execute([$tenant]);
        $row=$s->fetch(PDO::FETCH_ASSOC)?:[];
        return ['has_client_secret'=>(bool)($row['has_client_secret']??false),'connected'=>(bool)($row['connected']??false),'connected_email'=>(string)($row['connected_email']??''),'granted_scopes'=>(string)($row['granted_scopes']??''),'token_expires_at'=>(int)($row['token_expires_at']??0),'redirect_uri'=>$this->redirectUri($tenant)];
    }

    public function redirectUri(int $tenant): string
    {
        $s=$this->pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=?');$s->execute([$tenant]);$domain=TenantDomain::normalize((string)$s->fetchColumn());
        if(Env::get('APP_ENV')==='local')return 'http://127.0.0.1:8088'.self::CALLBACK;
        $domain=(new TenantMailRelease($this->pdo))->callbackDomain($tenant)??$domain;
        if(!$domain)throw new RuntimeException('Für den Mandanten ist keine Einstiegsdomain als OAuth-Rücksprung hinterlegt.');
        return 'https://'.$domain.self::CALLBACK;
    }

    private function profile(int $tenant): array
    {
        (new TenantMailRelease($this->pdo))->requireEnabled($tenant);
        $s=$this->pdo->prepare('SELECT m.values_json,m.revision,c.client_secret_encrypted,c.access_token_encrypted,c.refresh_token_encrypted,c.token_expires_at,c.connected_email,c.granted_scopes FROM tenant_mail_settings m LEFT JOIN tenant_mail_m365_connections c ON c.tenant_id=m.tenant_id WHERE m.tenant_id=?');$s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new RuntimeException('Mailversand für diesen Mandanten ist nicht eingerichtet oder nicht freigeschaltet.');
        $row['values']=TenantMailCatalog::validate(json_decode($row['values_json'],true,512,JSON_THROW_ON_ERROR));return $row;
    }

    public function authorizationUrl(int $tenant,string $state): string
    {
        $p=$this->profile($tenant);$v=$p['values'];
        if($v['m365_tenant_id']===''||$v['m365_client_id']===''||empty($p['client_secret_encrypted']))throw new RuntimeException('Microsoft-Verzeichnis-ID, Anwendungs-ID und Client Secret müssen zuerst gespeichert werden.');
        $this->requireCallbackHost($tenant);
        $params=['client_id'=>$v['m365_client_id'],'response_type'=>'code','redirect_uri'=>$this->redirectUri($tenant),'response_mode'=>'query','scope'=>self::scope(),'state'=>$state,'prompt'=>'select_account'];
        return 'https://login.microsoftonline.com/'.rawurlencode($v['m365_tenant_id']).'/oauth2/v2.0/authorize?'.http_build_query($params);
    }

    public function complete(int $tenant,string $code,int $actor,string $expectedVersion): array
    {
        $before=$this->status($tenant);$p=$this->profile($tenant);$v=$p['values'];
        if(!hash_equals($expectedVersion,(string)$p['revision']))throw new RuntimeException('Die Maileinstellungen wurden während der Microsoft-Anmeldung geändert. Bitte Verbindung erneut starten.');
        if($v['m365_tenant_id']===''||$v['m365_client_id']===''||empty($p['client_secret_encrypted']))throw new RuntimeException('Microsoft-Verbindung ist nicht vollständig konfiguriert.');
        $secret=TenantMailOAuthSecret::decrypt($tenant,'client_secret',(string)$p['client_secret_encrypted']);
        $token=GraphClient::postForm('https://login.microsoftonline.com/'.rawurlencode($v['m365_tenant_id']).'/oauth2/v2.0/token',['client_id'=>$v['m365_client_id'],'client_secret'=>$secret,'grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>$this->redirectUri($tenant),'scope'=>self::scope()]);
        $access=(string)($token['access_token']??'');$refresh=(string)($token['refresh_token']??'');
        if($access===''||$refresh==='')throw new RuntimeException('Microsoft hat keine vollständige dauerhafte Verbindung geliefert.');
        $me=GraphClient::request('GET','https://graph.microsoft.com/v1.0/me?$select=mail,userPrincipalName,displayName',$access);
        $email=MailAddressService::validOrEmpty((string)($me['mail']??$me['userPrincipalName']??''));
        if($email==='')throw new RuntimeException('Microsoft hat keine gültige Postfachadresse für das angemeldete Konto geliefert.');
        $scopes=trim((string)($token['scope']??self::scope()));if(!M365ScopeService::has($scopes,'Mail.Send'))throw new RuntimeException('Microsoft hat Mail.Send nicht freigegeben.');
        self::requireSenderScopes($email,$v['from_email'],$scopes);
        $this->pdo->beginTransaction();try{
            (new TenantOperationSettings($this->pdo))->authorize($actor,$tenant,'mail',true,true);
            (new TenantMailRelease($this->pdo))->requireEnabled($tenant,true);
            $s=$this->pdo->prepare('SELECT revision FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE');$s->execute([$tenant]);if(!hash_equals($expectedVersion,(string)$s->fetchColumn()))throw new RuntimeException('Die Maileinstellungen wurden während der Microsoft-Anmeldung geändert. Bitte Verbindung erneut starten.');
            $s=$this->pdo->prepare('UPDATE tenant_mail_m365_connections SET access_token_encrypted=?,refresh_token_encrypted=?,token_expires_at=?,connected_email=?,granted_scopes=?,revision=revision+1,connected_at=NOW(6),updated_at=NOW(6) WHERE tenant_id=?');
            $s->execute([TenantMailOAuthSecret::encrypt($tenant,'access_token',$access),TenantMailOAuthSecret::encrypt($tenant,'refresh_token',$refresh),time()+max(60,(int)($token['expires_in']??3600))-120,$email,$scopes,$tenant]);
            if($s->rowCount()!==1)throw new RuntimeException('Microsoft-Verbindungsdatensatz fehlt.');
            $this->pdo->prepare('UPDATE tenant_mail_settings SET revision=revision+1 WHERE tenant_id=?')->execute([$tenant]);
            $this->audit($tenant,$actor,$before,['connected'=>true,'connected_email'=>$email,'has_client_secret'=>true],'Microsoft-Verbindung hergestellt');$this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        return ['email'=>$email,'scopes'=>$scopes];
    }

    public function accessToken(int $tenant): string
    {
        $p=$this->profile($tenant);if(!empty($p['access_token_encrypted'])&&(int)$p['token_expires_at']>time()+60)return TenantMailOAuthSecret::decrypt($tenant,'access_token',(string)$p['access_token_encrypted']);
        $lock='tenant-mail-oauth-'.$tenant;$s=$this->pdo->prepare('SELECT GET_LOCK(?,10)');$s->execute([$lock]);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Microsoft-Token wird gerade erneuert. Bitte erneut versuchen.');
        try{
            $p=$this->profile($tenant);if(!empty($p['access_token_encrypted'])&&(int)$p['token_expires_at']>time()+60)return TenantMailOAuthSecret::decrypt($tenant,'access_token',(string)$p['access_token_encrypted']);
            $v=$p['values'];if(empty($p['refresh_token_encrypted'])||empty($p['client_secret_encrypted']))throw new RuntimeException('Microsoft Graph ist für diesen Mandanten nicht verbunden.');
            $token=GraphClient::postForm('https://login.microsoftonline.com/'.rawurlencode($v['m365_tenant_id']).'/oauth2/v2.0/token',['client_id'=>$v['m365_client_id'],'client_secret'=>TenantMailOAuthSecret::decrypt($tenant,'client_secret',(string)$p['client_secret_encrypted']),'grant_type'=>'refresh_token','refresh_token'=>TenantMailOAuthSecret::decrypt($tenant,'refresh_token',(string)$p['refresh_token_encrypted']),'scope'=>self::scope()]);
            $access=(string)($token['access_token']??'');if($access==='')throw new RuntimeException('Microsoft hat kein neues Access Token geliefert.');
            $refresh=(string)($token['refresh_token']??'');$scopes=trim((string)($token['scope']??$p['granted_scopes']));
            $sql='UPDATE tenant_mail_m365_connections SET access_token_encrypted=?,refresh_token_encrypted=CASE WHEN ?="" THEN refresh_token_encrypted ELSE ? END,token_expires_at=?,granted_scopes=?,updated_at=NOW(6) WHERE tenant_id=?';
            $ownTransaction=!$this->pdo->inTransaction();
            if ($ownTransaction) $this->pdo->beginTransaction();
            try {
                (new TenantMailRelease($this->pdo))->requireEnabled($tenant,true);
                $s=$this->pdo->prepare('SELECT revision FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE');$s->execute([$tenant]);
                if ((string)$s->fetchColumn()!==(string)$p['revision']) throw new RuntimeException('Die Maileinstellungen wurden während der Token-Erneuerung geändert.');
                $this->pdo->prepare($sql)->execute([TenantMailOAuthSecret::encrypt($tenant,'access_token',$access),$refresh,$refresh===''?'':TenantMailOAuthSecret::encrypt($tenant,'refresh_token',$refresh),time()+max(60,(int)($token['expires_in']??3600))-120,$scopes,$tenant]);
                if ($ownTransaction) $this->pdo->commit();
            } catch (Throwable $e) {
                if ($ownTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
                throw $e;
            }
            return $access;
        }finally{$this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }

    public function sender(int $tenant): array
    {
        $p=$this->profile($tenant);$email=MailAddressService::validOrEmpty((string)$p['connected_email']);if($email==='')throw new RuntimeException('Microsoft Graph ist für diesen Mandanten nicht verbunden.');
        self::requireSenderScopes($email,$p['values']['from_email'],(string)$p['granted_scopes']);
        $access=$this->accessToken($tenant);
        // Refresh can rotate scopes. Re-read the current tenant profile and release before dispatch.
        $current=$this->profile($tenant);
        if((string)$current['revision']!==(string)$p['revision']||strcasecmp((string)$current['connected_email'],$email)!==0)throw new RuntimeException('Die Maileinstellungen wurden während der Versandvorbereitung geändert. Bitte erneut versuchen.');
        self::requireSenderScopes($email,$current['values']['from_email'],(string)$current['granted_scopes']);
        $shared=strcasecmp($email,$current['values']['from_email'])!==0;
        return ['id'=>0,'access_token'=>$access,'mailbox_address'=>$shared?$current['values']['from_email']:$email,'display_name'=>$current['values']['from_name'],'granted_scopes'=>(string)$current['granted_scopes'],'mailbox_type'=>$shared?'shared':'personal'];
    }

    private static function requireSenderScopes(string $connected,string $from,string $scopes): void
    {
        if(!M365ScopeService::has($scopes,'Mail.Send'))throw new RuntimeException('Microsoft hat Mail.Send nicht freigegeben.');
        if(strcasecmp($connected,$from)!==0&&!M365ScopeService::has($scopes,'Mail.Send.Shared'))throw new RuntimeException('Für die abweichende Absenderadresse benötigt das angemeldete Microsoft-Konto Mail.Send.Shared und die Postfachberechtigung „Senden als“. Bitte Microsoft-Verbindung erneut herstellen.');
    }

    public function disconnect(int $tenant,int $actor,string $expectedVersion): void
    {
        $before=$this->status($tenant);$this->pdo->beginTransaction();try{
            (new TenantOperationSettings($this->pdo))->authorize($actor,$tenant,'mail',true,true);
            $s=$this->pdo->prepare('SELECT revision FROM tenant_mail_settings WHERE tenant_id=? FOR UPDATE');$s->execute([$tenant]);if(!hash_equals($expectedVersion,(string)$s->fetchColumn()))throw new RuntimeException('Die Maileinstellungen wurden inzwischen geändert. Bitte neu laden.');
            $this->pdo->prepare('UPDATE tenant_mail_m365_connections SET access_token_encrypted=NULL,refresh_token_encrypted=NULL,token_expires_at=NULL,connected_email=NULL,granted_scopes=NULL,revision=revision+1,connected_at=NULL,updated_at=NOW(6) WHERE tenant_id=?')->execute([$tenant]);
            $this->pdo->prepare('UPDATE tenant_mail_settings SET revision=revision+1 WHERE tenant_id=?')->execute([$tenant]);
            $this->audit($tenant,$actor,$before,['connected'=>false,'connected_email'=>'','has_client_secret'=>$before['has_client_secret']],'Microsoft-Verbindung getrennt');$this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    private function requireCallbackHost(int $tenant): void
    {
        if (Env::get('APP_ENV')==='local' || !(new TenantMailRelease($this->pdo))->record($tenant)) return;
        $expected=(string)parse_url($this->redirectUri($tenant),PHP_URL_HOST);
        $actual=strtolower((string)($_SERVER['HTTP_HOST']??''));
        if ($actual!==$expected && $actual!==$expected.':443') {
            throw new RuntimeException('Microsoft-Verbindung bitte auf https://'.$expected.'/system/settings/mail?tenant='.$tenant.' starten.');
        }
    }

    private function audit(int $tenant,int $actor,array $before,array $after,string $reason): void
    {
        $safe=static fn(array $v)=>['connected'=>(bool)($v['connected']??false),'connected_email'=>(string)($v['connected_email']??''),'has_client_secret'=>(bool)($v['has_client_secret']??false)];
        $this->pdo->prepare('INSERT INTO tenant_operation_audit(tenant_id,area,actor_id,before_values,after_values,reason) VALUES(?,"mail",?,?,?,?)')->execute([$tenant,$actor,json_encode($safe($before),JSON_THROW_ON_ERROR),json_encode($safe($after),JSON_THROW_ON_ERROR),$reason]);
    }
}
