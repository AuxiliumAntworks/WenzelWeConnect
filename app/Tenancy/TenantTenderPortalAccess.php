<?php
declare(strict_types=1);
namespace App\Tenancy;

use DomainException;
use PDO;

/** Explicit context shared by portal reads, writes, recipient selection and jobs. */
final class TenantTenderPortalAccess
{
    public function __construct(public readonly int $actor, public readonly int $tenant) {}

    public function require(PDO $pdo, int $level=2): void
    {
        $scope=TenantScopeReadFilter::forUser($this->actor,$this->tenant,'tenders','portal_',$level);
        $s=$pdo->prepare('SELECT '.$scope['where']);$s->execute($scope['params']);
        if(!$s->fetchColumn())throw new DomainException('Keine Berechtigung für Ausschreibungsportale dieses Mandanten.');
    }

    public function users(PDO $pdo): array
    {
        $this->require($pdo);
        $s=$pdo->prepare("SELECT u.* FROM users u WHERE u.status='active' AND (".\App\Auth\SysadminAccess::USER_SQL." OR EXISTS(SELECT 1 FROM user_tenant_memberships m WHERE m.user_id=u.id AND m.tenant_id=? AND m.status='active'))");
        $s->execute([$this->tenant]);$users=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $user){
            try{(new self((int)$user['id'],$this->tenant))->require($pdo);$users[]=$user;}catch(DomainException){}
        }
        return \App\Services\PersonNameService::forList($users);
    }

    public function write(PDO $pdo, callable $operation): mixed
    {
        $owns=!$pdo->inTransaction();
        if($owns){$pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$pdo->beginTransaction();}
        try{
            $this->require($pdo,3);
            $value=$operation();
            $this->require($pdo,3);
            if($owns)$pdo->commit();
            return $value;
        }catch(\Throwable $e){if($owns&&$pdo->inTransaction())$pdo->rollBack();throw $e;}
    }

    public function writeOnce(PDO $pdo,string $request,string $payload,string $operation,callable $write): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||!preg_match('/^[a-f0-9]{64}$/D',$payload)||!in_array($operation,['index','login'],true))throw new \InvalidArgumentException('Ungültiger Formularbezug.');
        return $this->write($pdo,function()use($pdo,$request,$payload,$operation,$write):int{
            $s=$pdo->prepare('SELECT portal_id,payload_hash,operation FROM tenant_tender_portal_writes WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$this->tenant,$this->actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals($prior['payload_hash'],$payload)||$prior['operation']!==$operation)throw new PermissionConflict('Formular bereits anders gespeichert.');return (int)$prior['portal_id'];}
            $id=$write();
            $s=$pdo->prepare('INSERT INTO tenant_tender_portal_writes(tenant_id,actor_id,request_key,payload_hash,portal_id,operation) VALUES(?,?,?,?,?,?)');$s->execute([$this->tenant,$this->actor,$request,$payload,$id,$operation]);return $id;
        });
    }
}
