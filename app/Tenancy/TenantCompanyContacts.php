<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\OfferBlockPageFlowService;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

final class TenantCompanyContacts
{
    public const CENTRAL = ['company_name','street','zip','city','country','phone','email','website','uid','company_register','court','legal_notes','certifications'];
    public const BRANCH = ['name','street','zip','city','country','phone','email'];
    public const SIGNATURE = ['website_url','logo_url','address','extra','phone','uid','company_register','court','legal_notes','certifications'];
    public function __construct(private PDO $pdo) {}
    public function ready(): bool { return DatabaseSchema::cachedTableExists($this->pdo,'tenant_company_contact_audit'); }
    public function authorize(int $actor,bool $lock=false): void { (new TenantRegistry($this->pdo))->authorize($actor,$lock); }
    public function tenants(int $actor): array {
        $this->authorize($actor);
        return $this->pdo->query('SELECT id,name,code FROM app_tenants ORDER BY name,id')->fetchAll(PDO::FETCH_ASSOC);
    }
    /** No session/host fallback for an explicitly assigned offer. */
    public function tenantForOffer(array $offer=[]): int {
        if (array_key_exists('tenant_id',$offer)) {
            $id=(int)$offer['tenant_id'];
            if($id<1)throw new DomainException('Angebotsmandant fehlt.');
            return $id;
        }
        $offerId=(int)($offer['id']??$offer['offer_id']??0);
        if($offerId>0 && DatabaseSchema::cachedHasColumn($this->pdo,'offers','tenant_id')) {
            $s=$this->pdo->prepare('SELECT tenant_id FROM offers WHERE id=?');$s->execute([$offerId]);
            $id=(int)$s->fetchColumn();if($id<1)throw new DomainException('Angebotsmandant fehlt.');return $id;
        }
        if(OfferReadMode::enabled())throw new DomainException('Expliziter Mandantenbezug für Firmendaten erforderlich.');
        return TenantLegacyOwner::id($this->pdo);
    }
    public function load(int $tenant): array {
        $s=$this->pdo->prepare('SELECT t.id,t.name,c.central_json,c.branches_json,c.pdf_title,c.page_break_mode,c.revision FROM app_tenants t LEFT JOIN tenant_company_contacts c ON c.tenant_id=t.id WHERE t.id=?');$s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Mandant nicht gefunden.');
        return ['tenant_id'=>$tenant,'name'=>$row['name'],'central'=>array_replace(array_fill_keys(self::CENTRAL,''),$row['central_json']?json_decode($row['central_json'],true,32,JSON_THROW_ON_ERROR):[]),
            'branches'=>$row['branches_json']?json_decode($row['branches_json'],true,32,JSON_THROW_ON_ERROR):[],
            'pdf_title'=>$row['pdf_title']??'Firmenkontakt','page_break_mode'=>$row['page_break_mode']??'none','revision'=>(int)($row['revision']??0)];
    }
    /** Only explicitly assigned offering companies, plus preserved Wenzel legacy assignments. */
    public function companies(int $tenant): array {
        $resource=DatabaseSchema::cachedTableExists($this->pdo,'tenant_offer_resources');
        $extra=$resource?" OR EXISTS(SELECT 1 FROM tenant_offer_resources r WHERE r.resource_kind='company' AND r.resource_id=c.id AND r.owner_tenant_id=:owner) OR EXISTS(SELECT 1 FROM tenant_offer_resource_grants g WHERE g.resource_kind='company' AND g.resource_id=c.id AND g.tenant_id=:grantee)":'';
        $identity=DatabaseSchema::cachedTableExists($this->pdo,'tenant_company_identity_assignments');
        $identityFilter=$identity?' AND NOT EXISTS(SELECT 1 FROM tenant_company_identity_assignments a WHERE a.company_id=c.id AND a.tenant_id<>:identity_tenant)':'';
        $validity=\App\Services\OfferValidityRevocation::companyReady($this->pdo)?',c.'.implode(',c.',\App\Services\OfferValidityRevocation::COMPANY_COLUMNS):'';
        $s=$this->pdo->prepare('SELECT c.id,c.name,c.number_prefix,c.is_active'.$validity.',s.values_json FROM offer_companies c LEFT JOIN tenant_company_signatures s ON s.company_id=c.id AND s.tenant_id=:tenant WHERE (s.company_id IS NOT NULL'.$extra.')'.$identityFilter.' ORDER BY c.id');
        $params=$resource?['tenant'=>$tenant,'owner'=>$tenant,'grantee'=>$tenant]:['tenant'=>$tenant];
        if($identity)$params['identity_tenant']=$tenant;
        $s->execute($params);
        $rows=$s->fetchAll(PDO::FETCH_ASSOC);
        foreach($rows as &$row){$v=$row['values_json']?json_decode($row['values_json'],true,32,JSON_THROW_ON_ERROR):[];foreach(self::SIGNATURE as $key)$row['signature_'.$key]=$v[$key]??'';}
        return $rows;
    }
    private static function clean(mixed $input,array $keys): array {
        if(!is_array($input)||array_diff(array_keys($input),$keys))throw new InvalidArgumentException('Ungültige Firmendatenfelder.');
        $out=[];foreach($keys as $key){$v=$input[$key]??'';if(!is_string($v)||strlen($v)>20000||!mb_check_encoding($v,'UTF-8')||str_contains($v,"\0"))throw new InvalidArgumentException('Ungültiger Firmenkontaktwert.');
            if(in_array($key,['legal_notes','certifications'],true)&&function_exists('editorjs_is_json')&&\editorjs_is_json($v))$v=\editorjs_plain_text($v);
            $out[$key]=trim($v);
        }
        foreach(['website','website_url','logo_url'] as $key)if(!empty($out[$key]) && !preg_match('~^https?://[^\s]+$~iD',$out[$key]) && !($key==='logo_url'&&preg_match('~^/(?!/)[^\s]*$~D',$out[$key])))throw new InvalidArgumentException('Website und Logo benötigen eine gültige HTTP-/HTTPS-Adresse.');
        if(!empty($out['email'])&&!filter_var($out['email'],FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Ungültige E-Mail-Adresse.');
        return $out;
    }
    public function save(int $actor,int $tenant,int $expected,array $input): void {
        $central=self::clean($input['central']??null,self::CENTRAL);
        if($central['company_name']==='')throw new InvalidArgumentException('Firmenname fehlt.');
        $branches=$input['branches']??[];
        if(!is_array($branches)||count($branches)>100)throw new InvalidArgumentException('Ungültige Niederlassungen.');
        $clean=[];foreach($branches as $branch){$row=self::clean($branch,self::BRANCH);if(implode('',$row)!=='')$clean[]=$row;}
        $title=$input['pdf_title']??'Firmenkontakt';$mode=$input['page_break_mode']??'none';
        if(!is_string($title)||trim($title)===''||mb_strlen($title)>190||!is_string($mode)||!array_key_exists($mode,OfferBlockPageFlowService::options()))throw new InvalidArgumentException('Ungültige PDF-Einstellungen.');
        $signatures=$input['company_signature']??[];if(!is_array($signatures))throw new InvalidArgumentException('Ungültige Signaturdaten.');
        $validityInput=$input['company_validity']??[];if(!is_array($validityInput))throw new InvalidArgumentException('Ungültige Gültigkeitseinstellungen.');
        $validity=[];foreach($validityInput as $id=>$values){if(!ctype_digit((string)$id))throw new InvalidArgumentException('Ungültige Gültigkeitseinstellungen.');$validity[(int)$id]=\App\Services\OfferValidityRevocation::cleanCompanyInput($values);}
        if($validity&&!\App\Services\OfferValidityRevocation::companyReady($this->pdo))throw new DomainException('Die Gültigkeitseinstellungen benötigen das Datenbankupdate 489_offer_validity_revocable.sql.');
        $this->pdo->beginTransaction();
        try {
            $this->authorize($actor,true);
            $s=$this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');$s->execute([$tenant]);if(!$s->fetchColumn())throw new DomainException('Mandant nicht gefunden.');
            $before=$this->load($tenant);if($before['revision']!==$expected)throw new PermissionConflict('Firmendaten wurden inzwischen geändert. Bitte neu laden.');
            $companies=$this->companies($tenant);$allowed=array_column($companies,'id');$sig=[];
            foreach($signatures as $id=>$values){if(!ctype_digit((string)$id)||!in_array((int)$id,array_map('intval',$allowed),true))throw new DomainException('Anbietendes Unternehmen gehört nicht zum Mandanten.');$sig[(int)$id]=self::clean($values,self::SIGNATURE);}
            $before['signatures']=$companies;
            $json=static fn($v)=>json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $this->pdo->prepare('INSERT INTO tenant_company_contacts(tenant_id,central_json,branches_json,pdf_title,page_break_mode,revision) VALUES(?,?,?,?,?,1) ON DUPLICATE KEY UPDATE central_json=VALUES(central_json),branches_json=VALUES(branches_json),pdf_title=VALUES(pdf_title),page_break_mode=VALUES(page_break_mode),revision=revision+1')->execute([$tenant,$json($central),$json($clean),trim($title),$mode]);
            foreach($validity as $id=>$v){if(!in_array($id,array_map('intval',$allowed),true))throw new DomainException('Anbietendes Unternehmen gehört nicht zum Mandanten.');$this->pdo->prepare('UPDATE offer_companies SET validity_revocable_enabled=?,validity_revocable_default=?,validity_revocable_label=?,validity_revocable_text=? WHERE id=?')->execute([$v['validity_revocable_enabled'],$v['validity_revocable_default'],$v['validity_revocable_label'],$v['validity_revocable_text'],$id]);}
            foreach($sig as $id=>$v)$this->pdo->prepare('INSERT INTO tenant_company_signatures(tenant_id,company_id,values_json) VALUES(?,?,?) ON DUPLICATE KEY UPDATE values_json=VALUES(values_json)')->execute([$tenant,$id,$json($v)]);
            $after=$this->load($tenant);$after['signatures']=$this->companies($tenant);
            $this->pdo->prepare('INSERT INTO tenant_company_contact_audit(tenant_id,actor_id,before_values,after_values) VALUES(?,?,?,?)')->execute([$tenant,$actor,$json($before),$json($after)]);
            $this->pdo->commit();
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function signatureValues(array $offer,array $fallback,array $server=[]): array {
        $tenant=$this->tenantForOffer($offer);$profile=$this->load($tenant);$c=$profile['central'];
        $companyId=(int)($offer['offer_company_id']??0);
        if(!$companyId&&($id=(int)($offer['id']??$offer['offer_id']??0))>0){$s=$this->pdo->prepare('SELECT offer_company_id FROM offers WHERE id=?');$s->execute([$id]);$companyId=(int)$s->fetchColumn();}
        $sig=[];$name=$c['company_name'];
        foreach($this->companies($tenant) as $company)if((int)$company['id']===$companyId){$sig=json_decode($company['values_json']??'{}',true)?:[];$name=$company['name'];break;}
        $map=['phone'=>'company_phone','uid'=>'company_uid','company_register'=>'company_register','court'=>'company_court','legal_notes'=>'company_legal_notes','certifications'=>'company_certifications'];
        foreach($map as $key=>$target)$fallback[$target]=($sig[$key]??'')!==''?$sig[$key]:$c[$key];
        $url=($sig['website_url']??'')?:$c['website'];
        $fallback['company']=$name;$fallback['url']=$url;$fallback['website']=preg_replace('~^https?://~i','',$url);
        $fallback['logo_url']=$sig['logo_url']??'';
        if(str_starts_with($fallback['logo_url'],'/'))$fallback['logo_url']=rtrim(\App\Services\ApplicationUrlService::publicBase($server),'/').$fallback['logo_url'];
        $fallback['extra']=$sig['extra']??'';
        $fallback['office']=($sig['address']??'')?:implode(' | ',array_filter([$c['street'],trim($c['zip'].' '.$c['city']),$c['country']]));
        return $fallback;
    }
}
