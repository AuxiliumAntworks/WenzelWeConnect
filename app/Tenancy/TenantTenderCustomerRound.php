<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;
use DomainException;
use InvalidArgumentException;

/** Separate customer rounds; their append-only creation audit is the permanent relationship. */
final class TenantTenderCustomerRound
{
    public function __construct(private PDO $pdo) {}

    public function series(int $actor,int $tenant,int $tender): array
    {
        $workspace=new TenantTenderWorkspace($this->pdo);
        $parent=$workspace->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare("SELECT new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND tender_id=? AND operation='new_round' ORDER BY id LIMIT 1");
        $s->execute([$tenant,$tender]);$data=$s->fetchColumn();
        $root=$data?(int)json_decode($data,true,512,JSON_THROW_ON_ERROR)['root_id']:$tender;
        $first=$workspace->find($actor,$tenant,$root,false,true);
        if((int)$first['customer_id']!==(int)$parent['customer_id'])throw new DomainException('Unternehmensbezug der Ausschreibungsrunde stimmt nicht überein.');
        $rootActive=$this->pdo->prepare('SELECT '.TenantTenderTrash::activeSql($this->pdo).' FROM tenders t WHERE t.id=?');$rootActive->execute([$root]);
        $rows=[['trashed'=>!$rootActive->fetchColumn(),'id'=>$root,'number'=>1,'title'=>$first['title'],'status_code'=>$first['status_code'],'submission_deadline'=>$first['submission_deadline'],'reason'=>'']];
        $s=$this->pdo->prepare("SELECT (NOT ".TenantTenderTrash::activeSql($this->pdo).") AS trashed,t.id,t.title,t.status_code,t.submission_deadline,a.new_data FROM tenant_tender_write_audit a JOIN tenders t ON t.id=a.tender_id AND t.tenant_id=a.tenant_id WHERE a.tenant_id=? AND a.operation='new_round' AND JSON_UNQUOTE(JSON_EXTRACT(a.new_data,'$.root_id'))=? AND t.customer_id=? ORDER BY a.id");
        $s->execute([$tenant,$root,$first['customer_id']]);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){$meta=json_decode($row['new_data'],true,512,JSON_THROW_ON_ERROR);unset($row['new_data']);$rows[]=$row+['number'=>(int)$meta['number'],'reason'=>$meta['reason']];}
        // Preserve hashes of existing open forms when no round is trashed.
        foreach($rows as &$row){if(empty($row['trashed']))unset($row['trashed']);else $row['trashed']=true;}unset($row);
        return ['root_id'=>$root,'rows'=>$rows,'latest_id'=>(int)$rows[array_key_last($rows)]['id']];
    }

    public function version(int $actor,int $tenant,int $tender): string
    {
        return hash('sha256',json_encode([(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender),$this->series($actor,$tenant,$tender)],JSON_THROW_ON_ERROR));
    }

    public function create(int $actor,int $tenant,int $source,string $expected,string $key,string $title,string $deadline,string $reason,?string $reasonCode=null): int
    {
        $title=trim($title);$reason=trim($reason);
        if(!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||$title===''||mb_strlen($title)>255||($reasonCode===null&&$reason==='')||mb_strlen($reason)>1000||!mb_check_encoding($title.$reason,'UTF-8')||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$title.$reason))throw new InvalidArgumentException('Titel und Begründung der neuen Kundenrunde prüfen.');
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$deadline,new \DateTimeZone('Europe/Vienna'));
        if(!$date||$date->format('Y-m-d\TH:i')!==$deadline)throw new InvalidArgumentException('Eigene Abgabefrist der neuen Kundenrunde angeben.');
        $request=['source_id'=>$source,'expected'=>$expected,'title'=>$title,'deadline'=>$deadline];
        $request+=$reasonCode===null?['reason'=>$reason]:['reason_code'=>$reasonCode,'reason_details'=>$reason];
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);
            $series=$this->series($actor,$tenant,$source);
            $workspace->find($actor,$tenant,$series['root_id'],true,true);
            $parent=$workspace->find($actor,$tenant,$source,true);
            $s=$this->pdo->prepare('SELECT tender_id,operation,new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){
                $saved=json_decode($prior['new_data'],true,512,JSON_THROW_ON_ERROR);
                if($prior['operation']!=='new_round'||array_intersect_key($saved,$request)!==$request)throw new PermissionConflict('Formular bereits anders verwendet.');
                $workspace->find($actor,$tenant,(int)$prior['tender_id']);$this->pdo->commit();return (int)$prior['tender_id'];
            }
            $series=$this->series($actor,$tenant,$source);
            if($series['latest_id']!==$source||!hash_equals($this->version($actor,$tenant,$source),$expected))throw new PermissionConflict('Die Ausschreibungsrunde wurde inzwischen geändert oder eine Folgerunde besteht bereits. Bitte neu laden.');
            if($reasonCode!==null){
                $reasonLabel=\App\Services\TenderRoundReasonService::label($this->pdo,$reasonCode);
                $reason=$reasonLabel.($reason!==''?' – '.$reason:'');
            }
            $workspace->customer($actor,$tenant,(int)$parent['customer_id']);
            $s=$this->pdo->prepare("INSERT INTO tenders(tenant_id,customer_id,title,description,status_code,priority_code,submission_deadline,category_code,owner_user_id,created_by,updated_by,created_at,updated_at) VALUES(?,?,?,?,'draft',?,?,?,?,?,?,NOW(),NOW())");
            $s->execute([$tenant,$parent['customer_id'],$title,$parent['description'],$parent['priority_code'],$date->format('Y-m-d H:i:s'),$parent['category_code'],$actor,$actor,$actor]);
            $id=(int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable('tenders'):$this->pdo->lastInsertId());
            if(!$id)throw new \RuntimeException('Neue Kundenrunde konnte nicht verifiziert werden.');
            $meta=$request+['reason'=>$reason,'root_id'=>$series['root_id'],'number'=>count($series['rows'])+1];
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,'new_round',?,?)");
            $s->execute([$tenant,$id,$actor,$key,json_encode($parent,JSON_THROW_ON_ERROR),json_encode($meta,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
