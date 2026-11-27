<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Workspace and business-area releases per tenant. Same rules for every tenant; the legacy
 * owner (tenant_operation_primary) only adds data-takeover prerequisites. Writes: active
 * global Sysadmin only, rechecked inside the transaction, with mandatory reason and audit.
 */
final class TenantAreaReleases
{
    public const AREAS = ['customers'=>'Kundendaten','offers'=>'Angebote','tenders'=>'Ausschreibungen','revenue'=>'Umsätze','leads'=>'Leads'];
    /** Area that must be released first (and may only be blocked after its dependants). */
    private const REQUIRES = ['customers'=>'workspace','offers'=>'customers','tenders'=>'workspace','revenue'=>'customers','leads'=>'customers'];
    /** Complete tenant paths for the released routes; offers (Paket C) are still open. Customers: Paket B-I. */
    /** Offers for further tenants up to PDF/archive (Paket C-I); delivery stays behind TENANT_OFFER_DELIVERY (C3). */
    // Nutzerauftrag 25.11.2026: Leads als Fachbereich; Lead-Routen einzeln auf Mandantentrennung geprüft (tenantReady).
    private const IMPLEMENTED = ['customers'=>true,'offers'=>true,'tenders'=>true,'revenue'=>true,'leads'=>true];
    /** Wenzel-Umschaltung (W4, 26.11.2026): Kunden und Angebote sind für den Bestandsmandanten freigebbar. */
    private const LEGACY_OWNER_PENDING = [];
    /** Global emergency switches (user decision 9); an area cannot be released while its switch is off. */
    public const SWITCHES = ['customers'=>'TENANT_CUSTOMER_READS','offers'=>'TENANT_OFFER_READS','tenders'=>'TENANT_TENDER_WORKFLOWS','revenue'=>TenantRevenueAccess::SWITCH,'leads'=>'TENANT_LEAD_WORKFLOWS'];
    /** Scopes opened on release and closed on block; tender mail scopes keep their separate activation. */
    private const AREA_SCOPES = ['customers'=>['customers'], 'offers'=>['offers'], 'tenders'=>['tenders','tenders.documents','tenders.approval','tenders.submission','tenders.result','tenders.submission.correction','tenders.result.correction','tenders.archive','tenders.public_link'], 'revenue'=>[TenantRevenueAccess::AREA], 'leads'=>['leads']];

    public function __construct(private readonly PDO $pdo) {}

    public static function ready(PDO $pdo): bool
    {
        return DatabaseSchema::tableExists($pdo,'tenant_area_releases') && DatabaseSchema::tableExists($pdo,'tenant_area_release_audit');
    }

    public function authorize(int $actor, bool $lock=false): void
    {
        if(!(new TenantAdministrationAuthority($this->pdo))->isSysadmin($actor,$lock))throw new DomainException('Mandantenfreigaben sind globalen Sysadmins vorbehalten.');
    }

    public function load(int $actor, int $tenant=0): array
    {
        $this->authorize($actor);
        if(!self::ready($this->pdo))throw new DomainException('Die Mandantenfreigaben sind noch nicht eingerichtet (Migration 477 fehlt).');
        $tenants=$this->pdo->query('SELECT id,code,name FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        if(!$tenants)throw new DomainException('Keine Mandanten vorhanden.');
        if($tenant===0)$tenant=(int)$tenants[0]['id'];
        $state=$this->state($tenant);
        $s=$this->pdo->prepare('SELECT a.area,a.action,a.reason,a.occurred_at,a.actor_id,u.name actor_name FROM tenant_area_release_audit a LEFT JOIN users u ON u.id=a.actor_id WHERE a.tenant_id=? ORDER BY a.id DESC LIMIT 20');
        $s->execute([$tenant]);
        return ['tenants'=>$tenants,'tenant'=>$tenant,'state'=>$state,'setup'=>(new TenantBaseSetup($this->pdo))->state($tenant),'start'=>(new TenantStartValues($this->pdo))->state($tenant),'history'=>$s->fetchAll(PDO::FETCH_ASSOC)];
    }

    /** @param string $target 'workspace' or an AREAS key */
    public function change(int $actor, int $tenant, string $target, bool $release, string $reason, string $expected): void
    {
        if($target!=='workspace' && !isset(self::AREAS[$target]))throw new InvalidArgumentException('Unbekannter Bereich.');
        $reason=trim(preg_replace('/\s+/u',' ',$reason)??'');
        if(mb_strlen($reason)<5 || mb_strlen($reason)>255)throw new InvalidArgumentException('Bitte eine Begründung mit 5 bis 255 Zeichen angeben.');
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor,true);
            $state=$this->state($tenant,true);
            if(!hash_equals($state['version'],$expected))throw new PermissionConflict('Die Freigaben dieses Mandanten wurden inzwischen geändert. Bitte neu laden.');
            $entry=$target==='workspace'?$state['workspace']:$state['areas'][$target];
            if($entry['released']===$release)throw new PermissionConflict('Der Bereich hat diesen Stand bereits. Bitte neu laden.');
            $blockers=$release?$entry['missing']:$entry['block_blockers'];
            if($blockers)throw new DomainException(($release?'Freischalten nicht möglich: ':'Sperren nicht möglich: ').implode('; ',$blockers).'.');
            $before=['released'=>$entry['released']];
            $after=['released'=>$release];
            // Nutzerentscheidung W9 (26.11.2026): Beim Freischalten der Angebote des Bestandsmandanten werden dessen
            // Mandantenzähler in derselben Transaktion auf den höheren Wert des bisherigen Zählers gesetzt.
            if($target==='offers' && $release && !empty($state['workspace']['legacy_owner'])){[$before['numbers'],$after['numbers']]=TenantLegacyNumberAlignment::align($this->pdo,$tenant);
                // W10: Portal-Links, die nach Migration 564 im bisherigen Weg entstanden sind, in derselben Transaktion binden.
                $after['portal_links_bound']=TenantLegacyPublicLinkBinding::bind($this->pdo,$tenant);}
            if($target==='workspace') {
                $this->pdo->prepare('UPDATE app_tenants SET access_enabled=?,revision=revision+1 WHERE id=?')->execute([(int)$release,$tenant]);
                $this->pdo->prepare('INSERT INTO tenant_workspace_releases(tenant_id,is_ready) VALUES(?,?) ON DUPLICATE KEY UPDATE is_ready=VALUES(is_ready)')->execute([$tenant,(int)$release]);
            } else {
                $this->pdo->prepare('INSERT INTO tenant_area_releases(tenant_id,area,is_released,revision,updated_by,updated_at) VALUES(?,?,?,1,?,CURRENT_TIMESTAMP(6))
                    ON DUPLICATE KEY UPDATE is_released=VALUES(is_released),revision=revision+1,updated_by=VALUES(updated_by),updated_at=VALUES(updated_at)')
                    ->execute([$tenant,$target,(int)$release,$actor]);
                $scopes=self::AREA_SCOPES[$target];
                // Revenue scope (migration 524 / base setup); created disabled if a tenant was added without it.
                if($target==='revenue')$this->pdo->prepare('INSERT IGNORE INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,?,0)')->execute([$tenant,TenantRevenueAccess::AREA]);
                // Lead scope (migration 545 / base setup); created disabled if a tenant was added without it.
                if($target==='leads')$this->pdo->prepare("INSERT IGNORE INTO tenant_permission_scopes(tenant_id,scope_code,is_enabled) VALUES(?,'leads',0)")->execute([$tenant]);
                $this->pdo->prepare('UPDATE tenant_permission_scopes SET is_enabled=? WHERE tenant_id=? AND scope_code IN ('.implode(',',array_fill(0,count($scopes),'?')).')')
                    ->execute([(int)$release,$tenant,...$scopes]);
                if(in_array($target,['customers','offers'],true))$this->pdo->prepare('UPDATE tenant_action_policies SET is_enabled=? WHERE tenant_id=? AND scope_code=?')->execute([(int)$release,$tenant,$target]);
            }
            $this->pdo->prepare('INSERT INTO tenant_area_release_audit(tenant_id,area,actor_id,action,reason,before_json,after_json) VALUES(?,?,?,?,?,?,?)')
                ->execute([$tenant,$target,$actor,$release?'release':'block',$reason,json_encode($before,JSON_THROW_ON_ERROR),json_encode($after,JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        } catch(Throwable $e) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $e;
        }
    }


    /**
     * B-II-a (user decision B9): copies the legacy owner's customer tenant values into its relation rows.
     * Repeatable; only missing or differing rows are written; the display of the legacy owner does not change.
     */
    public function adopt(int $actor, int $tenant, string $reason, string $expected): int
    {
        $reason=trim(preg_replace('/\s+/u',' ',$reason)??'');
        if(mb_strlen($reason)<5 || mb_strlen($reason)>255)throw new InvalidArgumentException('Bitte eine Begründung mit 5 bis 255 Zeichen angeben.');
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor,true);
            $state=$this->state($tenant,true);
            if(!hash_equals($state['version'],$expected))throw new PermissionConflict('Die Freigaben dieses Mandanten wurden inzwischen geändert. Bitte neu laden.');
            if(!$state['workspace']['legacy_owner'])throw new DomainException('Bestandswerte gibt es nur beim Bestandsmandanten.');
            if(!$state['adoption']['possible'])throw new DomainException('Übernahme nicht möglich: Zahlungs-Rollout nicht aktiviert.');
            if($state['adoption']['pending']===0)throw new PermissionConflict('Die Bestandswerte sind bereits vollständig übernommen. Bitte neu laden.');
            $copied=TenantLegacyCustomerMirror::syncAll($this->pdo);
            $left=TenantLegacyCustomerMirror::pending($this->pdo,$tenant);
            if($left!==0)throw new DomainException('Bestandswerte konnten nicht vollständig übernommen werden ('.$left.' abweichend).');
            $this->pdo->prepare("INSERT INTO tenant_area_release_audit(tenant_id,area,actor_id,action,reason,before_json,after_json) VALUES(?,'customers',?,'adopt',?,?,?)")
                ->execute([$tenant,$actor,$reason,json_encode(['pending'=>$state['adoption']['pending']],JSON_THROW_ON_ERROR),json_encode(['copied'=>$copied,'pending'=>0],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
            return $copied;
        } catch(Throwable $e) {
            if($this->pdo->inTransaction())$this->pdo->rollBack();
            throw $e;
        }
    }

    /** Current state and prerequisites from one consistent read; $lock serializes writers per tenant. */
    private function state(int $tenant, bool $lock=false): array
    {
        $forUpdate=$lock?' FOR UPDATE':'';
        $s=$this->pdo->prepare('SELECT id,code,name,entry_domain,access_enabled,revision FROM app_tenants WHERE id=?'.$forUpdate);
        $s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Mandant nicht gefunden.');
        $s=$this->pdo->prepare('SELECT is_ready FROM tenant_workspace_releases WHERE tenant_id=?'.$forUpdate);
        $s->execute([$tenant]);$ready=(int)($s->fetchColumn()?:0);
        $s=$this->pdo->prepare('SELECT area,is_released,revision FROM tenant_area_releases WHERE tenant_id=?'.$forUpdate);
        $s->execute([$tenant]);$areaRows=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r)$areaRows[$r['area']]=$r;
        $facts=$this->facts($tenant);

        $workspaceReleased=(int)$row['access_enabled']===1 && $ready===1;
        $released=['workspace'=>$workspaceReleased];
        foreach(self::AREAS as $area=>$_)$released[$area]=(int)($areaRows[$area]['is_released']??0)===1;

        $workspaceMissing=[];
        if($facts['members']<1)$workspaceMissing[]='mindestens eine aktive Benutzerzuordnung';
        if(($row['entry_domain']??'')==='')$workspaceMissing[]='Einstiegsdomain in der Mandantenpflege';
        $areas=[];
        foreach(self::AREAS as $area=>$label) {
            $checks=[];
            $requires=self::REQUIRES[$area];
            $checks[]=[$requires==='workspace'?'Arbeitsbereich freigeschaltet':self::AREAS[$requires].' freigeschaltet',$released[$requires]];
            $checks[]=['Mandantenweg für alle Funktionen umgesetzt',self::IMPLEMENTED[$area] && !($facts['legacy_owner'] && in_array($area,self::LEGACY_OWNER_PENDING,true))];
            $checks[]=['Globaler Schalter '.self::SWITCHES[$area].' eingeschaltet',\App\Core\Env::get(self::SWITCHES[$area])==='1'];
            if($area==='customers') {
                $checks[]=['Kundenbeziehungen eingerichtet',$facts['customer_relations_table']];
                $checks[]=['Grundausstattung vollständig',$facts['base_setup_complete']];
                $checks[]=['Rollen mit Kundenrechten',$facts['role_levels']['customers']>0];
                if($facts['legacy_owner'])$checks[]=['Mandantenwerte der Bestandskunden vollständig übernommen ('.$facts['customers_without_relation'].' fehlend oder abweichend)',$facts['customers_without_relation']===0];
            } elseif($area==='offers') {
                $checks[]=['Nummernkreis für Angebote',$facts['offer_numbers']];
                $checks[]=['Anbietendes Unternehmen für den Mandanten',$facts['offer_resources']['company']];
                $checks[]=['Angebotsvorlage für den Mandanten',$facts['offer_resources']['template']];
                $checks[]=['Mandantendesign eingerichtet',$facts['offer_design']];
                $checks[]=['Rollen mit Angebotsrechten',$facts['role_levels']['offers']>0];
            } elseif($area==='revenue') {
                $checks[]=['Rollen mit Umsatzrechten',$facts['role_levels']['revenue']>0];
            } elseif($area==='leads') {
                $checks[]=['Rollen mit Lead-Rechten',$facts['role_levels']['leads']>0];
            } else {
                $checks[]=['Ausschreibungsbereiche angelegt ('.$facts['tender_scopes'].' von '.count(TenantTenderPermissionCatalog::LABELS).')',$facts['tender_scopes']===count(TenantTenderPermissionCatalog::LABELS)];
                $checks[]=['Rollen mit Ausschreibungsrechten',$facts['role_levels']['tenders']>0];
                if($facts['legacy_owner'])$checks[]=['Bestandsausschreibungen zugeordnet ('.$facts['tenders_without_tenant'].' ohne Mandant)',$facts['tenders_without_tenant']===0];
            }
            $dependants=array_keys(array_filter(self::REQUIRES,static fn($r)=>$r===$area));
            $blockBlockers=[];
            foreach($dependants as $d)if($released[$d])$blockBlockers[]='zuerst '.self::AREAS[$d].' sperren';
            $areas[$area]=['label'=>$label,'released'=>$released[$area],'checks'=>$checks,
                'missing'=>array_values(array_map(static fn($c)=>$c[0],array_filter($checks,static fn($c)=>!$c[1]))),
                'block_blockers'=>$blockBlockers,'revision'=>(int)($areaRows[$area]['revision']??0)];
        }
        $workspaceBlockers=[];
        foreach(self::AREAS as $area=>$label)if($released[$area] && self::REQUIRES[$area]==='workspace')$workspaceBlockers[]='zuerst '.$label.' sperren';
        $workspace=['released'=>$workspaceReleased,'checks'=>[['Aktive Benutzerzuordnungen ('.$facts['members'].')',$facts['members']>0],['Einstiegsdomain hinterlegt',($row['entry_domain']??'')!=='']],
            'missing'=>$workspaceMissing,'block_blockers'=>$workspaceBlockers,'legacy_owner'=>$facts['legacy_owner']];
        $adoption=['pending'=>$facts['customers_without_relation'],'possible'=>$facts['legacy_mirror']];
        $version=hash('sha256',json_encode([(int)$row['revision'],(int)$row['access_enabled'],$ready,array_map(static fn($a)=>[$a['released'],$a['revision']],$areas)],JSON_THROW_ON_ERROR));
        return ['tenant'=>['id'=>(int)$row['id'],'code'=>$row['code'],'name'=>$row['name'],'entry_domain'=>$row['entry_domain']],'workspace'=>$workspace,'areas'=>$areas,'adoption'=>$adoption,'version'=>$version];
    }

    /** Fixed number of queries per tenant, independent of data volume (aggregates only). */
    private function facts(int $tenant): array
    {
        $s=$this->pdo->prepare("SELECT COUNT(*) FROM user_tenant_memberships m JOIN users u ON u.id=m.user_id WHERE m.tenant_id=? AND m.status='active' AND u.status='active'");
        $s->execute([$tenant]);$members=(int)$s->fetchColumn();
        $s=$this->pdo->prepare("SELECT SUBSTRING_INDEX(scope_code,'.',1) area,MAX(access_level) level FROM tenant_role_permissions WHERE tenant_id=? AND scope_code IN ('customers','offers','tenders','revenue','leads') GROUP BY area");
        $s->execute([$tenant]);$levels=['customers'=>0,'offers'=>0,'tenders'=>0,'revenue'=>0,'leads'=>0];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r)$levels[$r['area']]=(int)$r['level'];
        $s=$this->pdo->prepare("SELECT COUNT(*) FROM tenant_permission_scopes WHERE tenant_id=? AND (scope_code='tenders' OR scope_code LIKE 'tenders.%')");
        $s->execute([$tenant]);$tenderScopes=(int)$s->fetchColumn();
        $legacyOwner=false;
        if(DatabaseSchema::tableExists($this->pdo,'tenant_operation_primary')) {
            $legacyOwner=(int)$this->pdo->query('SELECT tenant_id FROM tenant_operation_primary WHERE id=1')->fetchColumn()===$tenant;
        }
        $relations=DatabaseSchema::tableExists($this->pdo,'customer_tenant_relations');
        $withoutRelation=0;
        $legacyMirror=false;
        if($legacyOwner && $relations) {
            // Complete takeover (B-II-a): a relation row for every customer with all mirrored tenant values equal.
            $withoutRelation=TenantLegacyCustomerMirror::pending($this->pdo,$tenant);
            $legacyMirror=TenantLegacyCustomerMirror::tenant($this->pdo)===$tenant;
        }
        $tendersWithoutTenant=$legacyOwner?(int)$this->pdo->query('SELECT COUNT(*) FROM tenders WHERE tenant_id IS NULL')->fetchColumn():0;
        $offerNumbers=false;
        if(DatabaseSchema::tableExists($this->pdo,'tenant_number_ranges')) {
            $s=$this->pdo->prepare("SELECT 1 FROM tenant_number_ranges WHERE tenant_id=? AND kind='offers'");
            $s->execute([$tenant]);$offerNumbers=(bool)$s->fetchColumn();
        }
        // Offer creation needs an offering company and an offer template owned by or granted to the tenant (TenantOfferWriter).
        $offerResources=['company'=>false,'template'=>false];
        if(DatabaseSchema::tableExists($this->pdo,'tenant_offer_resources') && DatabaseSchema::tableExists($this->pdo,'tenant_offer_resource_grants')) {
            $s=$this->pdo->prepare("SELECT r.resource_kind FROM tenant_offer_resources r WHERE r.resource_kind IN ('company','template') AND (r.owner_tenant_id=? OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind=r.resource_kind AND g.resource_id=r.resource_id AND g.tenant_id=?)) GROUP BY r.resource_kind");
            $s->execute([$tenant,$tenant]);
            foreach($s->fetchAll(PDO::FETCH_COLUMN) as $kind)$offerResources[$kind]=true;
        }
        // The tenant offer PDF needs the base design and the tenant's own design profile (TenantOfferPdfDesign).
        $offerDesign=false;
        if(DatabaseSchema::tableExists($this->pdo,'tenant_design_profiles')) {
            $s=$this->pdo->prepare('SELECT COUNT(*) FROM tenant_design_profiles WHERE (scope_id=? AND tenant_id=?) OR (scope_id=0 AND tenant_id IS NULL)');
            $s->execute([$tenant,$tenant]);$offerDesign=(int)$s->fetchColumn()===2;
        }
        $baseSetup=(new TenantBaseSetup($this->pdo))->state($tenant)['complete'];
        return ['base_setup_complete'=>$baseSetup,'members'=>$members,'role_levels'=>$levels,'tender_scopes'=>$tenderScopes,'legacy_owner'=>$legacyOwner,
            'customer_relations_table'=>$relations,'customers_without_relation'=>$withoutRelation,'legacy_mirror'=>$legacyMirror,'tenders_without_tenant'=>$tendersWithoutTenant,'offer_numbers'=>$offerNumbers,'offer_resources'=>$offerResources,'offer_design'=>$offerDesign];
    }
}
