<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use RuntimeException;
use App\Core\Audit;
use App\Core\DatabaseSchema;

final class OfferCloneService
{
    public static function baseNumber(string $offerNumber): string {
        $offerNumber = trim($offerNumber);
        $base = preg_replace('/-V\d+$/i', '', $offerNumber);
        return trim((string)$base) !== '' ? trim((string)$base) : $offerNumber;
    }

    public static function create(PDO $pdo, int $sourceId, ?int $actorId, string $mode = 'version', ?int $tenantId = null): int {
        \App\Tenancy\LegacyOfferAccess::requireContext($tenantId);
        if($tenantId!==null)(new \App\Tenancy\TenantOfferAccess($pdo))->sameTenantSource((int)$actorId,$tenantId,$sourceId,$mode==='duplicate'?'duplicate':'version.create');
        \App\Services\OfferCustomerContactService::ensureSchema($pdo);
        $st=$pdo->prepare('SELECT * FROM offers WHERE id=:id LIMIT 1');
        $st->execute([':id'=>$sourceId]);
        $src=$st->fetch();
        if(!$src){ throw new RuntimeException('Ursprungsangebot nicht gefunden.'); }
        $cols = DatabaseSchema::columns($pdo, 'offers');
        $hasVersionSchema = isset($cols['version_root_id'], $cols['version_number'], $cols['source_offer_id']);
        if ($mode === 'version' && !$hasVersionSchema) {
            throw new RuntimeException('Die Migration 177_offer_version_families.sql wurde noch nicht ausgeführt.');
        }

        $ownershipTenantId=\App\Tenancy\OfferTenantOwnershipService::forCreate($pdo,$tenantId,(int)($src['tenant_id']??0));
        $data=$ownershipTenantId===null?[]:['tenant_id'=>$ownershipTenantId];
        $copyCols = ['service_sections_version','valid_from','valid_until_revocable','expected_revenue','expected_revenue_period','closing_probability','booking_fallback_text','contact_pdf_roles_json','offer_company_id','customer_id','customer_address_id','customer_contact_id','template_id','creation_template_id','project_name','currency','internal_note','customer_note','load_securing_mode','load_securing_requirements','show_load_securing','customer_reminder_days','sales_reminder_days'];
        foreach ($copyCols as $c) { if (isset($cols[$c])) { $data[$c]=$src[$c] ?? null; } }
        // Nutzerentscheidung 10.11.2026: Neue Version übernimmt die Zahlungsbedingungs-Übersteuerung, eine Kopie nicht.
        if ($mode === 'version') {
            foreach (OfferPaymentTermsService::OVERRIDE_COLUMNS as $c) { if (isset($cols[$c])) { $data[$c]=$src[$c] ?? null; } }
            // Nutzerentscheidung 25.11.2026: Zusatztext-Übersteuerung wie die Zahlungsübersteuerung (Version ja, Kopie nein).
            foreach (OfferPaymentNoteOverride::COLUMNS as $c) { if (isset($cols[$c])) { $data[$c]=$src[$c] ?? null; } }
        }
        $data['title']=trim((string)($src['title'] ?? '')) . ($mode === 'duplicate' ? ' · Kopie' : '');
        if (isset($cols['status'])) { $data['status']='draft'; }
        if (isset($cols['approval_status'])) { $data['approval_status']='not_requested'; }
        if (isset($cols['offer_date'])) { $data['offer_date']=date('Y-m-d'); }
        if (isset($cols['valid_until'])) { $data['valid_until']=date('Y-m-d', strtotime('+'.($tenantId===null?(int)OfferSettingStore::get($pdo, 'default_validity_days','14'):(int)(new \App\Tenancy\TenantOfferNumberingSettings($pdo))->defaults($tenantId)['default_validity_days']).' days')); }
        if (isset($cols['created_by'])) { $data['created_by']=$actorId; }
        if (isset($cols['updated_by'])) { $data['updated_by']=$actorId; }

        $startedTransaction = false;
        if (!$pdo->inTransaction()) {
            $pdo->beginTransaction();
            $startedTransaction = true;
        }

        try {
            if ($mode === 'duplicate') {
                $companyPrefix = null;
                if (!empty($src['offer_company_id'])) {
                    $company = \App\Services\OfferCompanyService::find($pdo, (int)$src['offer_company_id']);
                    $companyPrefix = $company ? (string)$company['number_prefix'] : null;
                }
                $newNo = $tenantId===null?\App\Services\OfferNumberService::reserve($pdo, $companyPrefix):\App\Tenancy\TenantNumberService::reserve($pdo,$tenantId,'offers');
                if ($hasVersionSchema) {
                    $data['version_root_id'] = null;
                    $data['version_number'] = 1;
                    $data['source_offer_id'] = $sourceId;
                }
            } else {
                $rootId = (int)($src['version_root_id'] ?? 0);
                if ($rootId <= 0) { $rootId = $sourceId; }

                $rootStmt = $pdo->prepare('SELECT id, offer_number, version_number FROM offers WHERE id=:id FOR UPDATE');
                $rootStmt->execute([':id'=>$rootId]);
                $root = $rootStmt->fetch();
                if (!$root) { throw new RuntimeException('Basisangebot der Versionsfamilie wurde nicht gefunden.'); }

                // Das ursprüngliche Angebot wird beim ersten Versionsvorgang als Version 1 markiert.
                $pdo->prepare('UPDATE offers SET version_root_id=:root_id, version_number=CASE WHEN COALESCE(version_number,0)<1 THEN 1 ELSE version_number END WHERE id=:id')
                    ->execute([':root_id'=>$rootId, ':id'=>$rootId]);

                $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(version_number),1) FROM offers WHERE (id=:root_offer_id OR version_root_id=:family_root_id)'.($tenantId!==null?' AND tenant_id='.(int)$tenantId:'').' FOR UPDATE');
                $maxStmt->execute([':root_offer_id'=>$rootId, ':family_root_id'=>$rootId]);
                $nextVersion = max(2, (int)$maxStmt->fetchColumn() + 1);
                $baseNumber = \App\Services\OfferCloneService::baseNumber((string)($root['offer_number'] ?? $src['offer_number'] ?? ''));
                if ($baseNumber === '') { throw new RuntimeException('Basis-Angebotsnummer ist leer.'); }

                do {
                    $newNo = $baseNumber.'-V'.$nextVersion;
                    $exists = $pdo->prepare('SELECT COUNT(*) FROM offers WHERE offer_number=:offer_number');
                    $exists->execute([':offer_number'=>$newNo]);
                    if ((int)$exists->fetchColumn() === 0) { break; }
                    $nextVersion++;
                } while ($nextVersion < 1000);

                $data['version_root_id'] = $rootId;
                $data['version_number'] = $nextVersion;
                $data['source_offer_id'] = $sourceId;
            }

            $data['offer_number']=$newNo;
            $keys=array_values(array_intersect(array_keys($data), array_keys($cols)));
            $keys[]='created_at'; $keys[]='updated_at';
            $colSql=[]; $valSql=[]; $params=[];
            foreach($keys as $k){ $colSql[]='`'.$k.'`'; if($k==='created_at'||$k==='updated_at'){ $valSql[]='NOW()'; } else { $valSql[]=':'.$k; $params[':'.$k]=$data[$k]; } }

            $pdo->prepare('INSERT INTO offers ('.implode(',',$colSql).') VALUES ('.implode(',',$valSql).')')->execute($params);

            $resolve=$pdo->prepare('SELECT id FROM offers WHERE offer_number=:offer_number LIMIT 1');
            $resolve->execute([':offer_number'=>$newNo]);
            $newId=(int)$resolve->fetchColumn();
            if ($newId<=0) { throw new RuntimeException('Neues Angebot wurde angelegt, seine ID konnte aber nicht ermittelt werden.'); }

            if ($tenantId === null && \App\Tenancy\OfferCreatorRegistration::available($pdo)) {
                \App\Tenancy\OfferCreatorRegistration::register($pdo, (int)$ownershipTenantId, $newId, (int)$actorId);
            }

            if($tenantId===null)SalesAssignmentService::fromOfferForm($pdo, $newId, (int)($src['customer_id'] ?? 0), [], false, true);
            if ($tenantId === null && $mode === 'version') {
                OfferDispatcherCloneService::copy($pdo, $sourceId, $newId);
            }

            if (DatabaseSchema::tableExists($pdo, 'offer_customer_contacts')) {
                $copyCustomerContacts = $pdo->prepare('INSERT INTO offer_customer_contacts
                    (offer_id, customer_contact_id, is_primary, receive_email, sort_order, created_at, updated_at)
                    SELECT :new_offer_id, customer_contact_id, is_primary, receive_email, sort_order, NOW(), NOW()
                    FROM offer_customer_contacts WHERE offer_id=:source_offer_id');
                $copyCustomerContacts->execute([':new_offer_id'=>$newId, ':source_offer_id'=>$sourceId]);
            }

            $blockMap=[];
            if (DatabaseSchema::tableExists($pdo,'offer_block_instances')) {
                $biCols = DatabaseSchema::columns($pdo,'offer_block_instances');
                $rows=$pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=:id ORDER BY sort_order,id');
                $rows->execute([':id'=>$sourceId]);
                foreach($rows->fetchAll() as $r){
                    $copy=[];
                    foreach(['structure_fixed_area_key','block_id','block_code','group_code','display_number','document_sort_order','title','content','data_json','page_hint','sort_order','is_enabled','edit_status','required_hint','sector_code','text_align','page_break_mode','service_group_kind','service_group_id','service_group_order','service_group_terms','service_group_deleted_token'] as $c){ if(isset($biCols[$c])){ $copy[$c]=$r[$c] ?? null; } }
                    if($tenantId!==null){$copy=$r;unset($copy['id']);}
                    $copy['offer_id']=$newId;
                    if(isset($biCols['created_by'])){ $copy['created_by']=$actorId; }
                    if(isset($biCols['updated_by'])){ $copy['updated_by']=$actorId; }
                    $k2=array_values(array_intersect(array_keys($copy), array_keys($biCols)));
                    $k2=array_values(array_diff($k2,['created_at','updated_at']));$k2[]='created_at'; $k2[]='updated_at';
                    $csql=[];$vsql=[];$p2=[];
                    foreach($k2 as $k){ $csql[]='`'.$k.'`'; if($k==='created_at'||$k==='updated_at'){ $vsql[]='NOW()'; } else { $vsql[]=':'.$k; $p2[':'.$k]=$copy[$k]; } }
                    $pdo->prepare('INSERT INTO offer_block_instances ('.implode(',',$csql).') VALUES ('.implode(',',$vsql).')')->execute($p2);
                    $blockMap[(int)$r['id']]=(int)(method_exists($pdo,'lastInsertIdForTable')?$pdo->lastInsertIdForTable('offer_block_instances'):$pdo->lastInsertId());
                }
            }

            OfferServiceGroupService::remapClonedGroups($pdo,$newId,$blockMap);
            if($tenantId!==null)(new \App\Tenancy\TenantOfferCloneChildren($pdo))->copy($tenantId,$sourceId,$newId,$blockMap,(int)$actorId);
            else OfferFreightCloneService::copy($pdo,$sourceId,$newId,$blockMap,$actorId);
            // Nutzerauftrag 23.11.2026: die Kopie erhält eigene Frachtmatrizen (Matrix nur im jeweiligen Angebot).
            FreightMatrixOwnership::detachCopiedOffer($pdo,$newId,array_values($blockMap),$actorId);
            if ($startedTransaction) { $pdo->commit(); }
        } catch (Throwable $e) {
            if ($startedTransaction && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }

        Audit::log($mode === 'duplicate' ? 'offer.duplicated' : 'offer.version.created', $actorId, 'offer', (string)$newId, [
            'source_id'=>$sourceId,
            'offer_number'=>$newNo,
            'version_number'=>$mode === 'version' ? (int)($data['version_number'] ?? 1) : 1,
            'version_root_id'=>$mode === 'version' ? (int)($data['version_root_id'] ?? 0) : null,
        ]);
        if($tenantId===null)CustomerActivityNotificationService::notify($pdo,'customer_offer_created',$newId,$actorId);
        return $newId;
    }
}
