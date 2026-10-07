<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadMicrosoftBindings,LeadRecordAccess};
use PDO;
use RuntimeException;

/** Every inbox action retains the imported source tenant and exact account. */
final class LeadOutlookInboxAccess
{
    public function __construct(private readonly PDO $pdo,public readonly int $user,public readonly ?LeadRecordAccess $access) {}

    public function filter(string $alias='i',bool $personal=true): array
    {
        if(!in_array($alias,['i','lead_outlook_inbox'],true))throw new \InvalidArgumentException('Ungültiger Posteingangsbezug.');
        $owner=$alias.'.user_id=:inbox_user';
        $params=[':inbox_user'=>$this->user];
        if($this->access && !$personal){
            $owner='('.$owner.' OR EXISTS(SELECT 1 FROM users u WHERE u.id=:inbox_actor AND '.\App\Auth\SysadminAccess::USER_SQL.'))';
            $params[':inbox_actor']=$this->access->actor;
        }
        return ['sql'=>$owner.($this->access?' AND '.$alias.'.tenant_id=:inbox_tenant AND '.$alias.'.binding_id>0':''),'params'=>$params+($this->access?[':inbox_tenant'=>$this->access->tenant]:[])];
    }

    public function item(int $id,bool $write=false): array
    {
        if($write && !$this->pdo->inTransaction())throw new \LogicException('Importänderung benötigt eine Transaktion.');
        if($this->access && !$this->access->allowed($write))throw new RuntimeException('Kein Zugriff auf Outlook-Einträge dieses Mandanten.',403);
        $filter=$this->filter(personal:false);
        $s=$this->pdo->prepare('SELECT i.* FROM lead_outlook_inbox i WHERE i.id=:id AND '.$filter['sql'].($write?' FOR UPDATE':''));
        $s->execute([':id'=>$id]+$filter['params']);
        $row=$s->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Outlook-Eintrag nicht gefunden oder nicht Ihrem Benutzer zugeordnet.',404);
        if($this->access && $write) {
            $binding=(new LeadMicrosoftBindings($this->pdo))->requireBinding((int)$row['binding_id'],$this->access->tenant,(int)$row['user_id'],'appointments');
            if($binding['source_id']!==$row['calendar_id'])throw new RuntimeException('Outlook-Eintrag und Kalenderzuordnung stimmen nicht überein.');
        }
        return $row;
    }

    public function currentBinding(): int
    {
        return $this->access?(int)(new LeadMicrosoftBindings($this->pdo))->current($this->user,$this->access->tenant,'appointments')['id']:0;
    }

    public function ignore(int $id): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->item($id,true);
            $this->pdo->prepare('UPDATE lead_outlook_inbox SET status="ignored",ignored_at=NOW(),updated_at=NOW() WHERE id=? AND status="pending"')->execute([$id]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
