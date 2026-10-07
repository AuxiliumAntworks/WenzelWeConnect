<?php
declare(strict_types=1);
namespace App\Services;

use App\Tenancy\{LeadRecordAccess,LeadTenantMode,LeadTenantOwnership,TenantScopeReadFilter};
use PDO;
use RuntimeException;

/** Ownership of lead-linked presentations only; ordinary newsletters retain their workflow. */
final class LeadNewsletterContext
{
    public function __construct(private readonly PDO $pdo){}

    public function tenant(array $campaign): ?int
    {
        if(!LeadTenantMode::enabled())return null;
        $s=$this->pdo->prepare('SELECT tenant_id FROM tenant_lead_newsletter_campaigns WHERE campaign_id=?');
        $s->execute([(int)($campaign['id']??0)]);$stored=(int)$s->fetchColumn();
        $lead=(int)($campaign['system_lead_id']??0);
        if($lead>0){
            $owner=(new LeadTenantOwnership($this->pdo))->fromLead($lead);
            if($stored && $stored!==$owner)throw new RuntimeException('Kampagne und Lead gehören unterschiedlichen Mandanten.');
            $this->assertNewsletterOwner($campaign,$owner);
            return $owner;
        }
        if($stored){$this->assertNewsletterOwner($campaign,$stored);return $stored;}
        $recipients=$campaign['direct_recipients']??null;
        if(!is_array($recipients))$recipients=$campaign['direct_recipient_context']??json_decode((string)($campaign['direct_recipients_json']??''),true);
        return ($campaign['recipient_mode']??'')==='system' && ($recipients[0]['workflow']??'')==='company_presentation'
            ? $this->newsletterOwner($campaign):null;
    }

    /** The full newsletter rollout and the narrow lead binding must agree. */
    private function newsletterBinding(): ?array
    {
        $binding=\App\Tenancy\NewsletterTenantScope::binding($this->pdo);
        return $binding && (int)$binding['is_active']?$binding:null;
    }

    private function newsletterOwner(array $row): int
    {
        $binding=$this->newsletterBinding();
        return $binding?(int)($row['tenant_id']??$binding['legacy_tenant_id']):(new LeadTenantOwnership($this->pdo))->legacyTenant();
    }

    private function assertNewsletterOwner(array $row,int $owner): void
    {
        if($this->newsletterBinding() && $this->newsletterOwner($row)!==$owner)throw new RuntimeException('Newsletter und Lead haben unterschiedliche Mandantenzuordnungen.');
    }

    private function canonicalWhere(string $alias,string $owner): string
    {
        $binding=$this->newsletterBinding();
        return $binding?' AND COALESCE('.$alias.'.tenant_id,'.(int)$binding['legacy_tenant_id'].')='.$owner:'';
    }

    public function authorize(array $campaign,int $actor,bool $write=false): ?LeadRecordAccess
    {
        $tenant=$this->tenant($campaign);if($tenant===null)return null;
        $access=new LeadRecordAccess($this->pdo,$actor,$tenant);
        if(!$access->allowed($write))throw new RuntimeException('Kein Zugriff auf diese Leadkampagne.',403);
        if((int)($campaign['system_lead_id']??0)>0)$access->requireRecord((int)$campaign['system_lead_id'],$write,true);
        elseif($write)$access->requireCreate();
        return $access;
    }

    /** Within the existing save/queue transaction; the captured owner never follows a later tab switch. */
    public function bind(int $campaignId,LeadRecordAccess $access,bool $queued=false,bool $new=false): void
    {
        if(!LeadTenantMode::enabled())return;
        $access->requireCreate();
        $s=$this->pdo->prepare('SELECT * FROM newsletter_campaigns WHERE id=? FOR UPDATE');$s->execute([$campaignId]);
        $campaign=$s->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Kampagne nicht gefunden.');
        $this->assertNewsletterOwner($campaign,$access->tenant);
        $owner=$new?null:$this->tenant($campaign);
        if($owner!==null && $owner!==$access->tenant)throw new RuntimeException('Der Mandant einer Leadkampagne darf nicht geändert werden.');
        if((int)($campaign['system_lead_id']??0)>0)$access->requireRecord((int)$campaign['system_lead_id'],true,true);
        $s=$this->pdo->prepare('SELECT tenant_id FROM tenant_lead_newsletter_campaigns WHERE campaign_id=? FOR UPDATE');$s->execute([$campaignId]);
        $stored=(int)$s->fetchColumn();
        if($stored && $stored!==$access->tenant)throw new RuntimeException('Der Mandant einer Leadkampagne darf nicht geändert werden.');
        if(!$stored)$this->pdo->prepare('INSERT INTO tenant_lead_newsletter_campaigns(campaign_id,tenant_id,created_by) VALUES(?,?,?)')->execute([$campaignId,$access->tenant,$access->actor]);
        if($queued)$this->pdo->prepare('UPDATE tenant_lead_newsletter_campaigns SET queued_by=? WHERE campaign_id=?')->execute([$access->actor,$campaignId]);
    }

    /** The queue uses its persisted actor; no anonymous worker or browser default may grant access. */
    public function deliveryActor(array $campaign): int
    {
        $s=$this->pdo->prepare('SELECT queued_by FROM tenant_lead_newsletter_campaigns WHERE campaign_id=?');$s->execute([(int)$campaign['id']]);
        $saved=(int)$s->fetchColumn();$dispatch=(int)($campaign['dispatch_actor_id']??0);
        if($saved && $dispatch && $saved!==$dispatch)throw new RuntimeException('Widersprüchlicher Benutzerbezug in der Versandqueue.');
        return $dispatch?:($saved?:(int)($campaign['created_by']??0));
    }

    public function filter(int $actor,int $tenant,string $alias='c'): array
    {
        if(!preg_match('/^[a-z][a-z_]*$/D',$alias))throw new \InvalidArgumentException('Ungültiger Kampagnenbezug.');
        if(!LeadTenantMode::enabled())return ['where'=>'1=1','params'=>[]];
        $owner=$this->ownerSql($alias);
        $permission=TenantScopeReadFilter::forUser($actor,$tenant,'leads','lead_newsletter_');
        $sameLead='(COALESCE('.$alias.'.system_lead_id,0)=0 OR EXISTS(SELECT 1 FROM leads bound_lead WHERE bound_lead.id='.$alias.'.system_lead_id AND bound_lead.tenant_id=:newsletter_lead_tenant))';
        return ['where'=>'(('.$owner.' IS NULL AND COALESCE('.$alias.'.system_lead_id,0)=0) OR ('.$owner.'=:newsletter_tenant AND '.$sameLead.' AND '.$permission['where'].$this->canonicalWhere($alias,$owner).'))',
            'params'=>[':newsletter_tenant'=>$tenant,':newsletter_lead_tenant'=>$tenant]+$permission['params']];
    }

    /** Select runnable lead campaigns using each saved queue actor, before LIMIT. */
    public function workerFilter(string $alias='c'): array
    {
        if(!preg_match('/^[a-z][a-z_]*$/D',$alias))throw new \InvalidArgumentException('Ungültiger Kampagnenbezug.');
        if(!LeadTenantMode::enabled())return ['where'=>'1=1','params'=>[]];
        $owner=$this->ownerSql($alias);
        $saved='(SELECT nq.queued_by FROM tenant_lead_newsletter_campaigns nq WHERE nq.campaign_id='.$alias.'.id)';
        $actor='COALESCE('.($this->newsletterBinding()?$alias.'.dispatch_actor_id,':'').$saved.','.$alias.'.created_by)';
        $actorMatch=$this->newsletterBinding()?' AND ('.$saved.' IS NULL OR '.$alias.'.dispatch_actor_id IS NULL OR '.$saved.'='.$alias.'.dispatch_actor_id)':'';
        $permission=TenantScopeReadFilter::forUser(0,0,'leads','newsletter_worker_',3);
        $where=strtr($permission['where'],[':newsletter_worker_actor'=>$actor,':newsletter_worker_permission_tenant'=>$owner]);
        unset($permission['params'][':newsletter_worker_actor'],$permission['params'][':newsletter_worker_permission_tenant']);
        $source='(COALESCE('.$alias.'.system_lead_id,0)=0 OR EXISTS(SELECT 1 FROM leads source_lead WHERE source_lead.id='.$alias.'.system_lead_id AND source_lead.tenant_id='.$owner.' AND source_lead.deleted_at IS NULL))';
        return ['where'=>'(('.$owner.' IS NULL AND COALESCE('.$alias.'.system_lead_id,0)=0) OR ('.$owner.' IS NOT NULL AND '.$source.' AND '.$where.$this->canonicalWhere($alias,$owner).$actorMatch.'))','params'=>$permission['params']];
    }

    private function ownerSql(string $alias): string
    {
        $legacy=(new LeadTenantOwnership($this->pdo))->legacyTenant();
        $fallback=$this->newsletterBinding()?'COALESCE('.$alias.'.tenant_id,'.$legacy.')':(string)$legacy;
        return 'COALESCE((SELECT nl.tenant_id FROM tenant_lead_newsletter_campaigns nl WHERE nl.campaign_id='.$alias.'.id),'
            .'(SELECT l.tenant_id FROM leads l WHERE l.id='.$alias.'.system_lead_id),'
            .'CASE WHEN '.$alias.'.recipient_mode="system" AND JSON_VALID('.$alias.'.direct_recipients_json) AND JSON_UNQUOTE(JSON_EXTRACT('.$alias.'.direct_recipients_json, "$[0].workflow"))="company_presentation" THEN '.$fallback.' END)';
    }

    public function templateTenant(array $template): ?int
    {
        if(!LeadTenantMode::enabled())return null;
        $s=$this->pdo->prepare('SELECT tenant_id FROM tenant_lead_newsletter_templates WHERE template_id=?');$s->execute([(int)$template['id']]);
        $tenant=(int)$s->fetchColumn();
        $presentation=array_key_exists('category',$template)?$template['category']==='presentation':($template['name']??'')==='Firmenvorstellung';
        if($tenant)$this->assertNewsletterOwner($template,$tenant);
        return $tenant ?: ($presentation?$this->newsletterOwner($template):null);
    }

    /** A category change never erases an already recorded owner. */
    public function authorizeTemplate(array $template,?LeadRecordAccess $access,bool $write=false): void
    {
        $tenant=$this->templateTenant($template);
        if($tenant===null)return;
        if(!$access || $access->tenant!==$tenant || !$access->allowed($write))throw new RuntimeException('Die Newsletter-Vorlage wurde nicht gefunden oder ist nicht verfügbar.',404);
        if($write)$access->requireCreate();
    }

    public function bindTemplate(int $id,LeadRecordAccess $access,bool $new=false): void
    {
        if(!LeadTenantMode::enabled())return;
        $access->requireCreate();
        $s=$this->pdo->prepare('SELECT * FROM newsletter_campaign_templates WHERE id=? FOR UPDATE');$s->execute([$id]);
        $template=$s->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Vorlage nicht gefunden.');
        $this->assertNewsletterOwner($template,$access->tenant);
        if(!$new)$this->authorizeTemplate($template,$access,true);
        $s=$this->pdo->prepare('SELECT tenant_id FROM tenant_lead_newsletter_templates WHERE template_id=? FOR UPDATE');$s->execute([$id]);
        $stored=(int)$s->fetchColumn();
        if($stored && $stored!==$access->tenant)throw new RuntimeException('Der Mandant einer Vorlage darf nicht geändert werden.');
        if(!$stored)$this->pdo->prepare('INSERT INTO tenant_lead_newsletter_templates(template_id,tenant_id,created_by) VALUES(?,?,?)')->execute([$id,$access->tenant,$access->actor]);
    }

    public function templateFilter(?LeadRecordAccess $access,bool $categoryColumn=true): array
    {
        if(!LeadTenantMode::enabled())return ['where'=>'1=1','params'=>[]];
        $legacy=(new LeadTenantOwnership($this->pdo))->legacyTenant();
        $fallback=$this->newsletterBinding()?'COALESCE(t.tenant_id,'.$legacy.')':(string)$legacy;
        $owner='COALESCE((SELECT nt.tenant_id FROM tenant_lead_newsletter_templates nt WHERE nt.template_id=t.id),CASE WHEN '.($categoryColumn?'t.category="presentation"':'t.name="Firmenvorstellung"').' THEN '.$fallback.' END)';
        if(!$access)return ['where'=>$owner.' IS NULL','params'=>[]];
        $permission=TenantScopeReadFilter::forUser($access->actor,$access->tenant,'leads','newsletter_template_');
        return ['where'=>'('.$owner.' IS NULL OR ('.$owner.'=:newsletter_template_owner AND '.$permission['where'].$this->canonicalWhere('t',$owner).'))',
            'params'=>[':newsletter_template_owner'=>$access->tenant]+$permission['params']];
    }
}
