<?php
declare(strict_types=1);
namespace App\Tenancy;

use PDO;

/** Existing removal side effects, shared by individual blocks and legacy headings. */
final class TenantOfferBlockRemovalEffects
{
    public function __construct(private readonly PDO $pdo) {}

    /** Caller owns the authorized write transaction and its final commit/rollback. */
    public function applyInTransaction(int $actor,int $tenant,int $offerId,array $removedBlock,array $request): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Removal effects require an active transaction.');
        $access=new TenantOfferServiceGroupAccess($this->pdo,$tenant);
        $access->authorize($actor,$offerId);
        if((int)($removedBlock['offer_id']??0)!==$offerId || (int)($removedBlock['id']??0)<1) {
            throw new \DomainException('Baustein gehört nicht zum Angebot.');
        }
        $pdo=$this->pdo;$id=(int)$removedBlock['id'];
        if (\App\Services\OfferBlockEditorRegistry::isContactPlaceholder($removedBlock)) {
            $groupStmt=$pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND is_enabled=1 ORDER BY id DESC LIMIT 1 FOR UPDATE');
            $groupStmt->execute([':offer_id'=>$offerId]);
            $group=$groupStmt->fetch() ?: [];
            if ($group) {
                $data=json_decode((string)($group['data_json'] ?? ''), true);
                if (!is_array($data)) { $data=[]; }
                $data['editor']='contact_group';
                $data['loaded_from_block']=true;
                $oldIds=(array)($data['contact_child_ids'] ?? []);
                $data['contact_child_ids']=array_values(array_filter(array_map('intval', $oldIds), static fn(int $childId): bool => $childId > 0 && $childId !== $id));
                $data['contact_child_ids_touched']=true;
                $source=\App\Services\OfferContactBlockService::placeholderSource($removedBlock, \App\Services\OfferContactBlockService::pdfData($removedBlock));
                $suppressed=(array)($data['contact_child_suppressed_sources'] ?? []);
                if ($source !== '' && !in_array($source, $suppressed, true)) { $suppressed[]=$source; }
                $data['contact_child_suppressed_sources']=array_values($suppressed);
                $pdo->prepare('UPDATE offer_block_instances SET data_json=:j, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id')->execute([':j'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ':id'=>(int)$group['id'], ':offer_id'=>$offerId]);
            }
        }
        (new \App\Tenancy\TenantOfferAutomaticStructure($pdo))->applyInTransaction($actor,$tenant,$offerId);
        // Unlike the legacy best-effort global logger, failure must roll back the complete operation.
        // The legacy GET path has no POST snapshot pending for Audit::finalizePendingFor().
        // Existing AuditedPDO mutation logging continues on this same connection.
        $pdo->prepare('INSERT INTO audit_logs (user_id,event_type,entity_type,entity_id,ip_address,user_agent,message,new_data,created_at) VALUES (?,?,?,?,?,?,NULL,?,NOW())')
            ->execute([$actor,'offer.block.removed','offer',(string)$offerId,$request['ip'],$request['user_agent'],
                json_encode(['instance_id'=>$id,'block_code'=>(string)($removedBlock['block_code']??'')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        $access->authorize($actor,$offerId);
    }
}
