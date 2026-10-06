<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\{Auth,SysadminAccess};
use App\Core\{Database,DatabaseSchema};
use DomainException;
use PDO;

/** A verified tenant and actor, retained through UI, service calls and background delivery. */
final class NewsletterTenantScope
{
    public const TABLES=['newsletter_campaigns','newsletter_campaign_templates','newsletter_recipient_lists','newsletter_images','newsletter_global_attachments','newsletter_attachment_categories'];
    public function __construct(public readonly PDO $pdo,public readonly int $tenant,public readonly int $actor,public readonly int $legacyTenant,private readonly bool $worker=false,private readonly bool $restrictedView=false,private readonly ?int $viewRole=null) {}

    public static function binding(PDO $pdo): ?array
    {
        if(!DatabaseSchema::cachedTableExists($pdo,'tenant_newsletter_binding'))return null;
        return $pdo->query('SELECT legacy_tenant_id,is_active FROM tenant_newsletter_binding WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public static function request(PDO $pdo): ?self
    {
        $binding=self::binding($pdo);
        $actor=(int)($_SESSION['user_id']??0);
        $state=TenantWorkspace::enabled()?(new TenantWorkspace($pdo))->state($actor,$_SESSION):null;
        $current=(int)($state['current']['id']??0);
        if(!$binding || !(int)$binding['is_active']) {
            // Never let a new workspace fall through to the unisolated old module.
            if($current>0 && (string)($state['current']['code']??'')!=='wenzel')throw new DomainException('Dieser Versandbereich ist noch nicht freigegeben.');
            if(!$state && array_diff(TenantDomain::tenants((string)($_SERVER['HTTP_HOST']??''),false,$pdo),['wenzel']))throw new DomainException('Dieser Versandbereich ist noch nicht freigegeben.');
            return null;
        }
        if($current<1){
            if(TenantWorkspace::enabled())throw new DomainException('Bitte zuerst einen Arbeitsmandanten wählen.');
            $available=(new TenantAccess($pdo))->availableForUser($actor);
            $codes=TenantDomain::tenants((string)($_SERVER['HTTP_HOST']??''),false,$pdo);
            $available=array_values(array_filter($available,static fn($t)=>in_array($t['code'],$codes,true)));
            if(count($available)!==1)throw new DomainException('Bitte zuerst einen Arbeitsmandanten wählen.');
            $current=$available[0]['id'];
        }
        $scope=new self($pdo,$current,$actor,(int)$binding['legacy_tenant_id']);
        $scope->guard();return $scope;
    }
    public static function worker(PDO $pdo,array $campaign): self
    {
        $b=self::binding($pdo);
        if(!$b || !(int)$b['is_active'])throw new DomainException('Mandantenversand nicht freigegeben.');
        return new self($pdo,(int)($campaign['tenant_id']??$b['legacy_tenant_id']),(int)($campaign['dispatch_actor_id']??$campaign['created_by']??0),(int)$b['legacy_tenant_id'],true,(bool)($campaign['dispatch_restricted_view']??false),isset($campaign['dispatch_view_role_id'])?(int)$campaign['dispatch_view_role_id']:null);
    }
    public function legacy():bool{return $this->tenant===$this->legacyTenant;}
    private function sysadmin():bool
    {
        return (($this->worker&&!$this->restrictedView) || (!$this->worker&&!Auth::isViewAsActive()&&!Auth::isImpersonating())) && SysadminAccess::allows($this->pdo,$this->actor);
    }
    public function accessSql():string
    {
        $view=$this->worker&&$this->viewRole ? " AND EXISTS(SELECT 1 FROM role_permissions vrp JOIN permissions vp ON vp.id=vrp.permission_id WHERE vrp.role_id=".$this->viewRole." AND vp.code='newsletters.manage')" : '';
        return $view===''?$this->actorAccessSql():$this->actorAccessSql().$view;
    }
    private function actorAccessSql():string
    {
        return "EXISTS(SELECT 1 FROM users u JOIN app_tenants t ON t.id=".$this->tenant." LEFT JOIN user_tenant_memberships m ON m.user_id=u.id AND m.tenant_id=t.id WHERE u.id=".$this->actor." AND ".TenantAccess::ACTIVE_ACCESS_SQL." AND (".SysadminAccess::USER_SQL." OR EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=u.id AND (LOWER(r.code)='superadmin' OR LOWER(r.name)='superadmin' OR p.code='newsletters.manage'))))";
    }
    public function guard(bool $lock=false):void
    {
        if(!$this->worker && !Auth::can('newsletters.manage'))throw new DomainException('Zugriff nicht verfügbar.');
        if(!$lock && !(bool)$this->pdo->query('SELECT '.$this->accessSql())->fetchColumn())throw new DomainException('Zugriff nicht verfügbar.');
        if($lock){
            $s=$this->pdo->prepare('SELECT id FROM users WHERE id=? FOR UPDATE');$s->execute([$this->actor]);
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$this->tenant]);
            $s=$this->pdo->prepare('SELECT r.id FROM roles r JOIN user_roles ur ON ur.role_id=r.id LEFT JOIN role_permissions rp ON rp.role_id=r.id LEFT JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? FOR UPDATE');$s->execute([$this->actor]);
            $s=$this->pdo->prepare('SELECT tenant_id FROM user_tenant_memberships WHERE user_id=? AND tenant_id=? FOR UPDATE');$s->execute([$this->actor,$this->tenant]);
            $s=$this->pdo->prepare('SELECT role_id FROM user_roles WHERE user_id=? FOR UPDATE');$s->execute([$this->actor]);
            if($this->viewRole){$s=$this->pdo->prepare('SELECT role_id FROM role_permissions WHERE role_id=? FOR UPDATE');$s->execute([$this->viewRole]);}
            $s=$this->pdo->prepare('SELECT tenant_id FROM tenant_newsletter_policies WHERE tenant_id=? FOR UPDATE');$s->execute([$this->tenant]);
            if(!(bool)$this->pdo->query('SELECT '.$this->accessSql())->fetchColumn())throw new DomainException('Zugriff nicht verfügbar.');
        }
    }
    public function where(string $alias=''):string
    {
        if(!preg_match('/^[a-z_]*$/D',$alias))throw new \InvalidArgumentException('Invalid alias');
        $prefix=$alias===''?'':$alias.'.';
        return '(COALESCE('.$prefix.'tenant_id,'.$this->legacyTenant.')='.$this->tenant.' AND '.$this->accessSql().')';
    }
    public function types():array
    {
        $this->guard();
        return $this->sysadmin()?array_keys(TenantNewsletterPolicy::TYPES):(new TenantNewsletterPolicy($this->pdo))->read($this->tenant)['types'];
    }
    public function requireType(string $type):void
    {
        if(!in_array($type,$this->types(),true))throw new DomainException('Dieser Versand ist nicht verfügbar.');
    }
    public function general():bool{return count(array_diff($this->types(),['presentation']))>0;}
    public function campaigns(string $alias='c'):string
    {
        if(!preg_match('/^[a-z_]+$/D',$alias))throw new \InvalidArgumentException('Invalid alias');
        $types=$this->types();
        $quoted=implode(',',array_map($this->pdo->quote(...),$types));
        if($quoted==='')return '0=1';
        $type="COALESCE(NULLIF($alias.dispatch_kind,''),CASE WHEN $alias.recipient_mode='system' AND ($alias.direct_recipients_json LIKE '%\"workflow\":\"company_presentation\"%' OR EXISTS(SELECT 1 FROM leads nl WHERE nl.id=$alias.system_lead_id AND nl.source='company_presentation')) THEN 'presentation' ELSE $alias.design_style END)";
        return $this->where($alias).' AND '.$type.' IN ('.$quoted.') AND ('.$type."<>'presentation' OR $alias.design_style='info_mail' OR $alias.design_style IN (".$quoted.'))';
    }
    public function object(string $table,int $id):array
    {
        if(!in_array($table,self::TABLES,true))throw new \InvalidArgumentException('Invalid entity');
        $where=$table==='newsletter_campaigns'?$this->campaigns('n'):$this->where('n');
        $s=$this->pdo->prepare('SELECT n.* FROM '.$table.' n WHERE n.id=? AND '.$where.($this->pdo->inTransaction()?' FOR UPDATE':''));$s->execute([$id]);
        $row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Datensatz nicht verfügbar.');
        if($table==='newsletter_campaign_templates')$this->requireType(($row['category']??'')==='presentation'?'presentation':$row['design_style']);
        return $row;
    }
    public function customer(int $id):void
    {
        $this->guard();
        if(!(new TenantLeadLookupScope($this->pdo))->customerAllowed($this->tenant,$id))throw new DomainException('Unternehmen nicht verfügbar.');
    }
    public function lead(int $id):void
    {
        $s=$this->pdo->prepare('SELECT customer_id FROM leads WHERE id=? AND tenant_id=?');$s->execute([$id,$this->tenant]);
        $customer=$s->fetchColumn();if(!$customer)throw new DomainException('Lead nicht verfügbar.');$this->customer((int)$customer);
    }
    public function assertCampaign(array $c):void
    {
        if((int)($c['tenant_id']??$this->legacyTenant)!==$this->tenant)throw new DomainException('Datensatz nicht verfügbar.');
        $kind=$c['dispatch_kind']??'';
        if($kind===''){
            $direct=json_decode((string)($c['direct_recipients_json']??''),true)?:[];
            $presentation=($c['recipient_mode']??'')==='system'&&(($direct[0]['workflow']??'')==='company_presentation');
            if(!$presentation&&(int)($c['system_lead_id']??0)>0){$q=$this->pdo->prepare("SELECT source FROM leads WHERE id=?");$q->execute([(int)$c['system_lead_id']]);$presentation=$q->fetchColumn()==='company_presentation';}
            $kind=$presentation?'presentation':($c['design_style']??'');
        }
        if($kind==='presentation'){
            if(($c['recipient_mode']??'')!=='system'||(($c['design_style']??'')!=='info_mail'&&!in_array($c['design_style']??'',$this->types(),true)))throw new DomainException('Ungültige Firmenvorstellung.');
            $this->customer((int)($c['system_customer_id']??0));
            if((int)($c['system_lead_id']??0)>0)$this->lead((int)$c['system_lead_id']);
        }
        $this->requireType($kind);
    }
    public function formFields():array
    {
        $_SESSION['tenant_permission_form_key']??=bin2hex(random_bytes(32));
        // Bound to the authenticated session key and live CSRF. Open drafts do not expire mid-edit.
        $signed=PermissionFormContext::sign(['actor'=>$this->actor,'tenant'=>$this->tenant,'type'=>'newsletter','expires'=>PHP_INT_MAX,'revision'=>$_SESSION['tenant_workspace']['revision']??''],$_SESSION['tenant_permission_form_key']);
        return ['newsletter_context'=>$signed['context'],'newsletter_signature'=>$signed['signature']];
    }
    public function verifyForm(array $input):void
    {
        // Pre-rollout forms existed only in the Wenzel module. Their IDs and types
        // still pass the same live tenant checks; an unsigned request can never target another tenant.
        if($this->legacy()&&!array_key_exists('newsletter_context',$input)&&!array_key_exists('newsletter_signature',$input))return;
        foreach(['newsletter_context','newsletter_signature'] as $k)if(!is_string($input[$k]??null))throw new DomainException('Formular bitte neu laden.');
        $c=PermissionFormContext::verify($input['newsletter_context'],$input['newsletter_signature'],$_SESSION['tenant_permission_form_key']??'',$this->actor);
        if(($c['type']??null)!=='newsletter'||($c['tenant']??null)!==$this->tenant)throw new PermissionConflict('Arbeitsmandant wurde geändert. Bitte zum ursprünglichen Mandanten zurückwechseln und erneut speichern.');
    }
    public static function menuTypes():array
    {
        try {return self::request(Database::pdo())?->types()??array_keys(TenantNewsletterPolicy::TYPES);}catch(\Throwable){return [];}
    }
}
