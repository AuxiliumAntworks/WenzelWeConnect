<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\Audit;
use Throwable;
use PDO;
/** Frozen deployed remove body, 2026-10-13; request inputs/redirect represented as arguments/result.
 * The frozen structure implementation avoids current tenant globals in the legacy reference.
 */
final class OfferBlockRemovalReference {
 public static function remove(PDO $pdo,int $actor,int $offerId,int $id):array {
            $removedBlock = [];
            try {
                $rb=$pdo->prepare('SELECT * FROM offer_block_instances WHERE id=:id AND offer_id=:offer_id LIMIT 1');
                $rb->execute([':id'=>$id, ':offer_id'=>$offerId]);
                $removedBlock = $rb->fetch() ?: [];
            } catch (Throwable) { $removedBlock = []; }
            if (OfferServiceGroupPolicy::isGroup($removedBlock)) { return ['action'=>'group_dialog','group_id'=>$id]; }
            if (OfferServiceGroupPolicy::isLegacyGroup($removedBlock) && OfferServiceGroupService::hasAssignedChildren($pdo,$offerId,$id)) {
                $groups=new OfferServiceGroupService($pdo);
                $groups->mutate((int)$actor,$offerId,OfferServiceGroupService::revision($groups->rows($offerId)),'remove_legacy',['group_id'=>$id]);
            } else {
                $stmt=$pdo->prepare('UPDATE offer_block_instances SET is_enabled=0, updated_by=:uid, updated_at=NOW() WHERE id=:id AND offer_id=:offer_id');
                $stmt->execute([':uid'=>$actor, ':id'=>$id, ':offer_id'=>$offerId]);
            }
    
            // Kontakt-Child aus dem Kontakt-Gesamtbaustein austragen. Dadurch bleibt
            // ein bewusst geloeschter Ansprechpartner-/Auftragskontakt-/Firmenkontakt-
            // Baustein auch nach PDF-Erzeugung entfernt.
            if ($removedBlock && method_exists(\App\Services\OfferBlockEditorRegistry::class, 'isContactPlaceholder') && \App\Services\OfferBlockEditorRegistry::isContactPlaceholder($removedBlock)) {
                try {
                    $groupStmt=$pdo->prepare('SELECT id,data_json FROM offer_block_instances WHERE offer_id=:offer_id AND block_code="wenzel.contact_group" AND is_enabled=1 ORDER BY id DESC LIMIT 1');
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
                        $source=\App\Services\OfferContactBlockService::placeholderSource($removedBlock, \App\Services\OfferBlockDataService::effectiveInstanceData($removedBlock));
                        $suppressed=(array)($data['contact_child_suppressed_sources'] ?? []);
                        if ($source !== '' && !in_array($source, $suppressed, true)) { $suppressed[]=$source; }
                        $data['contact_child_suppressed_sources']=array_values($suppressed);
                        $pdo->prepare('UPDATE offer_block_instances SET data_json=:j, updated_at=NOW() WHERE id=:id')->execute([':j'=>json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES), ':id'=>(int)$group['id']]);
                    }
                } catch (Throwable $e) { error_log('contact child remove marker failed: '.$e->getMessage()); }
            }
    
            \App\Services\OfferAutomaticStructureReference::applyAuto($pdo, $offerId, false);
            Audit::log('offer.block.removed', $actor, 'offer', (string)$offerId, ['instance_id'=>$id, 'block_code'=>(string)($removedBlock['block_code'] ?? '')]);

 return ['action'=>'removed','instance_id'=>$id];
 }
}
