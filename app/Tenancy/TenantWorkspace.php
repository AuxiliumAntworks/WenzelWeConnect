<?php
declare(strict_types=1);
namespace App\Tenancy;
use App\Core\Env;
use DomainException;
use PDO;
/** Session preference only. Never replaces action/object authorization or explicit tenant queries. */
final class TenantWorkspace
{
    public function __construct(private PDO $pdo){}
    public static function enabled():bool{return Env::get('APP_ENV')==='local'&&Env::get('TENANT_WORKSPACE_UI')==='1';}
    public function available(int $actor):array
    {
        $s=$this->pdo->prepare("SELECT t.id,t.code,t.name FROM app_tenants t JOIN tenant_workspace_releases r ON r.tenant_id=t.id JOIN user_tenant_memberships m ON m.tenant_id=t.id JOIN users u ON u.id=m.user_id WHERE u.id=? AND u.status='active' AND m.status='active' AND t.access_enabled=1 AND r.is_ready=1 ORDER BY t.id");
        $s->execute([$actor]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function state(int $actor,array &$session):array
    {
        $available=$this->available($actor);$stored=$session['tenant_workspace']??null;
        if(!is_array($stored)||($stored['actor']??null)!==$actor) {
            $stored=['actor'=>$actor,'tenant'=>count($available)===1?(int)$available[0]['id']:0,'revision'=>bin2hex(random_bytes(16))];
        }
        $current=null;
        foreach($available as $tenant)if((int)$tenant['id']===$stored['tenant'])$current=$tenant;
        if($current===null&&$stored['tenant']!==0){$stored['tenant']=0;$stored['revision']=bin2hex(random_bytes(16));}
        $session['tenant_workspace']=$stored;
        return ['available'=>$available,'current'=>$current,'revision'=>$stored['revision']];
    }
    public function select(int $actor,int $tenant,string $expected,array &$session):void
    {
        // Serialize against concurrent membership, account and workspace revocation.
        $this->pdo->beginTransaction();
        try {
            $s=$this->pdo->prepare("SELECT t.id FROM app_tenants t JOIN tenant_workspace_releases r ON r.tenant_id=t.id JOIN user_tenant_memberships m ON m.tenant_id=t.id JOIN users u ON u.id=m.user_id WHERE u.id=? AND t.id=? AND u.status='active' AND m.status='active' AND t.access_enabled=1 AND r.is_ready=1 FOR UPDATE");
            $s->execute([$actor,$tenant]);if(!$s->fetchColumn())throw new DomainException('Dieser Arbeitsmandant ist nicht freigegeben.');
            $state=$this->state($actor,$session);
            if(!hash_equals($state['revision'],$expected))throw new PermissionConflict('Der Arbeitsmandant wurde in einem anderen Tab geändert. Bitte neu laden.');
            $this->pdo->commit();
            $session['tenant_workspace']=['actor'=>$actor,'tenant'=>$tenant,'revision'=>bin2hex(random_bytes(16))];
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function requireCurrent(int $actor,int $tenant,array &$session):void
    {
        $state=$this->state($actor,$session);
        if(!$state['current'])throw new DomainException('Bitte zuerst einen freigegebenen Arbeitsmandanten wählen.');
        if((int)$state['current']['id']!==$tenant)throw new PermissionConflict('Diese Seite gehört zu einem anderen Arbeitsmandanten. Bitte dessen Startseite öffnen.');
    }
}
