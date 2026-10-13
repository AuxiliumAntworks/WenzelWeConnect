<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\{OfferEditLockService,OfferStructureLayout};
use PDO;

/** Existing automatic numbering/order and warehouse-parent repair within one authorized offer. */
final class TenantOfferAutomaticStructure
{
    public function __construct(private readonly PDO $pdo) {}

    public function apply(int $actor,int $tenant,int $offerId): void
    {
        if(!OfferReadMode::enabled())throw new \DomainException('Mandanten-Angebotsbetrieb ist nicht freigegeben.');
        if($this->pdo->inTransaction())throw new \LogicException('Automatic structure owns its transaction.');
        $pdo=$this->pdo;
        $pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $pdo->beginTransaction();
        try {
            $access=new TenantOfferAccess($pdo);
            $offer=$access->offer($actor,$tenant,$offerId,'edit',true);
            if(OfferEditLockService::isLocked($offer)){$pdo->commit();return;}
            $stmt = $pdo->prepare('SELECT
                    obi.*,
                    obi.document_sort_order, obi.sort_order,
                    obi.structure_area, obi.structure_parent_id, obi.structure_manual_order,
                    COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS group_code,
                    COALESCE(NULLIF(obi.group_code, ""), NULLIF(ob.group_code, "")) AS resolved_group_code,
                    ob.code AS library_code, ob.code AS block_code, ob.structure_area_key AS library_structure_area_key, ob.default_display_number AS library_default_display_number,
                    ob.default_data_json AS library_default_data_json, ob.default_text_align, ob.config_json, ob.block_type, ob.name AS library_name
                FROM offer_block_instances obi
                LEFT JOIN offer_blocks ob ON ob.id=obi.block_id
                WHERE obi.offer_id=:offer_id AND obi.is_enabled=1 FOR UPDATE');
            $stmt->execute([':offer_id'=>$offerId]);
            $blocks=$stmt->fetchAll(PDO::FETCH_ASSOC);

            if(!$blocks){$pdo->commit();return;}
            // Explicit service membership/order must remain untouched, as in the
            // currently deployed structure service. Only enabled instances count here.
            if(\App\Services\OfferServiceGroupLayout::hasGroups($blocks)){$pdo->commit();return;}
            $resources=new TenantOfferResources($pdo);
            foreach($blocks as $block)if((int)($block['block_id']??0)>0)$resources->require($tenant,'block',(int)$block['block_id']);
            $rules=(new TenantOfferStructureRules($pdo))->capture($tenant);
            $layout=new OfferStructureLayout($rules);
            foreach($blocks as $block){
                $area=$layout->area($block);
                if(!isset($rules[$area]))throw new \DomainException('Strukturregel für diesen Angebotsbereich ist nicht freigegeben.');
            }
            $numberForArea=static function(string $area)use($layout):string {
                $rule=$layout->rule($area);
                if((int)($rule['numbering_enabled']??1)!==1)return '';
                $number=(int)($rule['sort_order']??0);
                return $number>0?(string)$number:'';
            };
            /*
             * v1063: Kanonische Parent-Reparatur für Lagerlogistik.
             * Historische/fehlerhaft angelegte Instanzen können trotz korrekter
             * structure_area_key-Zuordnung ohne structure_parent_id gespeichert sein.
             * Dann erscheinen sie in der Angebotsübersicht vor dem Logistik-Überbaustein
             * und ohne Nummer. Vor dem allgemeinen Strukturaufbau wird deshalb die
             * konkrete Parent-Instanz aus den vorhandenen logistics_container-Blöcken
             * ermittelt und dauerhaft gespeichert.
             */
            $logisticsParents = [];
            foreach ($blocks as $candidate) {
                if ($layout->area($candidate) === 'logistics_container') {
                    $logisticsParents[] = $candidate;
                }
            }
            if ($logisticsParents) {
                $repair = $pdo->prepare('UPDATE offer_block_instances SET structure_area=:area, structure_parent_id=:parent_id, group_code=:group_code, updated_at=NOW() WHERE offer_id=:offer_id AND id=:id AND is_enabled=1');
                foreach ($blocks as &$candidate) {
                    if ($layout->area($candidate) !== 'warehouse_logistics') { continue; }
    
                    $currentParentId = (int)($candidate['structure_parent_id'] ?? 0);
                    $validParent = false;
                    foreach ($logisticsParents as $parentCandidate) {
                        if ((int)($parentCandidate['id'] ?? 0) === $currentParentId) {
                            $validParent = true;
                            break;
                        }
                    }
                    if ($validParent) { continue; }
    
                    $childPos = (int)($candidate['structure_manual_order'] ?? $candidate['document_sort_order'] ?? $candidate['sort_order'] ?? $candidate['id'] ?? 0);
                    $chosenParent = null;
                    $bestBefore = PHP_INT_MIN;
                    foreach ($logisticsParents as $parentCandidate) {
                        $parentPos = (int)($parentCandidate['structure_manual_order'] ?? $parentCandidate['document_sort_order'] ?? $parentCandidate['sort_order'] ?? $parentCandidate['id'] ?? 0);
                        if ($parentPos <= $childPos && $parentPos >= $bestBefore) {
                            $bestBefore = $parentPos;
                            $chosenParent = $parentCandidate;
                        }
                    }
                    if ($chosenParent === null) {
                        $bestAfter = PHP_INT_MAX;
                        foreach ($logisticsParents as $parentCandidate) {
                            $parentPos = (int)($parentCandidate['structure_manual_order'] ?? $parentCandidate['document_sort_order'] ?? $parentCandidate['sort_order'] ?? $parentCandidate['id'] ?? 0);
                            if ($parentPos >= $childPos && $parentPos < $bestAfter) {
                                $bestAfter = $parentPos;
                                $chosenParent = $parentCandidate;
                            }
                        }
                    }
                    if ($chosenParent === null) { $chosenParent = $logisticsParents[0]; }
    
                    $parentId = (int)($chosenParent['id'] ?? 0);
                    if ($parentId <= 0) { continue; }
                    $canonicalGroup = trim((string)($candidate['resolved_group_code'] ?? ''));
                    if ($canonicalGroup === '' || $canonicalGroup === 'cover') { $canonicalGroup = 'logistics_services'; }
                    $repair->execute([
                        ':area'=>'warehouse_logistics',
                        ':parent_id'=>$parentId,
                        ':group_code'=>$canonicalGroup,
                        ':offer_id'=>$offerId,
                        ':id'=>(int)$candidate['id'],
                    ]);
                    $candidate['structure_area'] = 'warehouse_logistics';
                    $candidate['structure_parent_id'] = $parentId;
                    $candidate['group_code'] = $canonicalGroup;
                    $candidate['resolved_group_code'] = $canonicalGroup;
                }
                unset($candidate);
            }
    
            $units = $layout->units($blocks);
    
            // Sicherheitsnetz: Jeder aktive Baustein muss genau einmal in der linearen Struktur vorkommen.
            // So bleiben keine alten display_number-Werte stehen, die Doppelnummern oder Lücken erzeugen.
            $seen = [];
            foreach ($units as $unit) {
                $pid = (int)($unit['parent']['id'] ?? 0);
                if ($pid > 0) { $seen[$pid] = true; }
                foreach ((array)($unit['children'] ?? []) as $child) {
                    $cid = (int)($child['id'] ?? 0);
                    if ($cid > 0) { $seen[$cid] = true; }
                }
            }
            foreach ($layout->sortBlocks($blocks) as $block) {
                $id = (int)($block['id'] ?? 0);
                if ($id > 0 && !isset($seen[$id])) {
                    // Zusatzleistungen dürfen fachlich niemals als eigener Hauptpunkt
                    // erscheinen. Ohne sichtbaren Logistik-Überbaustein bleiben sie
                    // unnummeriert, bis sie einer Logistikleistung zugeordnet werden.
                    if ($layout->area($block) === 'road_additional') {
                        $seen[$id] = true;
                        continue;
                    }
                    $units[] = ['parent'=>$block, 'children'=>[], 'area'=>$layout->area($block)];
                    $seen[$id] = true;
                }
            }
    
            // Die unter /system/settings/offer-structure gepflegte Strukturnummer ist
            // zugleich die sichtbare Bausteinnummer im Angebot. So bleiben bewusst
            // gesetzte Lücken (z. B. 510 und 530 ohne 520) auch im Angebot erhalten.
            $numbers = [];
            foreach ($units as $unit) {
                $parent = (array)($unit['parent'] ?? []);
                $parentId = (int)($parent['id'] ?? 0);
                if ($parentId <= 0) { continue; }
                $area = $layout->area($parent);
                if ($area === 'front' || \App\Services\OfferBlockNumberingService::isExempt($parent)) {
                    $numbers[$parentId] = '';
                    continue;
                }
                $numbers[$parentId] = $numberForArea($area);
                foreach ((array)($unit['children'] ?? []) as $child) {
                    $childId = (int)($child['id'] ?? 0);
                    if ($childId <= 0) { continue; }
                    $childArea = $layout->area($child);
                    $numbers[$childId] = \App\Services\OfferBlockNumberingService::isExempt($child)
                        ? ''
                        : $numberForArea($childArea);
                }
            }
    
            // Alte Nummern zuerst löschen. Dadurch können niemals Restnummern wie doppelte 3 oder Sprung auf 12 bleiben.
            $pdo->prepare('UPDATE offer_block_instances SET display_number="" WHERE offer_id=:offer_id AND is_enabled=1')
                ->execute([':offer_id'=>$offerId]);
    
            $position = 1;
            foreach ($units as $unit) {
                $parentId = (int)($unit['parent']['id'] ?? 0);
                $entries = [['row'=>(array)$unit['parent'], 'parent_id'=>null]];
                foreach ((array)($unit['children'] ?? []) as $child) {
                    $entries[] = ['row'=>(array)$child, 'parent_id'=>$parentId > 0 ? $parentId : null];
                }
                foreach ($entries as $entry) {
                    $block = $entry['row'];
                    $id = (int)($block['id'] ?? 0);
                    if ($id <= 0) { continue; }
                    $set = ['updated_at=NOW()', 'structure_area=:structure_area', 'structure_parent_id=:structure_parent_id'];
                    $params = [
                        ':id'=>$id, ':offer_id'=>$offerId,
                        ':structure_area'=>$layout->area($block),
                        ':structure_parent_id'=>$entry['parent_id'],
                    ];
                    $set[]='structure_manual_order=:structure_manual_order';
                    $params[':structure_manual_order']=$position*10;
                    $set[]='updated_by=:uid'; $params[':uid']=$actor;
                    $set[]='group_code=:group_code'; $params[':group_code']=trim((string)($block['resolved_group_code'] ?? $block['group_code'] ?? '')) ?: null;
                    $set[]='display_number=:display_number'; $params[':display_number']=(string)($numbers[$id] ?? '');
                    $set[]='document_sort_order=:document_sort_order'; $params[':document_sort_order']=$position*10;
                    $set[]='sort_order=:sort_order'; $params[':sort_order']=$position*10;
                    $pdo->prepare('UPDATE offer_block_instances SET '.implode(', ', $set).' WHERE id=:id AND offer_id=:offer_id AND is_enabled=1')->execute($params);
                    $position++;
                }
            }

            $access->offer($actor,$tenant,$offerId,'edit',true);
            $pdo->commit();
        }catch(\Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
    }

}
