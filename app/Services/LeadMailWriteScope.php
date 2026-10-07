<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadRecordAccess,LeadRequestContext};
use PDO;
use PDOStatement;
use RuntimeException;

/** Add live ownership/permission predicates without changing delivery transactions. */
final class LeadMailWriteScope
{
    /** Atomically claim exactly the draft whose recipients/content were prepared. */
    public static function claim(PDO $pdo,array $draft,int $actor): PDOStatement
    {
        $sql='UPDATE leads SET status_code="planned",result_text="Versand wird ausgeführt.",updated_by=:updated_by,updated_at=NOW() WHERE id=:lead_id AND source="weconnect_mail_draft" AND status_code="open"';
        $params=[':updated_by'=>$actor?:null,':lead_id'=>(int)$draft['id']];
        foreach(['customer_id','customer_contact_id','subject','description','metadata_json','parent_lead_id'] as $field){
            if(!array_key_exists($field,$draft))throw new \InvalidArgumentException('Unvollständiger Mailentwurf.');
            $sql.=' AND BINARY '.$field.' <=> BINARY :claim_'.$field;
            $params[':claim_'.$field]=$draft[$field];
        }
        return self::update($pdo,$sql,$params);
    }

    /** Append a local mail trace/history row with the same live parent predicate. */
    public static function append(PDO $pdo,string $table,array $values,?LeadRecordAccess $access=null): PDOStatement
    {
        if(!in_array($table,['lead_mail_log','lead_entries'],true) || (int)($values['lead_id']??0)<1)throw new \InvalidArgumentException('Ungültiger Lead-Mailbezug.');
        $columns=[];$select=[];$params=[];
        foreach($values as $column=>$value){
            if(!preg_match('/^[a-z][a-z_]*$/D',$column))throw new \InvalidArgumentException('Ungültiges Protokollfeld.');
            $columns[]=$column;$select[]=':value_'.$column;$params[':value_'.$column]=$value;
        }
        $columns[]='created_at';$select[]='NOW()';
        if($table==='lead_entries'){$columns[]='updated_at';$select[]='NOW()';}
        $sql='INSERT INTO '.$table.' ('.implode(',',$columns).') SELECT '.implode(',',$select);
        $access??=LeadRequestContext::access($pdo);
        if($access){
            $filter=$access->filter(true,false,'l','mail_append_');
            $sql.=' FROM leads l WHERE l.id=:parent_lead AND '.$filter['where'];
            $params+=[':parent_lead'=>(int)$values['lead_id']]+$filter['params'];
        }
        $statement=$pdo->prepare($sql);$statement->execute($params);return $statement;
    }

    public static function update(PDO $pdo,string $sql,array $params,?LeadRecordAccess $access=null): PDOStatement
    {
        if(!str_starts_with($sql,'UPDATE leads SET ') || !str_contains($sql,' WHERE id=:lead_id'))throw new \InvalidArgumentException('Ungültige Lead-Mailänderung.');
        $access ??= LeadRequestContext::access($pdo);
        if($access){
            $filter=$access->filter(true,false,'leads','mail_write_');
            $sql.=' AND '.$filter['where'];$params+=$filter['params'];
        }
        $statement=$pdo->prepare($sql);$statement->execute($params);
        return $statement;
    }

    /** Read-only gate immediately before dispatch. It never begins or commits a transaction. */
    public static function authorize(PDO $pdo,int $leadId,?LeadRecordAccess $access=null): void
    {
        $access ??= LeadRequestContext::access($pdo);
        if(!$access)return;
        $filter=$access->filter(true);
        $s=$pdo->prepare('SELECT l.id FROM leads l WHERE l.id=:id AND '.$filter['where']);
        $s->execute([':id'=>$leadId]+$filter['params']);
        if(!$s->fetchColumn())throw new RuntimeException('Kein Schreibrecht für diesen Lead.',403);
    }
}
