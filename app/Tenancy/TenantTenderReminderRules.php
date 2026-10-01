<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use App\Services\TenderReminderService;

final class TenantTenderReminderRules
{
    public const FIELDS=['reminder_kind','title','offset_value','offset_unit','recipient_mode','status_code'];
    public function __construct(private PDO $pdo) {}
    public static function version(array $row): string
    {
        $values=[];foreach(['id',...self::FIELDS] as $field)$values[$field]=(string)($row[$field]??'');
        return hash('sha256',json_encode($values,JSON_THROW_ON_ERROR));
    }
    public function save(int $actor,int $tenant,int $tender,int $id,string $expected,string $request,array $input,bool $delete=false): int
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request)||$id<0)throw new \InvalidArgumentException('Ungültiger Formularbezug.');
        $values=[];foreach(self::FIELDS as $field){$v=$input[$field]??'';if(!is_scalar($v))throw new \InvalidArgumentException('Ungültige Eingabe.');$values[$field]=trim((string)$v);}
        if(!$delete){
            if(!isset(TenderReminderService::generalReminderKinds()[$values['reminder_kind']])||!isset(TenderReminderService::generalReminderUnits()[$values['offset_unit']])||!isset(TenderReminderService::generalReminderRecipients()[$values['recipient_mode']])||!in_array($values['status_code'],['active','inactive'],true)||!ctype_digit($values['offset_value'])||(int)$values['offset_value']>365||mb_strlen($values['title'])>190)throw new \InvalidArgumentException('Ungültige Reminder-Einstellung.');
            $values['title']=$values['title']?:TenderReminderService::generalReminderKindLabel($values['reminder_kind']);
        }
        $payload=json_encode([$tender,$id,$expected,$delete,$values],JSON_THROW_ON_ERROR);
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            $workspace=new TenantTenderWorkspace($this->pdo);$workspace->requireWrite($actor,$tenant);$workspace->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare("SELECT old_data,new_data FROM tenant_tender_write_audit WHERE tenant_id=? AND actor_id=? AND request_key=? AND operation='reminder'");$s->execute([$tenant,$actor,$request]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if($prior['new_data']!==$payload)throw new PermissionConflict('Formular bereits anders verwendet.');$this->pdo->commit();return (int)json_decode($prior['old_data'],true)['reminder_id'];}
            $s=$this->pdo->prepare('SELECT * FROM tender_general_reminders WHERE tender_id=? AND id=? FOR UPDATE');$s->execute([$tender,$id]);$old=$s->fetch(PDO::FETCH_ASSOC);
            if($id&&(!$old||!hash_equals(self::version($old),$expected)))throw new PermissionConflict('Reminder wurde geändert. Bitte neu laden.');
            if(!$id&&($delete||$expected!==''))throw new \InvalidArgumentException('Ungültiger Reminder.');
            if($delete){$this->pdo->prepare('DELETE FROM tender_general_reminders WHERE tender_id=? AND id=?')->execute([$tender,$id]);}
            elseif($id){$reset=false;foreach(['reminder_kind','offset_value','offset_unit','recipient_mode'] as $field)if((string)$old[$field]!==$values[$field])$reset=true;
                $s=$this->pdo->prepare('UPDATE tender_general_reminders SET '.implode(',',array_map(fn($f)=>$f.'=?',self::FIELDS)).($reset?',last_sent_at=NULL':'').',updated_by=?,updated_at=NOW() WHERE tender_id=? AND id=?');$s->execute([...array_values($values),$actor,$tender,$id]);}
            else{$s=$this->pdo->prepare('INSERT INTO tender_general_reminders(tender_id,'.implode(',',self::FIELDS).',created_by,updated_by,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,NOW(),NOW())');$s->execute([$tender,...array_values($values),$actor,$actor]);$id=(int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable('tender_general_reminders'):$this->pdo->lastInsertId());}
            $s=$this->pdo->prepare("INSERT INTO tenant_tender_write_audit(tenant_id,tender_id,actor_id,request_key,operation,old_data,new_data) VALUES(?,?,?,?,'reminder',?,?)");$s->execute([$tenant,$tender,$actor,$request,json_encode(['reminder_id'=>$id,'previous'=>$old],JSON_THROW_ON_ERROR),$payload]);
            $this->pdo->commit();return $id;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
}
