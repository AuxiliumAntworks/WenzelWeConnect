<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use App\Core\DatabaseSchema;

final class TenantTenderProcessor
{
    public function __construct(private PDO $pdo) {}
    public function choices(int $actor,int $tenant,string $query='',int $id=0): array
    {
        (new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);
        if(mb_strlen($query)>120)throw new \InvalidArgumentException('Suchtext zu lang.');
        $columns=DatabaseSchema::cachedColumns($this->pdo,'wenzel_contacts');
        $search=array_values(array_filter(['name','first_name','last_name','email','phone','mobile','function_title','role_title'],fn($key)=>isset($columns[$key])));
        $select=implode(',',array_map(fn($key)=>'wc.'.$key,$search));
        if($select==='')return [];
        $conditions=\App\Services\OfferContactRoleService::conditions($this->pdo,'processor','wc');
        $where=isset($columns['is_active'])?'wc.is_active=1':'1=1';
        $params=[];
        if(!\App\Auth\SysadminAccess::allows($this->pdo,$actor)){
            $where.=' AND EXISTS(SELECT 1 FROM tenant_internal_contacts tc WHERE tc.tenant_id=? AND tc.contact_id=wc.id)';$params[]=$tenant;
        }
        $where.=' AND '.$conditions['where'];
        $where.=" AND CONCAT_WS(' ',".$select.") LIKE ? ESCAPE '!'";$params[]='%'.strtr(trim($query),['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        if($id){$where.=' AND wc.id=?';$params[]=$id;}
        $s=$this->pdo->prepare('SELECT wc.id,'.$select.' FROM wenzel_contacts wc '.$conditions['joins'].' WHERE '.$where.' ORDER BY wc.name,wc.id LIMIT 30');$s->execute($params);
        return array_map(static fn($row)=>['id'=>(int)$row['id'],'name'=>\App\Services\PersonNameService::listLabel($row),'subline'=>implode(' · ',array_filter([$row['function_title']??$row['role_title']??'',$row['email']??'',$row['phone']??'',$row['mobile']??'']))],$s->fetchAll(PDO::FETCH_ASSOC));
    }
    public function read(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT t.processor_contact_id,c.name FROM tenders t LEFT JOIN wenzel_contacts c ON c.id=t.processor_contact_id WHERE t.id=? AND t.tenant_id=?');$s->execute([$tender,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        $id=(int)$row['processor_contact_id'];
        return ['id'=>$id,'name'=>$row['name']??'Bisherigen Innendienst neu auswählen oder entfernen','expected'=>hash('sha256',(string)$id)];
    }
    public function save(int $actor,int $tenant,int $tender,string $value,string $expected,bool $created=false): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Innendienst benötigt eine Transaktion.');
        (new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);
        $current=$this->read($actor,$tenant,$tender);
        if(!$created&&!hash_equals($current['expected'],$expected))throw new PermissionConflict('Innendienst wurde inzwischen geändert. Bitte neu laden.');
        if(!preg_match('/^\d+$/D',$value))throw new \InvalidArgumentException('Ungültiger Innendienst.');
        $id=(int)$value;
        if($id&&!$this->choices($actor,$tenant,'',$id))throw new \DomainException('Innendienst ist inaktiv oder für diesen Mandanten nicht verfügbar.');
        $this->pdo->prepare('UPDATE tenders SET processor_contact_id=? WHERE id=? AND tenant_id=?')->execute([$id?:null,$tender,$tenant]);
    }
}
