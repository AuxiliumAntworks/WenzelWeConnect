<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use DomainException;
use PDO;
/** Session preference only. Never replaces action/object authorization or explicit tenant queries. */
final class TenantWorkspace
{
    public function __construct(private PDO $pdo, private ?string $authority=null){}
    private function domainContext():array
    {
        $host=$this->authority??($_SERVER['HTTP_HOST']??'');
        // Only the synthetic local host and hostless CLI tests are neutral.
        $neutral=($host===''&&PHP_SAPI==='cli') || (Env::get('APP_ENV')==='local'&&in_array($host,['127.0.0.1:8088','localhost:8088'],true));
        $codes=$neutral?[]:TenantDomain::tenants($host,false,$this->pdo);
        return ['neutral'=>$neutral,'codes'=>$codes,'dedicated'=>TenantDomain::dedicatedTenant($host,$this->pdo)!==null,'key'=>hash('sha256',$host.'|'.($neutral?'local-neutral':implode(',', $codes)))];
    }
    public static function enabled():bool{return Env::get('TENANT_WORKSPACE_UI')==='1';}
    public function available(int $actor):array
    {
        return $this->availableInDomain($actor,$this->domainContext());
    }
    private function availableInDomain(int $actor,array $domain):array
    {
        if(!$domain['neutral']&&$domain['codes']===[])return [];
        $s=$this->pdo->prepare("SELECT t.id,t.code,t.name FROM users u JOIN app_tenants t ON t.access_enabled=1 JOIN tenant_workspace_releases r ON r.tenant_id=t.id LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id WHERE u.id=? AND r.is_ready=1 AND ".TenantAccess::ACTIVE_ACCESS_SQL." ORDER BY t.id");
        $s->execute([$actor]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
        return $domain['neutral']?$rows:array_values(array_filter($rows,static fn($t)=>in_array($t['code'],$domain['codes'],true)));
    }
    public function state(int $actor,array &$session):array
    {
        $domain=$this->domainContext();$available=$this->availableInDomain($actor,$domain);$stored=$session['tenant_workspace']??null;
        if(!is_array($stored)||($stored['actor']??null)!==$actor) {
            $stored=['actor'=>$actor,'tenant'=>(new UserTenantAssignment($this->pdo))->primary($actor,$available),'revision'=>bin2hex(random_bytes(16)),'domain'=>$domain['key']];
        } elseif(($stored['domain']??null)!==$domain['key']) {
            $stored=['actor'=>$actor,'tenant'=>0,'revision'=>bin2hex(random_bytes(16)),'domain'=>$domain['key']];
        }
        // Grundmandant-Kontext „Verwaltung“ (ZM-2a, 30.11.2026): only with switch, eligibility and the legacy owner selectable here.
        $baseAvailable=$this->baseAvailable($actor,$available);
        // A dedicated host is the selection. Recheck access first and invalidate
        // stale forms when replacing an old/empty workspace; never select another tenant.
        if ($domain['dedicated'] && count($available) === 1 && $stored['tenant'] !== (int)$available[0]['id']) {
            $stored['tenant'] = (int)$available[0]['id'];
            $stored['revision'] = bin2hex(random_bytes(16));
        }
        $current=null;
        foreach($available as $tenant)if((int)$tenant['id']===$stored['tenant'])$current=$tenant;
        $base=$current===null&&$stored['tenant']===TenantBaseContext::SESSION_TENANT&&$baseAvailable;
        if($current===null&&!$base&&$stored['tenant']!==0){$stored['tenant']=0;$stored['revision']=bin2hex(random_bytes(16));}
        $session['tenant_workspace']=$stored;
        return ['available'=>$available,'current'=>$current,'revision'=>$stored['revision'],'base'=>$base,'base_available'=>$baseAvailable];
    }
    /** Verwaltung is offered where the legacy owner is selectable for this user (Bestandsdomain), live eligibility per call. */
    private function baseAvailable(int $actor,array $available):bool
    {
        if(!TenantBaseContext::enabled()||$available===[])return false;
        try{$legacy=TenantLegacyOwner::id($this->pdo);}catch(\Throwable){return false;}
        if(!in_array($legacy,array_map(static fn($t)=>(int)$t['id'],$available),true))return false;
        return TenantBaseContext::eligible($this->pdo,$actor);
    }
    public function select(int $actor,int $tenant,string $expected,array &$session):void
    {
        // Serialize against concurrent membership, account and workspace revocation.
        $this->pdo->beginTransaction();
        try {
            if($tenant===TenantBaseContext::SESSION_TENANT){
                // Verwaltung: switch, eligibility (locked account row) and Bestandsdomain rechecked inside the transaction.
                if(!TenantBaseContext::enabled()||!TenantBaseContext::eligible($this->pdo,$actor,true))throw new DomainException('Die Verwaltung ist für dieses Konto nicht freigegeben.');
                $state=$this->state($actor,$session);
                if(!$state['base_available'])throw new DomainException('Die Verwaltung ist auf dieser Domain nicht verfügbar.');
                if(!hash_equals($state['revision'],$expected))throw new PermissionConflict('Der Arbeitsmandant wurde in einem anderen Tab geändert. Bitte neu laden.');
                $this->pdo->commit();
                $session['tenant_workspace']=['actor'=>$actor,'tenant'=>$tenant,'revision'=>bin2hex(random_bytes(16)),'domain'=>$session['tenant_workspace']['domain']];
                return;
            }
            $s=$this->pdo->prepare("SELECT t.id FROM users u JOIN app_tenants t ON t.access_enabled=1 JOIN tenant_workspace_releases r ON r.tenant_id=t.id LEFT JOIN user_tenant_memberships m ON m.tenant_id=t.id AND m.user_id=u.id WHERE u.id=? AND t.id=? AND r.is_ready=1 AND ".TenantAccess::ACTIVE_ACCESS_SQL." FOR UPDATE");
            $s->execute([$actor,$tenant]);if(!$s->fetchColumn())throw new DomainException('Dieser Arbeitsmandant ist nicht freigegeben.');
            $state=$this->state($actor,$session);
            if(!in_array($tenant,array_map(static fn($t)=>(int)$t['id'],$state['available']),true))throw new DomainException('Dieser Arbeitsmandant gehört nicht zur aufgerufenen Domain.');
            if(!hash_equals($state['revision'],$expected))throw new PermissionConflict('Der Arbeitsmandant wurde in einem anderen Tab geändert. Bitte neu laden.');
            $this->pdo->commit();
            $session['tenant_workspace']=['actor'=>$actor,'tenant'=>$tenant,'revision'=>bin2hex(random_bytes(16)),'domain'=>$session['tenant_workspace']['domain']];
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function requireCurrent(int $actor,int $tenant,array &$session):void
    {
        $state=$this->state($actor,$session);
        if(!$state['current'])throw new DomainException('Bitte zuerst einen freigegebenen Arbeitsmandanten wählen.');
        if((int)$state['current']['id']!==$tenant)throw new PermissionConflict('Diese Seite gehört zu einem anderen Arbeitsmandanten. Bitte dessen Startseite öffnen.');
    }
}
