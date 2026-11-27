<?php
declare(strict_types=1);
namespace App\Services;

use App\Auth\SysadminAccess;
use App\Core\DatabaseSchema;
use DomainException;
use PDO;
use Throwable;

/** Additive mutations. No existing instance content is reconstructed from catalogs. */
final class OfferServiceGroupService
{
    public function __construct(private readonly PDO $pdo) {}

    public function rows(int $offer): array
    {
        $s=$this->pdo->prepare('SELECT * FROM offer_block_instances WHERE offer_id=? ORDER BY id');
        $s->execute([$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function revision(array $rows): string
    {
        return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    }

    public function authorize(int $actor,int $offer,bool $write=false): array
    {
        \App\Tenancy\LegacyOfferAccess::requireLegacy();
        $this->authorizeActor($actor,$write);
        $s=$this->pdo->prepare('SELECT * FROM offers WHERE id=?'.($write?' FOR UPDATE':''));$s->execute([$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if (!$row || !empty($row['hidden_at'])) throw new DomainException('Angebot nicht verfügbar.');
        if ($write && OfferEditLockService::isLocked($row)) throw new DomainException('Das Angebot ist für die Bearbeitung gesperrt.');
        return $row;
    }

    public function authorizeActor(int $actor,bool $lock=false): void
    {
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $s=$this->pdo->prepare("SELECT status FROM users WHERE id=?".($lock?' FOR UPDATE':''));$s->execute([$actor]);
        if ($s->fetchColumn()!=='active') throw new DomainException('Aktives Benutzerkonto erforderlich.');
        if (SysadminAccess::allows($this->pdo,$actor,$lock)) return;
        // Retain the existing legacy offers.edit permission including its existing superadmin role.
        $s=$this->pdo->prepare("SELECT r.id FROM user_roles ur JOIN roles r ON r.id=ur.role_id
            LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id
            WHERE ur.user_id=? AND (p.code='offers.edit' OR LOWER(r.code)='superadmin')".($lock?' FOR UPDATE':''));
        $s->execute([$actor]);if (!$s->fetchColumn()) throw new DomainException('Keine Berechtigung zum Bearbeiten von Angeboten.');
    }

    public function mutate(int $actor,int $offer,string $revision,string $action,array $input): array
    {
        return $this->mutateInContext($actor,$offer,$revision,$action,$input,null);
    }

    /** Internal tenant entry; HTTP context, CSRF and signed forms belong to the later route adapter. */
    public function mutateForTenant(int $actor,int $tenant,int $offer,string $revision,string $action,array $input): array
    {
        return $this->mutateInContext($actor,$offer,$revision,$action,$input,
            new \App\Tenancy\TenantOfferServiceGroupAccess($this->pdo,$tenant));
    }

    /** Complete existing remove-block branch for legacy headings with assigned children.
     * Internal only: the eventual HTTP adapter must preserve the existing entry and context.
     */
    public function removeLegacyForTenant(int $actor,int $tenant,int $offer,string $revision,int $group,?string $ip=null,?string $userAgent=null): array
    {
        return $this->mutateInContext($actor,$offer,$revision,'remove_legacy',['group_id'=>$group],
            new \App\Tenancy\TenantOfferServiceGroupAccess($this->pdo,$tenant), ['ip'=>$ip,'user_agent'=>$userAgent]);
    }

    private function mutateInContext(int $actor,int $offer,string $revision,string $action,array $input,?\App\Tenancy\TenantOfferServiceGroupAccess $tenantAccess,?array $legacyRemovalAudit=null): array
    {
        if (!OfferServiceGroupPolicy::ready($this->pdo) && !($action==='remove_legacy' && self::hasAssignedChildren($this->pdo,$offer,(int)($input['group_id']??0)))) throw new DomainException('Leistungsgruppen sind noch nicht aktiviert.');
        if ($this->pdo->inTransaction()) throw new \LogicException('Eigene Transaktion erforderlich.');
        if ($tenantAccess) $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        $this->pdo->beginTransaction();
        try {
            $authorizedOffer=$tenantAccess ? $tenantAccess->authorize($actor,$offer) : $this->authorize($actor,$offer,true);
            $s=$this->pdo->prepare('SELECT id FROM offer_block_instances WHERE offer_id=? ORDER BY id FOR UPDATE');$s->execute([$offer]);$s->fetchAll();
            $rows=$this->rows($offer);
            $before=$rows;
            if ($revision==='' || !hash_equals(self::revision($rows),$revision)) throw new DomainException('Das Angebot wurde inzwischen geändert. Bitte neu laden; Ihre Änderung wurde nicht ausgeführt.');
            if (!$rows && in_array($action,['create','template','load_block','copy_group'],true)) {
                OfferBlockInstanceService::ensureDefaults($this->pdo,$offer,$actor);
                $rows=$this->rows($offer);
            }
            $removedLegacy = null;
            if ($legacyRemovalAudit !== null) {
                $removedLegacy = $this->block($rows,(int)$input['group_id']);
                if (!$tenantAccess || $action !== 'remove_legacy' || !OfferServiceGroupPolicy::isLegacyGroup($removedLegacy)
                    || !self::hasAssignedChildren($this->pdo,$offer,(int)$removedLegacy['id'])) {
                    throw new DomainException('Dieser Einstieg benötigt eine bisherige Logistikgruppe mit zugeordneten Bausteinen.');
                }
            }
            $result=match($action) {
                'create'=>$this->createGroup($offer,$actor,$rows,$input),
                'remove_legacy'=>$this->removeLegacyGroup($offer,$actor,$rows,$input),
                'assign'=>$this->assign($offer,$actor,$rows,$input,$tenantAccess ? (int)$authorizedOffer['tenant_id'] : null),
                'move_group'=>$this->moveGroup($offer,$actor,$rows,$input),
                'move_arrow'=>OfferManualOrder::move($this->pdo,$offer,$actor,$rows,$input,$tenantAccess ? (int)$authorizedOffer['tenant_id'] : null),
                'move_drop'=>OfferManualOrder::moveTo($this->pdo,$offer,$actor,$rows,$input,$tenantAccess ? (int)$authorizedOffer['tenant_id'] : null),
                'delete'=>$this->deleteGroup($offer,$actor,$rows,$input),
                'restore'=>$this->restoreGroup($offer,$actor,$rows,$input),
                'template'=>$this->loadTemplate($offer,$actor,$rows,(int)($input['template_id']??0),$input,$tenantAccess ? (int)$authorizedOffer['tenant_id'] : null),
                'load_block'=>$this->loadBlock($offer,$actor,$rows,$input),
                // Nutzerauftrag 10.11.2026: Leistungsgruppe vom Schreibtisch als neue Gruppe ans Ende kopieren.
                'copy_group'=>(new OfferServiceGroupCopy($this->pdo))->copy($actor,$authorizedOffer,(int)($input['source_group_id']??0),
                    $tenantAccess ? (int)$authorizedOffer['tenant_id'] : null,
                    fn(array $definition): array=>$this->createGroup($offer,$actor,$this->rows($offer),$definition)),
                default=>throw new DomainException('Unbekannte Gruppenaktion.'),
            };
            // An event and the mutation commit together; audit failures must roll back the change.
            $s=$this->pdo->prepare('INSERT INTO offer_service_group_events(offer_id,actor_id,action,details_json,created_at) VALUES(?,?,?,?,NOW())');
            $s->execute([$offer,$actor,$action,json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
            if ($removedLegacy !== null) {
                (new \App\Tenancy\TenantOfferBlockRemovalEffects($this->pdo))->applyInTransaction($actor,(int)$authorizedOffer['tenant_id'],$offer,$removedLegacy,$legacyRemovalAudit);
            }
            if (!$this->pdo->inTransaction()) throw new \RuntimeException('Die Transaktion wurde unerwartet beendet.');
            if ($tenantAccess) {
                $tenantAccess->validateCreated($authorizedOffer,$before,$this->rows($offer));
                $tenantAccess->authorize($actor,$offer);
            }
            $this->pdo->commit();return $result;
        } catch(Throwable $e) { if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e; }
    }

    private function block(array $rows,int $id): array
    {
        foreach($rows as $r) if((int)$r['id']===$id && (int)$r['is_enabled']===1)return $r;
        throw new DomainException('Baustein gehört nicht zum aktiven Angebot.');
    }

    private function group(array $rows,int $id): array
    {
        $r=$this->block($rows,$id);if(!OfferServiceGroupPolicy::isGroup($r))throw new DomainException('Leistungsgruppe nicht gefunden.');return $r;
    }

    private function library(int $id): array
    {
        $s=$this->pdo->prepare('SELECT * FROM offer_blocks WHERE id=? AND is_active=1');$s->execute([$id]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Baustein ist in der Bibliothek nicht verfügbar.');return $row;
    }

    private function nextOrder(array $rows): int
    {
        return $rows ? max(array_map(fn($r)=>(int)($r['service_group_order']??0),$rows))+10 : 10;
    }

    private function insert(int $offer,int $actor,array $library,int $order): int
    {
        OfferCompanyService::assertOfferBlocksAllowed($this->pdo,$offer,$library);
        $layout=new OfferStructureLayout(OfferStructureService::defaultRules());
        OfferBlockInstanceService::create($this->pdo,$library,$offer,$order,$actor,null,$layout->area($library));
        $id=(int)(method_exists($this->pdo,'lastInsertIdForTable')?$this->pdo->lastInsertIdForTable('offer_block_instances'):$this->pdo->lastInsertId());
        if($id<1)throw new \RuntimeException('Neue Baustein-ID fehlt.');return $id;
    }

    private function createGroup(int $offer,int $actor,array $rows,array $input): array
    {
        $kind=(string)($input['kind']??'');OfferServiceGroupPolicy::validateKinds([$kind]);
        $title=trim((string)($input['title']??'')) ?: OfferServiceGroupPolicy::KINDS[$kind];
        if(mb_strlen($title)>190)throw new DomainException('Gruppenbezeichnung ist zu lang.');
        $adopt=(int)($input['existing_group_id']??0);
        if($adopt>0){
            $old=$this->block($rows,$adopt);
            if(OfferServiceGroupPolicy::isGroup($old)||OfferServiceGroupPolicy::code($old)!=='logistics.services')throw new DomainException('Nur eine bisherige Logistikgruppe kann übernommen werden.');
            $id=$adopt;
        } else {
            $s=$this->pdo->query("SELECT * FROM offer_blocks WHERE code='logistics.services' AND is_active=1 LIMIT 1");$library=$s->fetch(PDO::FETCH_ASSOC);
            if(!$library)throw new DomainException('Der Baustein Logistik-Leistungen fehlt.');
            $id=$this->insert($offer,$actor,$library,$this->nextOrder($rows));
        }
        $this->pdo->prepare('UPDATE offer_block_instances SET service_group_kind=?,service_group_order=?,title=? WHERE offer_id=? AND id=?')
            ->execute([$kind,$this->nextOrder($rows),$title,$offer,$id]);
        if($adopt>0){
            // Retain actual legacy children; ambiguity is never guessed from position.
            $data=json_decode((string)($old['data_json']??''),true)??[];
            foreach($rows as $r){
                if((int)$r['is_enabled']!==1 || ((int)($r['service_group_id']??0)>0 && (int)$r['service_group_id']!==$id))continue;
                if((int)($r['structure_parent_id']??0)!==$id && !in_array((int)$r['id'],array_map('intval',$data['logistics_child_ids']??[]),true))continue;
                $lib=$this->library((int)$r['block_id']);OfferServiceGroupPolicy::assertAssignment($lib,$kind);
                $this->attach($offer,(int)$r['id'],$id,(int)($r['document_sort_order']??$r['sort_order']),OfferServiceGroupPolicy::terms($lib));
            }
        }
        return ['group_id'=>$id,'kind'=>$kind];
    }

    private function attach(int $offer,int $block,int $group,int $order,bool $terms): void
    {
        $this->pdo->prepare('UPDATE offer_block_instances SET service_group_id=?,service_group_order=?,service_group_terms=?,structure_parent_id=? WHERE offer_id=? AND id=?')
            ->execute([$group,$order,$terms?1:0,$group,$offer,$block]);
    }

    public static function hasAssignedChildren(PDO $pdo,int $offer,int $group): bool
    {
        if(!DatabaseSchema::hasColumn($pdo,'offer_block_instances','service_group_id'))return false;
        $stmt=$pdo->prepare('SELECT 1 FROM offer_block_instances WHERE offer_id=? AND service_group_id=? LIMIT 1');
        $stmt->execute([$offer,$group]);return (bool)$stmt->fetchColumn();
    }

    private function removeLegacyGroup(int $offer,int $actor,array $rows,array $input): array
    {
        $group=$this->block($rows,(int)($input['group_id']??0));
        if(!OfferServiceGroupPolicy::isLegacyGroup($group))throw new DomainException('Bisherige Logistikgruppe nicht gefunden.');
        $id=(int)$group['id'];
        // Preserve the legacy removal behavior: remove the heading, retain its blocks.
        $this->pdo->prepare('UPDATE offer_block_instances SET service_group_id=NULL,service_group_order=0,service_group_terms=0,structure_parent_id=NULL,updated_by=?,updated_at=NOW() WHERE offer_id=? AND service_group_id=?')->execute([$actor,$offer,$id]);
        $this->pdo->prepare('UPDATE offer_block_instances SET is_enabled=0,updated_by=?,updated_at=NOW() WHERE offer_id=? AND id=?')->execute([$actor,$offer,$id]);
        return ['group_id'=>$id];
    }

    private function assign(int $offer,int $actor,array $rows,array $input,?int $tenant=null): array
    {
        $block=$this->block($rows,(int)($input['block_id']??0));$group=$this->block($rows,(int)($input['group_id']??0));
        if(OfferServiceGroupPolicy::isGroup($block))throw new DomainException('Eine Leistungsgruppe kann nicht in eine andere Gruppe verschoben werden.');
        $library=$this->library((int)$block['block_id']);OfferServiceGroupPolicy::assertTargetAssignment($library,$group);
        $id=(int)$block['id'];$gid=(int)$group['id'];$before=(int)($input['before_id']??0);
        $terms=(int)($block['service_group_id']??0)>0 ? (bool)$block['service_group_terms'] : OfferServiceGroupPolicy::terms($library);
        $siblings=OfferServiceGroupLayout::children(array_filter($rows,fn($r)=>(int)$r['is_enabled']===1 && (int)$r['id']!==$id),$gid,true);
        $siblings=array_values(array_filter($siblings,fn($r)=>(bool)$r['service_group_terms']===$terms));
        $layout = new OfferStructureLayout(OfferStructureService::defaultRules());
        $manualDestinationFreight = !$terms && OfferServiceGroupPolicy::isGroup($group)
            && in_array($layout->area($block), ['road_destination', 'road_freight'], true);
        // Start from the visible order, not the historical insertion order.
        if ($manualDestinationFreight) {
            if ($tenant !== null) {
                $rules = (new \App\Tenancy\TenantOfferStructureRules($this->pdo))->capture($tenant);
            } else {
                $rules = array_column(OfferStructureService::defaultRules(), null, 'area_key');
                // Read the existing configuration; never run schema/catalog maintenance in this transaction.
                foreach ($this->pdo->query('SELECT * FROM offer_structure_rules WHERE is_active=1 ORDER BY sort_order,id')->fetchAll(PDO::FETCH_ASSOC) as $rule) {
                    $rules[(string)$rule['area_key']] = $rule;
                }
                $rules = OfferStructureService::canonicalRules($rules);
            }
            $layout = new OfferStructureLayout($rules);
            $siblings = OfferServiceGroupLayout::sortChildren($siblings, $group, $layout);
        }
        $siblings=OfferManualOrder::rows($siblings);
        $index=count($siblings);
        if($before>0){$index=array_search($before,array_map(fn($r)=>(int)$r['id'],$siblings),true);if($index===false)throw new DomainException('Die Einfügeposition gehört nicht zur Zielgruppe.');}
        array_splice($siblings,$index,0,[$block]);
        foreach($siblings as $i=>$r)$this->attach($offer,(int)$r['id'],$gid,($i+1)*10,$terms);
        if (OfferManualOrder::rank($block)>0 || array_filter($siblings,fn($r)=>OfferManualOrder::rank($r)>0)) {
            $ranks=null;
            if($terms){$ranks=array_map([OfferManualOrder::class,'rank'],$siblings);sort($ranks);}
            OfferManualOrder::save($this->pdo,$offer,$actor,$siblings,$ranks);
        }
        if ($manualDestinationFreight) {
            $data = json_decode((string)($group['data_json'] ?: '{}'), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($data)) throw new DomainException('Ungültige Daten der Leistungsgruppe.');
            $data['destination_freight_manual_order'] = true;
            $this->pdo->prepare('UPDATE offer_block_instances SET data_json=?,updated_by=?,updated_at=NOW() WHERE offer_id=? AND id=?')
                ->execute([json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $actor, $offer, $gid]);
        }

        return ['block_id'=>$id,'from_group'=>(int)($block['service_group_id']??0),'group_id'=>$gid];
    }

    private function moveGroup(int $offer,int $actor,array $rows,array $input): array
    {
        $group=$this->group($rows,(int)($input['group_id']??0));$id=(int)$group['id'];$before=(int)($input['before_id']??0);
        $groups=OfferServiceGroupLayout::ordered(array_values(array_filter($rows,fn($r)=>OfferServiceGroupPolicy::isGroup($r)&&(int)$r['is_enabled']===1&&(int)$r['id']!==$id)));
        $index=count($groups);
        if($before>0){$index=array_search($before,array_map(fn($r)=>(int)$r['id'],$groups),true);if($index===false)throw new DomainException('Zielgruppe nicht gefunden.');}
        array_splice($groups,$index,0,[$group]);
        $s=$this->pdo->prepare('UPDATE offer_block_instances SET service_group_order=? WHERE offer_id=? AND id=?');
        foreach($groups as $i=>$r)$s->execute([($i+1)*10,$offer,(int)$r['id']]);
        $ranked=array_values(array_filter($groups,fn($r)=>OfferManualOrder::rank($r)>0));
        if($ranked){$ranks=array_map([OfferManualOrder::class,'rank'],$ranked);sort($ranks);OfferManualOrder::save($this->pdo,$offer,$actor,$ranked,$ranks);}
        return ['group_id'=>$id];
    }

    public static function affected(array $rows,int $id): array
    {
        $affected=array_values(array_filter($rows,fn($r)=>(int)$r['is_enabled']===1 && ((int)$r['id']===$id || (int)($r['service_group_id']??0)===$id)));
        usort($affected,fn($a,$b)=>[(int)$a['id']===$id?0:1,(int)($a['service_group_terms']??0),(int)($a['service_group_order']??0),(int)$a['id']]<=>[(int)$b['id']===$id?0:1,(int)($b['service_group_terms']??0),(int)($b['service_group_order']??0),(int)$b['id']]);
        return $affected;
    }

    private function deleteGroup(int $offer,int $actor,array $rows,array $input): array
    {
        $group=$this->group($rows,(int)($input['group_id']??0));$id=(int)$group['id'];$affected=self::affected($rows,$id);
        $token=bin2hex(random_bytes(24));
        $s=$this->pdo->prepare('UPDATE offer_block_instances SET is_enabled=0,service_group_deleted_token=?,updated_by=?,updated_at=NOW() WHERE offer_id=? AND id=? AND is_enabled=1');
        foreach($affected as $r)$s->execute([$token,$actor,$offer,(int)$r['id']]);
        return ['group_id'=>$id,'affected_ids'=>array_column($affected,'id'),'undo_token'=>$token];
    }

    private function restoreGroup(int $offer,int $actor,array $rows,array $input): array
    {
        $token=(string)($input['undo_token']??'');if(!preg_match('/^[a-f0-9]{48}$/D',$token))throw new DomainException('Ungültiger Wiederherstellungsschlüssel.');
        $affected=array_values(array_filter($rows,fn($r)=>($r['service_group_deleted_token']??null)===$token));
        $parents=array_filter($affected,fn($r)=>OfferServiceGroupPolicy::isGroup($r));
        if(count($parents)!==1 || !$affected)throw new DomainException('Diese Gruppe kann nicht wiederhergestellt werden.');
        foreach($affected as $r)if((int)$r['is_enabled']!==0)throw new DomainException('Die entfernte Gruppe wurde inzwischen verändert.');
        $s=$this->pdo->prepare('UPDATE offer_block_instances SET is_enabled=1,service_group_deleted_token=NULL,updated_by=?,updated_at=NOW() WHERE offer_id=? AND service_group_deleted_token=? AND is_enabled=0');
        $s->execute([$actor,$offer,$token]);return ['group_id'=>(int)reset($parents)['id'],'restored_ids'=>array_column($affected,'id')];
    }

    private function loadBlock(int $offer,int $actor,array $rows,array $input): array
    {
        $lib=$this->library((int)($input['block_id']??0));
        if(OfferServiceGroupPolicy::isGeneral($lib)){
            foreach($rows as $r)if(OfferServiceGroupPolicy::code($r)===$lib['code']&&(int)$r['is_enabled']===1)return ['existing_id'=>(int)$r['id']];
            return ['block_id'=>$this->insert($offer,$actor,$lib,$this->nextOrder($rows))];
        }
        $destinationChoice = (string)($input['destination_group_choice'] ?? '');
        $isDestination = OfferServiceGroupPolicy::code($lib) === 'route.destinations';
        if ($isDestination && OfferDestinationGroupChoice::required($rows)
            && !in_array($destinationChoice, ['existing','new'], true)) {
            throw new DomainException('Destinationen sind bereits vorhanden. Bitte eine neue oder bestehende Leistungsgruppe wählen.');
        }
        if ($destinationChoice !== '' && (!$isDestination || !in_array($destinationChoice, ['existing','new'], true))) {
            throw new DomainException('Ungültige Leistungsgruppenauswahl.');
        }
        if ($destinationChoice === 'new') {
            $kind = (string)($input['kind'] ?? '');
            OfferServiceGroupPolicy::assertAssignment($lib, $kind);
            // Create only a fresh heading; never adopt or alter an existing group here.
            $created = $this->createGroup($offer, $actor, $rows, ['kind'=>$kind, 'title'=>$input['title'] ?? '']);
            $gid = (int)$created['group_id'];
            $id = $this->insert($offer, $actor, $lib, $this->nextOrder($rows) + 10);
            $this->attach($offer, $id, $gid, 10, OfferServiceGroupPolicy::terms($lib));
            return ['block_id'=>$id, 'group_id'=>$gid, 'created_group'=>true, 'kind'=>$kind];
        }
        $gid=(int)($input['group_id']??0);
        if ($gid < 1) {
            throw new DomainException('Bitte eine Leistungsgruppe auswählen.');
        }
        // Same target rule as "Gruppe zuordnen": named groups by kind, unchanged legacy headings for non-basis blocks.
        $group=$this->block($rows,$gid);
        if(!OfferServiceGroupPolicy::isGroup($group)&&!OfferServiceGroupPolicy::isLegacyGroup($group))throw new DomainException('Leistungsgruppe nicht gefunden.');
        OfferServiceGroupPolicy::assertTargetAssignment($lib,$group);
        $id=$this->insert($offer,$actor,$lib,$this->nextOrder($rows));
        $this->attach($offer,$id,$gid,$this->nextOrder(OfferServiceGroupLayout::children($rows,$gid,true)),OfferServiceGroupPolicy::terms($lib));
        return ['block_id'=>$id,'group_id'=>$gid];
    }

    public function templatePlan(array $template,array $libraries): array
    {
        $raw=trim((string)($template['service_groups_json']??''));
        if($raw==='')throw new DomainException('Bitte zuerst die Leistungsgruppen dieser Vorlage in der Vorlagenverwaltung festlegen.');
        $plan=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($plan)||!array_is_list($plan)||!$plan)throw new DomainException('Die Vorlage enthält keine Leistungsgruppe.');
        $known=[];foreach($libraries as $b)$known[(int)$b['id']]=$b;
        foreach($plan as &$g){
            if(!is_array($g))throw new DomainException('Ungültige Vorlagengruppe.');
            OfferServiceGroupPolicy::validateKinds([(string)($g['kind']??'')]);
            $g['title']=trim((string)($g['title']??'')) ?: OfferServiceGroupPolicy::KINDS[$g['kind']];
            if(mb_strlen($g['title'])>190)throw new DomainException('Gruppenbezeichnung ist zu lang.');
            $g['block_ids']=array_values(array_unique(array_map('intval',(array)($g['block_ids']??[]))));
            if(!$g['block_ids'])throw new DomainException('Jede Vorlagengruppe benötigt mindestens einen Leistungsbaustein.');
            foreach($g['block_ids'] as $bid){if(!isset($known[$bid]))throw new DomainException('Ein Vorlagenbaustein fehlt oder ist inaktiv.');OfferServiceGroupPolicy::assertAssignment($known[$bid],$g['kind']);}
        }unset($g);return $plan;
    }

    private function loadTemplate(int $offer,int $actor,array $rows,int $templateId,array $input=[],?int $tenant=null): array
    {
        // Nutzerauftrag 10.11.2026: wahlweise in EINE vorhandene Leistungsgruppe einfügen.
        // Ohne Auswahl (z. B. vor dem Update geöffnete Formulare) bleibt das bisherige Verhalten: neue Gruppen.
        $choice=(string)($input['template_group_choice']??'');
        if(!in_array($choice,['','new','existing'],true))throw new DomainException('Ungültige Leistungsgruppenauswahl.');
        $s=$this->pdo->prepare('SELECT * FROM offer_block_template_sets WHERE id=? AND is_active=1 FOR UPDATE');$s->execute([$templateId]);$tpl=$s->fetch(PDO::FETCH_ASSOC);
        if(!$tpl)throw new DomainException('Vorlage nicht verfügbar.');
        // Mandantenfreigabe der Vorlage (Nutzerauftrag 26.11.2026); bisheriger Weg: Bestands-/Arbeitsmandant.
        if(!OfferBlockTemplateTenantRelease::allows($this->pdo,$templateId,$tenant))throw new DomainException('Vorlage nicht verfügbar.');
        $libraries=$this->pdo->query('SELECT * FROM offer_blocks WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC);
        if(trim((string)($tpl['service_groups_json']??''))==='') {
            $items=$this->pdo->prepare('SELECT b.* FROM offer_block_template_items i JOIN offer_blocks b ON b.id=i.block_id WHERE i.template_id=? AND b.is_active=1 ORDER BY i.sort_order,i.id');
            $items->execute([$templateId]);
            $proposal=OfferServiceTemplateService::proposal($items->fetchAll(PDO::FETCH_ASSOC));
            if($proposal)$tpl['service_groups_json']=json_encode($proposal,JSON_THROW_ON_ERROR);
        }
        $plan=$this->templatePlan($tpl,$libraries);$known=[];foreach($libraries as $b)$known[(int)$b['id']]=$b;
        if($choice==='existing')return $this->loadTemplateIntoGroup($offer,$actor,$rows,$templateId,$plan,$known,(int)($input['group_id']??0));
        $created=[];
        foreach($plan as $g){
            $group=$this->createGroup($offer,$actor,$this->rows($offer),$g);$gid=$group['group_id'];$created[]=$gid;
            foreach($g['block_ids'] as $i=>$bid){$lib=$known[$bid];$id=$this->insert($offer,$actor,$lib,($i+1)*10);$this->attach($offer,$id,$gid,($i+1)*10,OfferServiceGroupPolicy::terms($lib));}
        }
        return ['template_id'=>$templateId,'group_ids'=>$created];
    }

    /** All template blocks in plan order into one existing group; any unsuitable block aborts the whole load. */
    private function loadTemplateIntoGroup(int $offer,int $actor,array $rows,int $templateId,array $plan,array $known,int $gid): array
    {
        if($gid<1)throw new DomainException('Bitte eine Leistungsgruppe auswählen.');
        $group=$this->block($rows,$gid);
        if(!OfferServiceGroupPolicy::isGroup($group)&&!OfferServiceGroupPolicy::isLegacyGroup($group))throw new DomainException('Leistungsgruppe nicht gefunden.');
        $blockIds=[];foreach($plan as $g)foreach($g['block_ids'] as $bid)$blockIds[]=$bid;
        $label=trim((string)($group['title']??''))?:'die gewählte Leistungsgruppe';
        foreach($blockIds as $bid){
            try{OfferServiceGroupPolicy::assertTargetAssignment($known[$bid],$group);}
            catch(DomainException $e){throw new DomainException('Der Vorlagenbaustein „'.trim((string)($known[$bid]['title']??$known[$bid]['code']??'')).'“ passt nicht zu „'.$label.'“: '.$e->getMessage().' Es wurde nichts eingefügt.');}
        }
        // Repeated blocks are inserted again on purpose (decision 10.11.2026).
        $order=$this->nextOrder(OfferServiceGroupLayout::children($rows,$gid,true));
        $sort=$this->nextOrder($rows);$inserted=[];
        foreach($blockIds as $bid){
            $lib=$known[$bid];
            $id=$this->insert($offer,$actor,$lib,$sort);
            $this->attach($offer,$id,$gid,$order,OfferServiceGroupPolicy::terms($lib));
            $inserted[]=$id;$order+=10;$sort+=10;
        }
        return ['template_id'=>$templateId,'group_id'=>$gid,'into_existing'=>true,'block_ids'=>$inserted];
    }

    /** Internal primitive for a newly created, authorized offer in the caller's transaction. */
    public function initializeCreationTemplate(int $offer,int $actor,array $plan,array $libraries): array
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Transaktion erforderlich.');
        $known=[];foreach($libraries as $library)$known[(int)$library['id']]=$library;
        $created=[];
        foreach($plan as $definition){
            $group=$this->createGroup($offer,$actor,$this->rows($offer),$definition);
            $gid=(int)$group['group_id'];$created[]=$gid;
            foreach($definition['block_ids'] as $i=>$bid){
                $library=$known[$bid];
                $id=$this->insert($offer,$actor,$library,($i+1)*10);
                $this->attach($offer,$id,$gid,($i+1)*10,OfferServiceGroupPolicy::terms($library));
            }
        }
        return $created;
    }

    public static function remapClonedGroups(PDO $pdo,int $offer,array $map): void
    {
        if(!DatabaseSchema::hasColumn($pdo,'offer_block_instances','service_group_id')||!$map)return;
        $select=$pdo->prepare('SELECT service_group_id FROM offer_block_instances WHERE offer_id=? AND id=?');
        $update=$pdo->prepare('UPDATE offer_block_instances SET service_group_id=?,structure_parent_id=? WHERE offer_id=? AND id=?');
        foreach($map as $new){$select->execute([$offer,$new]);$old=(int)$select->fetchColumn();if(!$old)continue;
            if(!isset($map[$old]))throw new DomainException('Die Leistungsgruppe wurde nicht mitkopiert.');
            $update->execute([$map[$old],$map[$old],$offer,$new]);}
    }
}
