<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\Env;
use App\Services\UploadFilename;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use InvalidArgumentException;
use PDO;

/** Revocable bearer links to an immutable copy of one approved tender package. */
final class TenantTenderPublicLink
{
    private const LIMIT=35*1024*1024;
    private array $createdFiles=[];

    public function __construct(private PDO $pdo,private string $root) {}

    public function allowed(int $actor,int $tenant,int $tender): bool
    {
        $filter=TenantScopeReadFilter::forUser($actor,$tenant,'tenders.public_link','public_link_',3);
        $s=$this->pdo->prepare('SELECT '.$filter['where']);$s->execute($filter['params']);
        if(!$s->fetchColumn())return false;
        try{(new TenantTenderWorkspace($this->pdo))->requireWrite($actor,$tenant);(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);return true;}
        catch(DomainException){return false;}
    }

    public function recipients(int $actor,int $tenant,int $tender): array
    {
        $parent=(new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare("SELECT c.id,TRIM(CONCAT_WS(' ',c.first_name,c.last_name)) AS name,c.email AS subline FROM customer_contacts c WHERE c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active') ORDER BY (c.id=?) DESC,c.last_name,c.first_name,c.id LIMIT 100");
        $s->execute([(int)$parent['customer_id'],(int)($parent['customer_contact_id']??0)]);$result=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row)if(filter_var(trim((string)$row['subline']),FILTER_VALIDATE_EMAIL)){$row['name']=trim((string)$row['name'])?:trim((string)$row['subline']);$result[]=$row;}
        return $result;
    }

    public function listing(int $actor,int $tenant,int $tender): array
    {
        (new TenantTenderDocuments($this->pdo,$this->root))->authorize($actor,$tenant,$tender);
        $s=$this->pdo->prepare("SELECT l.id,l.approval_id,l.file_name,l.size_bytes,l.package_sha256,l.expires_at,l.revoked_at,l.revoke_reason,l.created_at,l.recipient_name,l.recipient_email,u.name AS created_by_name,ru.name AS revoked_by_name,(SELECT COUNT(*) FROM tenant_tender_public_link_accesses x WHERE x.link_id=l.id) AS access_count,(SELECT MAX(x.occurred_at) FROM tenant_tender_public_link_accesses x WHERE x.link_id=l.id) AS last_accessed_at FROM tenant_tender_public_links l LEFT JOIN users u ON u.id=l.created_by LEFT JOIN users ru ON ru.id=l.revoked_by WHERE l.tenant_id=? AND l.tender_id=? ORDER BY l.id DESC");
        $s->execute([$tenant,$tender]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{id:int,token:?string} */
    public function create(int $actor,int $tenant,int $tender,int $round,string $expected,string $key,int $contact,int $validDays): array
    {
        return $this->issue($actor,$tenant,$tender,$round,$expected,$key,$contact,$validDays,true);
    }

    /** Called inside the durable delivery transaction; returns the exact archived package for the mail attachment. */
    public function forDelivery(int $actor,int $tenant,int $tender,int $round,string $expected,string $request,int $contact,?array $selectedIds=null): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Delivery link requires its delivery transaction.');
        if(!(new TenantTenderDelivery($this->pdo,$this->root))->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, die Ausschreibung per E-Mail einzureichen.');
        $days=max(1,min(365,(int)\App\Services\SettingsReader::offer($this->pdo,'tender_final_documents_link_valid_days','14',$tenant)));
        return $this->issue($actor,$tenant,$tender,$round,$expected,self::deliveryKey($request),$contact,$days,false,$selectedIds);
    }

    public static function deliveryKey(string $request): string
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$request))throw new InvalidArgumentException('Ungültiger Versandauftrag.');
        return substr(hash('sha256','tender-delivery-link:'.$request),0,32);
    }

    /** Run after the outer delivery transaction commits or rolls back. */
    public function cleanupDeliveryFiles(): void
    {
        if($this->pdo->inTransaction())throw new \LogicException('Delivery transaction still open.');
        $this->cleanup();
    }

    private function issue(int $actor,int $tenant,int $tender,int $round,string $expected,string $key,int $contact,int $validDays,bool $ownsTransaction,?array $selectedIds=null): array
    {
        if($round<1||$contact<1||$validDays<1||$validDays>($ownsTransaction?90:365)||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Empfänger, Laufzeit oder Freigabestand ungültig.');
        $payloadValues=[$tender,$round,$expected,$contact,$validDays];
        if($selectedIds!==null)$payloadValues[]=$selectedIds;
        $payload=hash('sha256',json_encode($payloadValues,JSON_THROW_ON_ERROR));
        if($ownsTransaction){
            if($this->pdo->inTransaction())throw new \LogicException('Public link owns transaction.');
            $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        }
        try{
            if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, einen Kundenlink für diese Ausschreibung anzulegen.');
            $parent=(new TenantTenderWorkspace($this->pdo))->find($actor,$tenant,$tender,true);
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_tender_public_links WHERE tenant_id=? AND created_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals((string)$prior['payload_hash'],$payload))throw new PermissionConflict('Linkformular bereits anders verwendet.');if($ownsTransaction)$this->pdo->commit();return ['id'=>(int)$prior['id'],'token'=>null];}
            if(!in_array((string)$parent['status_code'],['approval','submitted','won','lost'],true)||!hash_equals((new TenantTenderApproval($this->pdo,$this->root))->version($actor,$tenant,$tender),$expected))throw new PermissionConflict('Dokumentstand geändert. Bitte neu laden.');
            $s=$this->pdo->prepare("SELECT TRIM(CONCAT_WS(' ',c.first_name,c.last_name)) AS name,c.email FROM customer_contacts c WHERE c.id=? AND c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active') FOR UPDATE");$s->execute([$contact,(int)$parent['customer_id']]);$recipient=$s->fetch(PDO::FETCH_ASSOC);$email=trim((string)($recipient['email']??''));$name=trim((string)($recipient['name']??''))?:$email;
            if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254||mb_strlen($name)>255)throw new DomainException('Der gewählte Kundenansprechpartner hat keine gültige E-Mail-Adresse.');
            $package=(new TenantTenderApproval($this->pdo,$this->root))->packageDownload($actor,$tenant,$tender,$round,$selectedIds);
            if(strlen($package['bytes'])<1||strlen($package['bytes'])>self::LIMIT||!str_starts_with($package['bytes'],'PK'))throw new DomainException('Freigegebenes Paket ist nicht verfügbar.');
            $token=bin2hex(random_bytes(32));$stored=$this->write($tender,$package['bytes']);
            $expires=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->add(new DateInterval('P'.$validDays.'D'))->format('Y-m-d H:i:s.u');
            $fileName=$package['name'];
            $s=$this->pdo->prepare('INSERT INTO tenant_tender_public_links(tenant_id,tender_id,approval_id,created_by,recipient_contact_id,recipient_name,recipient_email,request_key,payload_hash,token_hash,storage_path,file_name,size_bytes,package_sha256,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $s->execute([$tenant,$tender,$round,$actor,$contact,$name,$email,$key,$payload,hash('sha256',$token),$stored['relative'],$fileName,strlen($package['bytes']),hash('sha256',$package['bytes']),$expires]);
            $s=$this->pdo->prepare('SELECT id FROM tenant_tender_public_links WHERE tenant_id=? AND created_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();
            if($id<1)throw new \RuntimeException('Kundenlink konnte nicht bestätigt werden.');
            if($ownsTransaction){$this->pdo->commit();$this->createdFiles=[];}return ['id'=>$id,'token'=>$token,'expires_at'=>$expires]+(!$ownsTransaction?['package'=>$package]:[]);
        }catch(\Throwable $error){if($ownsTransaction){if($this->pdo->inTransaction())$this->pdo->rollBack();$this->cleanup();}throw $error;}
    }

    public function revoke(int $actor,int $tenant,int $tender,int $link,string $reason,string $key): void
    {
        $reason=trim($reason);
        if($link<1||!preg_match('/^[a-f0-9]{32}$/D',$key)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Widerrufsgrund prüfen (maximal 1.000 Zeichen).');
        $payload=hash('sha256',json_encode([$tender,$link,$reason],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$tender))throw new DomainException('Kein Recht, diesen Kundenlink zu widerrufen.');
            $s=$this->pdo->prepare('SELECT revoked_at,revoked_by,revoke_request_key,revoke_payload_hash FROM tenant_tender_public_links WHERE id=? AND tenant_id=? AND tender_id=? FOR UPDATE');$s->execute([$link,$tenant,$tender]);$row=$s->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new DomainException('Kundenlink nicht verfügbar.');
            if($row['revoke_request_key']!==null&&hash_equals((string)$row['revoke_request_key'],$key)){if((int)$row['revoked_by']!==$actor||!hash_equals((string)$row['revoke_payload_hash'],$payload))throw new PermissionConflict('Widerrufsformular bereits anders verwendet.');$this->pdo->commit();return;}
            if($row['revoked_at']!==null)throw new DomainException('Kundenlink wurde bereits widerrufen.');
            $this->pdo->prepare('UPDATE tenant_tender_public_links SET revoked_by=?,revoke_reason=?,revoke_request_key=?,revoke_payload_hash=?,revoked_at=NOW(6) WHERE id=?')->execute([$actor,$reason,$key,$payload,$link]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /** Nicht funktionsfähiger Beispiel-Link für die Mail-Vorschau; Domain wie beim echten Kundenlink. */
    public function previewUrl(int $tenant): string
    {
        $s=$this->pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');$s->execute([$tenant]);$domain=TenantDomain::normalize((string)($s->fetchColumn()?:''));
        if(!$domain)throw new DomainException('Für den Mandanten ist keine aktive Einstiegsdomain hinterlegt.');
        return (Env::get('APP_ENV')==='local'?'http://127.0.0.1:8088':'https://'.$domain).'/portal/tender?vorschau=1';
    }

    public function url(int $tenant,int $link,string $token): string
    {
        if($link<1||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('Ungültiger Kundenlink.');
        $s=$this->pdo->prepare('SELECT code,entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');$s->execute([$tenant]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row||!$row['entry_domain'])throw new DomainException('Für den Mandanten ist keine aktive Einstiegsdomain hinterlegt.');
        $domain=TenantDomain::normalize((string)$row['entry_domain']);if(!$domain)throw new DomainException('Für den Mandanten ist keine aktive Einstiegsdomain hinterlegt.');
        $base=Env::get('APP_ENV')==='local'?'http://127.0.0.1:8088':'https://'.$domain;
        return $base.'/portal/tender?'.http_build_query(['link'=>$link]).'#token='.$token;
    }

    /** @return array{id:int,title:string,tenant_name:string,expires_at:string,file_name:string,package_sha256:string,bytes?:string} */
    public function publicAccess(int $link,string $token,string $event,string $authority,string $remoteAddress='',string $userAgent=''): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new DomainException('Kundenlink-Parameter ungültig.');
        return $this->publicAccessByHash($link,hash('sha256',$token),$event,$authority,$remoteAddress,$userAgent);
    }

    public function publicGrantAccess(int $link,string $tokenHash,string $authority,string $remoteAddress='',string $userAgent=''): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$tokenHash))throw new DomainException('Kundenlink-Freigabe ungültig.');
        return $this->publicAccessByHash($link,$tokenHash,'download',$authority,$remoteAddress,$userAgent);
    }

    public function publicPageGrantAccess(int $link,string $tokenHash,string $authority,string $remoteAddress='',string $userAgent=''): array
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$tokenHash))throw new DomainException('Kundenlink-Freigabe ungültig.');
        return $this->publicAccessByHash($link,$tokenHash,'page',$authority,$remoteAddress,$userAgent);
    }

    private function publicAccessByHash(int $link,string $tokenHash,string $event,string $authority,string $remoteAddress,string $userAgent): array
    {
        if($link<1||!in_array($event,['page','download'],true))throw new DomainException('Kundenlink-Parameter ungültig.');
        $s=$this->pdo->prepare("SELECT l.id,l.tenant_id,l.token_hash,l.storage_path,l.file_name,l.size_bytes,l.package_sha256,l.expires_at,l.revoked_at,t.title,a.name AS tenant_name,a.code AS tenant_code FROM tenant_tender_public_links l JOIN app_tenants a ON a.id=l.tenant_id AND a.access_enabled=1 JOIN tenant_workspace_releases w ON w.tenant_id=a.id AND w.is_ready=1 JOIN tenders t ON t.id=l.tender_id AND t.tenant_id=l.tenant_id JOIN tenant_tender_approvals p ON p.id=l.approval_id AND p.tenant_id=l.tenant_id AND p.tender_id=l.tender_id AND p.status IN ('approved','prepared') WHERE l.id=? AND ".TenantTenderTrash::activeSql($this->pdo));
        $s->execute([$link]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row)throw new DomainException('Kundenlink-Datensatz oder Freigabebindung nicht verfügbar.');
        if(!hash_equals((string)$row['token_hash'],$tokenHash))throw new DomainException('Kundenlink-Token stimmt nicht überein.');
        if($row['revoked_at']!==null)throw new DomainException('Kundenlink wurde widerrufen.');
        $expires=new DateTimeImmutable((string)$row['expires_at'],new DateTimeZone('UTC'));if($expires<=new DateTimeImmutable('now',new DateTimeZone('UTC')))throw new DomainException('Kundenlink abgelaufen.');
        $tenants=TenantDomain::tenants($authority,Env::get('APP_ENV')==='local',$this->pdo);if(!in_array((string)$row['tenant_code'],$tenants,true))throw new DomainException('Kundenlink-Domain stimmt nicht mit dem Mandanten überein.');
        $path=$this->resolve((string)$row['storage_path']);$size=filesize($path);
        if($size===false||(int)$size!==(int)$row['size_bytes']||(int)$size<1||(int)$size>self::LIMIT)throw new PermissionConflict('Kundenpaket ist unvollständig oder verändert.');
        if($event==='download'){
            $bytes=file_get_contents($path,false,null,0,self::LIMIT+1);
            if($bytes===false||strlen($bytes)!==(int)$row['size_bytes']||!hash_equals((string)$row['package_sha256'],hash('sha256',$bytes))||!str_starts_with($bytes,'PK'))throw new PermissionConflict('Kundenpaket ist unvollständig oder verändert.');
            $row['bytes']=$bytes;
        }
        $fingerprint=hash_hmac('sha256',substr($remoteAddress,0,64).'|'.substr($userAgent,0,512),$tokenHash);
        $this->pdo->prepare('INSERT INTO tenant_tender_public_link_accesses(link_id,event_code,client_fingerprint) VALUES(?,?,?)')->execute([$link,$event,$fingerprint]);
        unset($row['token_hash'],$row['storage_path'],$row['size_bytes'],$row['revoked_at'],$row['tenant_code']);$row['file_name']=UploadFilename::normalize((string)$row['file_name']);return $row;
    }

    private function write(int $tender,string $bytes): array
    {
        $base=realpath($this->root);if($base===false)throw new DomainException('Paketverzeichnis nicht verfügbar.');
        $relative=date('Y/m').'/'.$tender.'/'.bin2hex(random_bytes(24)).'.zip';$path=$base;
        foreach(['storage','tender_public_packages',...explode('/',dirname($relative))] as $part){$path.='/'.$part;if(is_link($path))throw new DomainException('Paketverknüpfungen sind nicht zulässig.');if(!is_dir($path)&&!@mkdir($path,0700)&&!is_dir($path))throw new DomainException('Paketverzeichnis nicht verfügbar.');}
        $path.='/'.basename($relative);$handle=@fopen($path,'xb');if(!$handle)throw new DomainException('Paketdatei konnte nicht angelegt werden.');$this->createdFiles[$path]=$relative;
        try{$length=strlen($bytes);$written=0;while($written<$length){$count=fwrite($handle,substr($bytes,$written));if(!$count)throw new \RuntimeException('Paketdatei unvollständig.');$written+=$count;}if(!fflush($handle))throw new \RuntimeException('Paketdatei konnte nicht gesichert werden.');}finally{fclose($handle);}
        if(!chmod($path,0440))throw new \RuntimeException('Paketdatei konnte nicht geschützt werden.');return compact('relative','path');
    }

    private function resolve(string $relative): string
    {
        if(!preg_match('~^\d{4}/\d{2}/\d+/[a-f0-9]{48}\.zip$~D',$relative))throw new DomainException('Ungültiger Paketpfad.');
        $base=realpath($this->root.'/storage/tender_public_packages');if($base===false||is_link($base))throw new DomainException('Paketverzeichnis nicht verfügbar.');
        $path=$base;foreach(explode('/',$relative) as $part){$path.='/'.$part;if(is_link($path))throw new DomainException('Paketverknüpfungen sind nicht zulässig.');}
        $parent=realpath(dirname($path));if($parent===false||!str_starts_with($parent.'/',$base.'/')||!is_file($path))throw new DomainException('Kundenpaket nicht verfügbar.');return $path;
    }

    private function cleanup(): void
    {
        foreach($this->createdFiles as $path=>$relative){try{$s=$this->pdo->prepare('SELECT COUNT(*) FROM tenant_tender_public_links WHERE storage_path=?');$s->execute([$relative]);if(!(int)$s->fetchColumn()&&is_file($path))unlink($path);}catch(\Throwable){}}
        $this->createdFiles=[];
    }
}
