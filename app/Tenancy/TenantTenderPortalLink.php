<?php
declare(strict_types=1);
namespace App\Tenancy;
use PDO;
use App\Services\{TenderPortalService,TenderCredentialService,CustomerAccessCipher};

/** Links a tender to an existing or automatically registered portal of the same tenant. */
final class TenantTenderPortalLink
{
    public const FIELDS=['portal_id','tender_link','portal_username','portal_password','clear_portal_password'];
    public function __construct(private PDO $pdo) {}
    public static function ready(PDO $pdo): bool
    {
        try{$pdo->query('SELECT tenant_id FROM tender_portals LIMIT 0');$pdo->query('SELECT tender_id FROM tenant_tender_portal_links LIMIT 0');$pdo->query('SELECT request_key FROM tenant_tender_portal_writes LIMIT 0');$pdo->query('SELECT cycle_hash FROM tenant_tender_reminder_deliveries LIMIT 0');return true;}catch(\PDOException){return false;}
    }
    public function read(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $s=$this->pdo->prepare('SELECT tender_link,portal_username,portal_password_encrypted FROM tenders WHERE id=? AND tenant_id=?');$s->execute([$tender,$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        $link=$this->pdo->prepare('SELECT portal_id FROM tenant_tender_portal_links WHERE tenant_id=? AND tender_id=?');$link->execute([$tenant,$tender]);$row['portal_id']=(int)$link->fetchColumn();
        $row['expected']=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));$row['has_password']=!empty($row['portal_password_encrypted']);unset($row['portal_password_encrypted']);return $row;
    }
    /** Read only the assigned portal label/URL; credentials and write permissions are unrelated. */
    public function selectedPortal(int $actor,int $tenant,int $tender): ?array
    {
        $parent=(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender);
        $statement=$this->pdo->prepare('SELECT p.name,p.url FROM tenant_tender_portal_links l JOIN tender_portals p ON p.id=l.portal_id AND p.tenant_id=l.tenant_id WHERE l.tenant_id=? AND l.tender_id=? AND p.customer_id=?');
        $statement->execute([$tenant,$tender,$parent['customer_id']]);
        return $statement->fetch(PDO::FETCH_ASSOC)?:null;
    }
    public function choices(int $actor,int $tenant,int $customer): array
    {
        (new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);
        (new TenantTenderWorkspace($this->pdo))->customer($actor,$tenant,$customer);
        if(!self::ready($this->pdo))return [];
        $s=$this->pdo->prepare('SELECT id,name,url,is_active FROM tender_portals WHERE tenant_id=? AND customer_id=? ORDER BY is_active DESC,name,id');
        $s->execute([$tenant,$customer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }
    public function fingerprint(array $input): string
    {
        return hash_hmac('sha256',json_encode($input,JSON_THROW_ON_ERROR),CustomerAccessCipher::key($this->pdo));
    }
    public function save(int $actor,int $tenant,int $tender,string $expected,array $input,bool $created=false,bool $specific=false): void
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Portalzuordnung benötigt die Ausschreibungstransaktion.');
        (new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);
        $parent=(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender,true);
        if(!$created&&!hash_equals($this->read($actor,$tenant,$tender)['expected'],$expected))throw new PermissionConflict('Portalangaben wurden geändert. Bitte neu laden.');
        foreach(self::FIELDS as $key)if(isset($input[$key])&&!is_string($input[$key]))throw new \InvalidArgumentException('Ungültige Portalangabe.');
        $portalId=$input['portal_id']??'0';
        if(!preg_match('/^\d+$/D',$portalId))throw new \InvalidArgumentException('Ungültige Portalauswahl.');
        $portalId=(int)$portalId;
        $url=trim($input['tender_link']??'');$username=trim($input['portal_username']??'');$password=$input['portal_password']??'';
        if(strlen($url)>2048||mb_strlen($username)>255||strlen($password)>4096)throw new \InvalidArgumentException('Portalangabe zu lang.');
        $s=$this->pdo->prepare('SELECT portal_password_encrypted FROM tenders WHERE id=? AND tenant_id=?');$s->execute([$tender,$tenant]);$encrypted=(string)$s->fetchColumn();
        if($specific&&$password===''){
            $current=$this->read($actor,$tenant,$tender);
            if($url!==(string)$current['tender_link']||$username!==(string)$current['portal_username'])$encrypted='';
        }
        if($password!=='')$encrypted=TenderCredentialService::portalPasswordEncrypt($password,$this->pdo);
        elseif(!empty($input['clear_portal_password']))$encrypted='';
        $service=new TenderPortalService(new TenantTenderPortalAccess($actor,$tenant));
        if($portalId){
            $s=$this->pdo->prepare('SELECT id,url,username,password_encrypted,is_active FROM tender_portals WHERE id=? AND tenant_id=? AND customer_id=? FOR UPDATE');
            $s->execute([$portalId,$tenant,$parent['customer_id']]);$selected=$s->fetch(PDO::FETCH_ASSOC);
            if(!$selected)throw new \DomainException('Portal gehört nicht zum Unternehmen und Mandanten.');
            $current=$this->read($actor,$tenant,$tender);
            if(!$selected['is_active']&&(int)$current['portal_id']!==$portalId)throw new \DomainException('Inaktives Portal kann nicht neu zugeordnet werden.');
            // Explicit selection copies its encrypted credentials server-side, never through the browser.
            $url=$url!==''?$url:(string)$selected['url'];
            $parts=parse_url($url);
            if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||isset($parts['user'])||isset($parts['pass'])||preg_match('/[\x00-\x20\x7f]/',$url))throw new \DomainException('Ungültiger Ausschreibungslink.');
            $username=(string)$selected['username'];$encrypted=(string)$selected['password_encrypted'];$portal=$portalId;
        }else{
            $portal=$service->registerTender($this->pdo,$parent+['tender_link'=>$url,'portal_username'=>$username,'portal_password_encrypted'=>$encrypted,'owner_user_id'=>$actor],$actor,$specific);
        }
        $this->pdo->prepare('UPDATE tenders SET tender_link=?,portal_username=?,portal_password_encrypted=? WHERE id=? AND tenant_id=?')->execute([$url,$username,$encrypted,$tender,$tenant]);
        if($portal)$this->pdo->prepare('INSERT INTO tenant_tender_portal_links(tenant_id,tender_id,portal_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE portal_id=VALUES(portal_id)')->execute([$tenant,$tender,$portal]);
        else $this->pdo->prepare('DELETE FROM tenant_tender_portal_links WHERE tenant_id=? AND tender_id=?')->execute([$tenant,$tender]);
    }
}
