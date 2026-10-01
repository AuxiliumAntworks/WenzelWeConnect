<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use InvalidArgumentException;

/** Read-only projection; technical request keys and document manifests stay private. */
final class TenantTenderApprovalHistory
{
    public const PAGE_SIZE=10;
    public function __construct(private PDO $pdo,private string $root) {}
    public function page(int $actor,int $tenant,int $tender,int $page=1): array
    {
        if($page<1||$page>100000)throw new InvalidArgumentException('Ungültige Verlaufsseite.');
        $ownsTransaction=!$this->pdo->inTransaction();
        if($ownsTransaction){$this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();}
        try{
            (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
            $s=$this->pdo->prepare('SELECT COUNT(*) FROM tenant_tender_approvals WHERE tenant_id=? AND tender_id=?');$s->execute([$tenant,$tender]);$count=(int)$s->fetchColumn();
            $s=$this->pdo->prepare('SELECT a.id,a.mode,a.status,a.created_at,a.completed_at,u.name AS requested_by_name FROM tenant_tender_approvals a LEFT JOIN users u ON u.id=a.requested_by WHERE a.tenant_id=? AND a.tender_id=? ORDER BY a.id DESC LIMIT '.self::PAGE_SIZE.' OFFSET '.(($page-1)*self::PAGE_SIZE));$s->execute([$tenant,$tender]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
            if($rows){
                $ids=array_map('intval',array_column($rows,'id'));$placeholders=implode(',',array_fill(0,count($ids),'?'));
                $s=$this->pdo->prepare('SELECT d.approval_id,d.user_id,d.status,d.note,d.decided_at,u.name FROM tenant_tender_approval_decisions d JOIN tenant_tender_approvals a ON a.id=d.approval_id LEFT JOIN users u ON u.id=d.user_id WHERE a.tenant_id=? AND a.tender_id=? AND a.id IN ('.$placeholders.') ORDER BY d.approval_id DESC,d.user_id');$s->execute([$tenant,$tender,...$ids]);
                $decisions=[];foreach($s->fetchAll(PDO::FETCH_ASSOC) as $decision){$round=(int)$decision['approval_id'];unset($decision['approval_id']);$decisions[$round][]=$decision;}
                foreach($rows as &$row){
                    $row['decisions']=$decisions[(int)$row['id']]??[];
                    $reopened=(new TenantTenderReopen($this->pdo,$this->root))->record($tenant,$tender,(int)$row['id']);
                    if($reopened){$row['status']='withdrawn';$row['reopened']=$reopened;}
        $stopped=(new TenantTenderParticipation($this->pdo))->record($tenant,$tender,(int)$row['id']);
        if($stopped){$row['status']='stopped';$row['stopped']=$stopped;}
                }unset($row);
            }
            if($ownsTransaction)$this->pdo->commit();
            return ['count'=>$count,'rows'=>$rows,'page'=>$page,'page_size'=>self::PAGE_SIZE];
        }catch(\Throwable $error){if($ownsTransaction&&$this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }
}
