<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use RuntimeException;

/** Additive, resumable preparation. Existing NULL ownership is permanently bound to Wenzel. */
final class TenantNewsletterSchema
{
    public function __construct(private readonly PDO $pdo,private readonly string $root){}
    public function install():void
    {
        $this->pdo->exec('SET SESSION lock_wait_timeout=5');
        $sql=file_get_contents($this->root.'/_database/migrations/384_tenant_newsletter_policy.sql');
        if($sql===false)throw new RuntimeException('Newsletter-Migration fehlt.');
        foreach(\App\Database\MigrationRunner::splitStatements($sql) as $statement)$this->pdo->exec($statement);
    }
    public function bind(int $actor):void
    {
        $this->pdo->beginTransaction();
        try{
            (new TenantNewsletterPolicy($this->pdo))->authorizeAdministrator($actor,true);
            $id=(int)$this->pdo->query("SELECT id FROM app_tenants WHERE code='wenzel' FOR UPDATE")->fetchColumn();
            if(!$id)throw new RuntimeException('Wenzel-Bestandsmandant fehlt.');
            $s=$this->pdo->query('SELECT legacy_tenant_id FROM tenant_newsletter_binding WHERE id=1 FOR UPDATE');$old=$s->fetchColumn();
            if($old!==false&&(int)$old!==$id)throw new RuntimeException('Bestandsbindung darf nicht geändert werden.');
            $this->pdo->prepare('INSERT IGNORE INTO tenant_newsletter_binding(id,legacy_tenant_id,is_active) VALUES(1,?,0)')->execute([$id]);
            $this->pdo->commit();
            $policy=new TenantNewsletterPolicy($this->pdo);
            foreach($this->pdo->query("SELECT id,code FROM app_tenants WHERE code IN ('wenzel','globalmind')")->fetchAll(PDO::FETCH_ASSOC) as $t){
                $state=$policy->read((int)$t['id']);if($state['revision']===0)$policy->save($actor,(int)$t['id'],0,$t['code']==='wenzel'?array_keys(TenantNewsletterPolicy::TYPES):['presentation']);
            }
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    /** One-way activation: returning to an unscoped module would expose other tenants. */
    public function activate(int $actor):void
    {
        (new TenantNewsletterPolicy($this->pdo))->authorizeAdministrator($actor);
        if((int)$this->pdo->query("SELECT GET_LOCK('weconnect_newsletter_queue',0)")->fetchColumn()!==1)
            throw new RuntimeException('Newsletter-Queue läuft gerade. Aktivierung nach deren Abschluss erneut starten.');
        try{
            $this->pdo->beginTransaction();
            (new TenantNewsletterPolicy($this->pdo))->authorizeAdministrator($actor,true);
            $binding=$this->pdo->query('SELECT * FROM tenant_newsletter_binding WHERE id=1 FOR UPDATE')->fetch(PDO::FETCH_ASSOC);
            if(!$binding)throw new RuntimeException('Zuerst Schema und Bestandsbindung vorbereiten.');
            $id=(int)$this->pdo->query("SELECT id FROM app_tenants WHERE code='wenzel'")->fetchColumn();
            if($id!==(int)$binding['legacy_tenant_id'])throw new RuntimeException('Bestandsbindung stimmt nicht überein.');
            if((new TenantNewsletterPolicy($this->pdo))->read($id)['revision']<1)throw new RuntimeException('Wenzel-Versandarten fehlen.');
            foreach(NewsletterTenantScope::TABLES as $table)$this->pdo->query('SELECT tenant_id FROM '.$table.' LIMIT 0');
            $this->pdo->query('SELECT tenant_id FROM leads LIMIT 0')->fetchAll();
            $this->pdo->query('SELECT dispatch_kind,dispatch_actor_id,dispatch_restricted_view,dispatch_view_role_id FROM newsletter_campaigns LIMIT 0');
            $this->pdo->query('SELECT setting_key,setting_value FROM tenant_newsletter_settings LIMIT 0')->fetchAll();
            $this->pdo->query('SELECT tenant_id,email FROM tenant_newsletter_suppressions LIMIT 0')->fetchAll();
            $this->assertLeadBindings($id);
            if(!(int)$binding['is_active'])$this->pdo->prepare('UPDATE tenant_newsletter_binding SET is_active=1,activated_by=?,activated_at=NOW() WHERE id=1')->execute([$actor]);
            $this->pdo->commit();
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
        finally{$this->pdo->query("SELECT RELEASE_LOCK('weconnect_newsletter_queue')");}
    }

    /** Never reinterpret an existing explicit Lead owner when enabling the general module. */
    private function assertLeadBindings(int $legacy):void
    {
        foreach(['newsletter_campaigns'=>'tenant_lead_newsletter_campaigns','newsletter_campaign_templates'=>'tenant_lead_newsletter_templates'] as $table=>$bindings){
            if(!\App\Core\DatabaseSchema::cachedTableExists($this->pdo,$bindings))continue;
            $key=$table==='newsletter_campaigns'?'campaign_id':'template_id';
            $extra=$table==='newsletter_campaigns'?' OR (n.dispatch_actor_id IS NOT NULL AND m.queued_by IS NOT NULL AND n.dispatch_actor_id<>m.queued_by)':'';
            $q=$this->pdo->prepare('SELECT n.id FROM '.$table.' n JOIN '.$bindings.' m ON m.'.$key.'=n.id WHERE COALESCE(n.tenant_id,?)<>m.tenant_id'.$extra.' LIMIT 1 FOR UPDATE');
            $q->execute([$legacy]);
            if($q->fetchColumn()!==false)throw new RuntimeException('Newsletter- und Lead-Zuordnungen widersprechen einander. Bestehende ausdrückliche Zuordnungen vor Aktivierung abgleichen; Inhalte und Versandhistorie nicht neu zuordnen.');
        }
        $q=$this->pdo->prepare('SELECT c.id FROM newsletter_campaigns c JOIN leads l ON l.id=c.system_lead_id WHERE COALESCE(c.tenant_id,?)<>COALESCE(l.tenant_id,?) LIMIT 1 FOR UPDATE');
        $q->execute([$legacy,$legacy]);
        if($q->fetchColumn()!==false)throw new RuntimeException('Eine Newsletter-Kampagne verweist auf einen Lead eines anderen Mandanten. Aktivierung abgebrochen.');
    }

}
