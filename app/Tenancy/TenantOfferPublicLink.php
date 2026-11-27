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

/** Revocable bearer links to a private, immutable copy of one approved offer PDF. */
final class TenantOfferPublicLink
{
    private const LIMIT=64*1024*1024;
    private array $createdFiles=[];

    public function __construct(private PDO $pdo,private string $root,private ?TenantOfferCustomerPackage $packages=null) {}

    public static function enabled(): bool
    {
        return TenantPublicOfferAccess::enabled();
    }

    /** Public customer side (no login): switches only, the link row is checked on every use. */
    public static function publicEnabled(): bool
    {
        return TenantPublicOfferAccess::linksEnabled();
    }

    /** Customer link token (64 hex); the existing Wenzel token has 48 hex. */
    public static function isToken(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1;
    }

    /** Request for the public customer link (token form 27.11.2026 or the earlier link form already sent). */
    public static function publicRequest(array $get, array $post = []): bool
    {
        if (!self::publicEnabled()) return false;
        return array_key_exists('link', $get) || self::isToken($get['token'] ?? null) || (!array_key_exists('token', $get) && self::isToken($post['token'] ?? null));
    }

    /**
     * Nutzerentscheidung 27.11.2026: the URL carries only the token, no link number. The link (and with it offer
     * and tenant) is resolved from the unique token hash; all checks then run on the link as before.
     */
    public static function grantForToken(PDO $pdo, string $token): ?TenantOfferLinkGrant
    {
        if (!self::isToken($token)) return null;
        $hash = hash('sha256', $token);
        $s = $pdo->prepare('SELECT id FROM tenant_offer_customer_links WHERE token_hash=?');
        $s->execute([$hash]);
        $link = (int)$s->fetchColumn();
        return $link > 0 ? new TenantOfferLinkGrant($link, $hash) : null;
    }

    public function allowed(int $actor,int $tenant,int $offer): bool
    {
        if(!self::enabled())return false;
        try{(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'link.send');return true;}
        catch(DomainException){return false;}
    }

    public function recipients(int $actor,int $tenant,int $offer): array
    {
        $row=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'link.send');
        $s=$this->pdo->prepare("SELECT c.id,TRIM(CONCAT_WS(' ',c.first_name,c.last_name)) AS name,c.email AS subline FROM customer_contacts c WHERE c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active') ORDER BY (c.id=?) DESC,c.last_name,c.first_name,c.id LIMIT 100");
        $s->execute([(int)$row['customer_id'],(int)($row['customer_contact_id']??0)]);$result=[];
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $contact)if(filter_var(trim((string)$contact['subline']),FILTER_VALIDATE_EMAIL)){$contact['name']=trim((string)$contact['name'])?:trim((string)$contact['subline']);$result[]=$contact;}
        return $result;
    }

    public function listing(int $actor,int $tenant,int $offer): array
    {
        (new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'link.send');
        $s=$this->pdo->prepare("SELECT l.id,l.document_id,l.file_name,l.document_sha256,l.expires_at,l.revoked_at,l.revoke_reason,l.created_at,l.recipient_name,l.recipient_email,u.name AS created_by_name,ru.name AS revoked_by_name,(SELECT COUNT(*) FROM tenant_offer_customer_link_accesses x WHERE x.link_id=l.id) AS access_count,(SELECT MAX(x.occurred_at) FROM tenant_offer_customer_link_accesses x WHERE x.link_id=l.id) AS last_accessed_at FROM tenant_offer_customer_links l LEFT JOIN users u ON u.id=l.created_by LEFT JOIN users ru ON ru.id=l.revoked_by WHERE l.tenant_id=? AND l.offer_id=? ORDER BY l.id DESC");
        $s->execute([$tenant,$offer]);return $s->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{id:int,token:?string} */
    public function create(int $actor,int $tenant,int $offer,string $expected,string $key,int $contact,int $validDays,string $recipientEmail=''): array
    {
        if($offer<1||$contact<0||($contact===0&&!filter_var($recipientEmail,FILTER_VALIDATE_EMAIL))||$validDays<1||$validDays>90||!preg_match('/^[a-f0-9]{64}$/D',$expected)||!preg_match('/^[a-f0-9]{32}$/D',$key))throw new InvalidArgumentException('Empfänger, Laufzeit oder Freigabestand ungültig.');
        $payload=hash('sha256',json_encode([$offer,$expected,$contact,$validDays],JSON_THROW_ON_ERROR));
        $customerPackage=$this->packages??new TenantOfferCustomerPackage($this->pdo,$this->root);
        $preparedPdf=$customerPackage->prepare($actor,$tenant,$offer,'link.send');
        if($this->pdo->inTransaction())throw new \LogicException('Public link owns transaction.');
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$offer))throw new DomainException('Kein Recht, einen Kundenlink für dieses Angebot anzulegen.');
            $access=new TenantOfferAccess($this->pdo);$row=$access->offer($actor,$tenant,$offer,'link.send',true);$access->customer($tenant,(int)$row['customer_id']);
            $s=$this->pdo->prepare('SELECT id,payload_hash FROM tenant_offer_customer_links WHERE tenant_id=? AND created_by=? AND request_key=? FOR UPDATE');$s->execute([$tenant,$actor,$key]);$prior=$s->fetch(PDO::FETCH_ASSOC);
            if($prior){if(!hash_equals((string)$prior['payload_hash'],$payload))throw new PermissionConflict('Linkformular bereits anders verwendet.');$this->pdo->commit();return ['id'=>(int)$prior['id'],'token'=>null];}
            $snapshot=(new TenantOfferContentSnapshot($this->pdo))->capture($tenant,$offer);
            if(!hash_equals($expected,hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR))))throw new PermissionConflict('Angebotsstand geändert. Kundenlink neu öffnen.');
            $binding=$customerPackage->bind($actor,$tenant,$offer,'link.send',$row,$snapshot,$preparedPdf);
            ['id'=>$id,'token'=>$token]=$this->createWithin($actor,$tenant,$offer,$row,$binding,$contact,$validDays,$key,$payload,$recipientEmail);
            $this->pdo->commit();$customerPackage->committed();$this->createdFiles=[];return compact('id','token');
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();$this->cleanup();$customerPackage->rollback();throw $error;}
    }

    /**
     * Caller owns the serializable transaction and has bound the approved document of the current offer state.
     * On rollback the caller must call rollback(); after commit committed().
     * @return array{id:int,token:string}
     */
    public function createWithin(int $actor,int $tenant,int $offer,array $row,array $binding,int $contact,int $validDays,string $key,string $payload,string $recipientEmail=''): array
    {
        if(!$this->pdo->inTransaction())throw new \LogicException('Customer link creation requires the caller transaction.');
        if($offer<1||$contact<0||($contact===0&&$recipientEmail==='')||$validDays<1||$validDays>90||!preg_match('/^[a-f0-9]{32}$/D',$key)||!preg_match('/^[a-f0-9]{64}$/D',$payload))throw new InvalidArgumentException('Empfänger, Laufzeit oder Freigabestand ungültig.');
        if((int)($row['id']??0)!==$offer||(int)($row['tenant_id']??0)!==$tenant)throw new DomainException('Kundenlink gehört nicht zum Angebotsmandanten.');
        if($contact>0){
            $s=$this->pdo->prepare("SELECT TRIM(CONCAT_WS(' ',c.first_name,c.last_name)) AS name,c.email FROM customer_contacts c WHERE c.id=? AND c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active') FOR UPDATE");$s->execute([$contact,(int)$row['customer_id']]);$recipient=$s->fetch(PDO::FETCH_ASSOC);$email=trim((string)($recipient['email']??''));$name=trim((string)($recipient['name']??''))?:$email;
        }else{
            // Nutzerentscheidung 27.11.2026: free recipient address without customer contact (recipient_contact_id 0).
            $email=trim($recipientEmail);$name=$email;
        }
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>254||mb_strlen($name)>255)throw new DomainException('Der gewählte Kundenansprechpartner hat keine gültige E-Mail-Adresse.');
        $pdf=$binding['binary'];
        if(strlen($pdf)<5||strlen($pdf)>self::LIMIT||!str_starts_with($pdf,'%PDF-'))throw new DomainException('Freigegebenes PDF ist nicht verfügbar.');
        $token=self::derivedToken($tenant,$offer,$actor,$key)??bin2hex(random_bytes(32));$stored=$this->write($offer,$pdf);$expires=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->add(new DateInterval('P'.$validDays.'D'))->format('Y-m-d H:i:s.u');
        $number=preg_replace('/[^A-Za-z0-9_-]+/','-',trim((string)$row['offer_number']))?:$offer;$fileName=UploadFilename::normalize('ANGEBOT-'.$number.'.pdf');$sha=hash('sha256',$pdf);
        $s=$this->pdo->prepare('INSERT INTO tenant_offer_customer_links(tenant_id,offer_id,document_id,created_by,recipient_contact_id,recipient_name,recipient_email,request_key,payload_hash,token_hash,storage_path,file_name,size_bytes,document_sha256,business_hash,expires_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $s->execute([$tenant,$offer,(int)$binding['document_id'],$actor,$contact,$name,$email,$key,$payload,hash('sha256',$token),$stored['relative'],$fileName,strlen($pdf),$sha,(string)$binding['business_hash'],$expires]);
        $s=$this->pdo->prepare('SELECT id FROM tenant_offer_customer_links WHERE tenant_id=? AND created_by=? AND request_key=?');$s->execute([$tenant,$actor,$key]);$id=(int)$s->fetchColumn();if($id<1)throw new \RuntimeException('Kundenlink konnte nicht bestätigt werden.');
        $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')->execute([$tenant,$offer,$actor,'link.send',$key,json_encode(['link_id'=>$id,'document_id'=>(int)$binding['document_id'],'recipient'=>$email,'sha256'=>$sha,'expires_at'=>$expires],JSON_THROW_ON_ERROR)]);
        return compact('id','token');
    }

    public function committed(): void {$this->createdFiles=[];}

    public function rollback(): void {$this->cleanup();}

    public function revoke(int $actor,int $tenant,int $offer,int $link,string $reason,string $key): void
    {
        $reason=trim($reason);
        if($link<1||!preg_match('/^[a-f0-9]{32}$/D',$key)||$reason===''||!mb_check_encoding($reason,'UTF-8')||mb_strlen($reason)>1000||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u',$reason))throw new InvalidArgumentException('Widerrufsgrund prüfen (maximal 1.000 Zeichen).');
        $payload=hash('sha256',json_encode([$offer,$link,$reason],JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');$this->pdo->beginTransaction();
        try{
            if(!$this->allowed($actor,$tenant,$offer))throw new DomainException('Kein Recht, diesen Kundenlink zu widerrufen.');
            $s=$this->pdo->prepare('SELECT revoked_at,revoked_by,revoke_request_key,revoke_payload_hash FROM tenant_offer_customer_links WHERE id=? AND tenant_id=? AND offer_id=? FOR UPDATE');$s->execute([$link,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Kundenlink nicht verfügbar.');
            if($row['revoke_request_key']!==null&&hash_equals((string)$row['revoke_request_key'],$key)){if((int)$row['revoked_by']!==$actor||!hash_equals((string)$row['revoke_payload_hash'],$payload))throw new PermissionConflict('Widerrufsformular bereits anders verwendet.');$this->pdo->commit();return;}
            if($row['revoked_at']!==null)throw new DomainException('Kundenlink wurde bereits widerrufen.');
            $this->pdo->prepare('UPDATE tenant_offer_customer_links SET revoked_by=?,revoke_reason=?,revoke_request_key=?,revoke_payload_hash=?,revoked_at=NOW(6) WHERE id=?')->execute([$actor,$reason,$key,$payload,$link]);
            $this->pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,?,?)')->execute([$tenant,$offer,$actor,'link.revoke',$key,json_encode(['link_id'=>$link,'active'=>true],JSON_THROW_ON_ERROR),json_encode(['link_id'=>$link,'active'=>false,'reason'=>$reason],JSON_THROW_ON_ERROR)]);
            $this->pdo->commit();
        }catch(\Throwable $error){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $error;}
    }

    /**
     * Nutzerentscheidung 27.11.2026: the offer page opens the real customer link. The token is derived from APP_KEY
     * (HKDF, own context) and the link's creation data; only its hash is stored. Without a usable APP_KEY the token
     * stays random and the link can only be opened from the mail. Links created before 27.11.2026 are random.
     */
    private static function derivedToken(int $tenant,int $offer,int $actor,string $key): ?string
    {
        $secret=trim((string)Env::get('APP_KEY',''));
        if(strlen($secret)<32||str_starts_with(strtolower($secret),'change-me')||!preg_match('/^[a-f0-9]{32}$/D',$key))return null;
        return hash_hmac('sha256','offer-customer-link-v1|'.$tenant.'|'.$offer.'|'.$actor.'|'.$key,hash_hkdf('sha256',$secret,32,'weconnect/offer-customer-link/token/v1'));
    }

    /**
     * Nutzerentscheidung 27.11.2026: the offer-page button opens the real customer link, also before the first
     * "Link senden". Without an openable link a new 90-day link is created for the current approved PDF (same
     * rights and checks as link creation). Recipient: the offer's main customer contact, otherwise the actor.
     * @return array{tenant:int,url:string,path:string}
     */
    public function openOrCreate(int $actor,int $tenant,int $offer): array
    {
        $row=(new TenantOfferAccess($this->pdo))->offer($actor,$tenant,$offer,'customer_link.open');
        $url=$this->openUrl($tenant,$offer);
        if($url===null){
            if(self::derivedToken($tenant,$offer,$actor,str_repeat('0',32))===null)throw new DomainException('Kundenlink kann ohne gültigen Server-Schlüssel (APP_KEY) nicht geöffnet werden.');
            $s=$this->pdo->prepare("SELECT c.id,c.email FROM customer_contacts c WHERE c.id=? AND c.customer_id=? AND (c.status IS NULL OR c.status='' OR c.status='active')");
            $s->execute([(int)($row['customer_contact_id']??0),(int)$row['customer_id']]);$contact=$s->fetch(PDO::FETCH_ASSOC)?:null;
            $contactId=$contact&&filter_var(trim((string)$contact['email']),FILTER_VALIDATE_EMAIL)?(int)$contact['id']:0;$email='';
            if($contactId===0){$s=$this->pdo->prepare('SELECT email FROM users WHERE id=?');$s->execute([$actor]);$email=trim((string)$s->fetchColumn());}
            if($contactId===0&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new DomainException('Für den Kundenlink fehlt eine gültige E-Mail-Adresse (Hauptansprechpartner oder eigenes Konto).');
            $expected=(new TenantOfferContentSnapshot($this->pdo))->fingerprint($tenant,$offer);
            $created=$this->create($actor,$tenant,$offer,$expected,bin2hex(random_bytes(16)),$contactId,TenantOfferMailMode::LINK_VALID_DAYS,$email);
            if(!is_string($created['token']))throw new \RuntimeException('Kundenlink konnte nicht bestätigt werden.');
            $url=$this->url($tenant,(int)$created['id'],$created['token']);
        }
        $parts=parse_url($url);
        return ['tenant'=>$tenant,'url'=>$url,'path'=>(string)($parts['path']??'/angebot').(isset($parts['query'])?'?'.$parts['query']:'')];
    }

    /** URL of the newest active, fully valid customer link of the offer whose token can be derived; null otherwise. */
    public function openUrl(int $tenant,int $offer): ?string
    {
        if(!self::publicEnabled()||$tenant<1||$offer<1)return null;
        $s=$this->pdo->prepare('SELECT id,created_by,request_key,token_hash FROM tenant_offer_customer_links WHERE tenant_id=? AND offer_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP(6) ORDER BY id DESC LIMIT 10');
        $s->execute([$tenant,$offer]);
        foreach($s->fetchAll(PDO::FETCH_ASSOC) as $row){
            $token=self::derivedToken($tenant,$offer,(int)$row['created_by'],(string)$row['request_key']);
            if($token===null)return null;
            if(!hash_equals((string)$row['token_hash'],hash('sha256',$token)))continue;
            try{$url=$this->url($tenant,(int)$row['id'],$token);}catch(DomainException){return null;}
            $parts=parse_url($url);$host=(string)($parts['host']??'').(isset($parts['port'])?':'.$parts['port']:'');
            if(TenantPublicOfferAccess::find($this->pdo,new TenantOfferLinkGrant((int)$row['id'],(string)$row['token_hash']),$host))return $url;
        }
        return null;
    }

    public function url(int $tenant,int $link,string $token): string
    {
        if($link<1||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('Ungültiger Kundenlink.');
        $s=$this->pdo->prepare('SELECT entry_domain FROM app_tenants WHERE id=? AND access_enabled=1');$s->execute([$tenant]);$domain=TenantDomain::normalize((string)$s->fetchColumn());if(!$domain)throw new DomainException('Für den Mandanten ist keine aktive Einstiegsdomain hinterlegt.');
        $base=Env::get('APP_ENV')==='local'?'http://127.0.0.1:8088':'https://'.$domain;
        // Nutzerentscheidung 27.11.2026: only the token in the URL (no link number); earlier link URLs keep working.
        return $base.'/angebot?'.http_build_query(['token'=>$token]);
    }

    public function assertDeliverable(int $tenant,int $offer,int $link,string $token): void
    {
        if($tenant<1||$offer<1||$link<1||!preg_match('/^[a-f0-9]{64}$/D',$token))throw new InvalidArgumentException('Ungültiger Kundenlink.');
        $s=$this->pdo->prepare("SELECT l.token_hash,l.storage_path,l.size_bytes,l.document_sha256,l.expires_at,l.revoked_at FROM tenant_offer_customer_links l JOIN offer_documents d ON d.id=l.document_id AND d.offer_id=l.offer_id AND d.document_type='pdf' AND d.is_immutable=1 AND d.archive_event IN ('approved','prepared','sent') AND d.sha256=l.document_sha256 WHERE l.id=? AND l.tenant_id=? AND l.offer_id=?");$s->execute([$link,$tenant,$offer]);$row=$s->fetch(PDO::FETCH_ASSOC);
        if(!$row||$row['revoked_at']!==null||!hash_equals((string)$row['token_hash'],hash('sha256',$token)))throw new DomainException('Kundenlink ist nicht verfügbar oder widerrufen.');
        $expires=new DateTimeImmutable((string)$row['expires_at'],new DateTimeZone('UTC'));if($expires<=new DateTimeImmutable('now',new DateTimeZone('UTC')))throw new DomainException('Kundenlink abgelaufen.');
        $path=$this->resolve((string)$row['storage_path']);$size=filesize($path);if($size===false||(int)$size!==(int)$row['size_bytes']||(int)$size<5||(int)$size>self::LIMIT)throw new PermissionConflict('Kunden-PDF ist unvollständig oder verändert.');
        $bytes=file_get_contents($path,false,null,0,self::LIMIT+1);if($bytes===false||strlen($bytes)!==(int)$row['size_bytes']||!hash_equals((string)$row['document_sha256'],hash('sha256',$bytes))||!str_starts_with($bytes,'%PDF-'))throw new PermissionConflict('Kunden-PDF ist unvollständig oder verändert.');
    }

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

    private function publicAccessByHash(int $link,string $tokenHash,string $event,string $authority,string $remoteAddress,string $userAgent): array
    {
        if(!self::publicEnabled()||$link<1||!in_array($event,['page','download'],true))throw new DomainException('Kundenlink-Parameter ungültig.');
        $s=$this->pdo->prepare("SELECT l.id,l.token_hash,l.storage_path,l.file_name,l.size_bytes,l.document_sha256,l.expires_at,l.revoked_at,o.offer_number,o.title,a.name AS tenant_name,a.code AS tenant_code FROM tenant_offer_customer_links l JOIN app_tenants a ON a.id=l.tenant_id AND a.access_enabled=1 JOIN tenant_workspace_releases w ON w.tenant_id=a.id AND w.is_ready=1 JOIN offers o ON o.id=l.offer_id AND o.tenant_id=l.tenant_id AND o.hidden_at IS NULL JOIN offer_documents d ON d.id=l.document_id AND d.offer_id=l.offer_id AND d.document_type='pdf' AND d.is_immutable=1 AND d.archive_event IN ('approved','prepared','sent') AND d.sha256=l.document_sha256 WHERE l.id=?");
        $s->execute([$link]);$row=$s->fetch(PDO::FETCH_ASSOC);if(!$row)throw new DomainException('Kundenlink oder Freigabebindung nicht verfügbar.');
        if(!hash_equals((string)$row['token_hash'],$tokenHash))throw new DomainException('Kundenlink-Token stimmt nicht überein.');
        if($row['revoked_at']!==null)throw new DomainException('Kundenlink wurde widerrufen.');
        $expires=new DateTimeImmutable((string)$row['expires_at'],new DateTimeZone('UTC'));if($expires<=new DateTimeImmutable('now',new DateTimeZone('UTC')))throw new DomainException('Kundenlink abgelaufen.');
        if(!in_array((string)$row['tenant_code'],TenantDomain::tenants($authority,Env::get('APP_ENV')==='local',$this->pdo),true))throw new DomainException('Kundenlink-Domain stimmt nicht mit dem Mandanten überein.');
        $path=$this->resolve((string)$row['storage_path']);$size=filesize($path);if($size===false||(int)$size!==(int)$row['size_bytes']||(int)$size<5||(int)$size>self::LIMIT)throw new PermissionConflict('Kunden-PDF ist unvollständig oder verändert.');
        if($event==='download'){$bytes=file_get_contents($path,false,null,0,self::LIMIT+1);if($bytes===false||strlen($bytes)!==(int)$row['size_bytes']||!hash_equals((string)$row['document_sha256'],hash('sha256',$bytes))||!str_starts_with($bytes,'%PDF-'))throw new PermissionConflict('Kunden-PDF ist unvollständig oder verändert.');$row['bytes']=$bytes;}
        $fingerprint=hash_hmac('sha256',substr($remoteAddress,0,64).'|'.substr($userAgent,0,512),$tokenHash);
        $this->pdo->prepare('INSERT INTO tenant_offer_customer_link_accesses(link_id,event_code,client_fingerprint) VALUES(?,?,?)')->execute([$link,$event,$fingerprint]);
        unset($row['token_hash'],$row['storage_path'],$row['size_bytes'],$row['revoked_at'],$row['tenant_code']);$row['file_name']=UploadFilename::normalize((string)$row['file_name']);return $row;
    }

    private function write(int $offer,string $bytes): array
    {
        $base=realpath($this->root);if($base===false)throw new DomainException('Kundenlink-Verzeichnis nicht verfügbar.');
        $relative=date('Y/m').'/'.$offer.'/'.bin2hex(random_bytes(24)).'.pdf';$path=$base;
        foreach(['storage','offer_public_documents',...explode('/',dirname($relative))] as $part){$path.='/'.$part;if(is_link($path))throw new DomainException('Dateiverknüpfungen sind nicht zulässig.');if(!is_dir($path)&&!@mkdir($path,0700)&&!is_dir($path))throw new DomainException('Kundenlink-Verzeichnis nicht verfügbar.');}
        $path.='/'.basename($relative);$handle=@fopen($path,'xb');if(!$handle)throw new DomainException('Kunden-PDF konnte nicht angelegt werden.');$this->createdFiles[$path]=$relative;
        try{$length=strlen($bytes);$written=0;while($written<$length){$count=fwrite($handle,substr($bytes,$written));if(!$count)throw new \RuntimeException('Kunden-PDF unvollständig.');$written+=$count;}if(!fflush($handle))throw new \RuntimeException('Kunden-PDF konnte nicht gesichert werden.');}finally{fclose($handle);}
        if(!chmod($path,0440))throw new \RuntimeException('Kunden-PDF konnte nicht geschützt werden.');return compact('relative','path');
    }

    private function resolve(string $relative): string
    {
        if(!preg_match('~^\d{4}/\d{2}/\d+/[a-f0-9]{48}\.pdf$~D',$relative))throw new DomainException('Ungültiger Kunden-PDF-Pfad.');
        $base=realpath($this->root.'/storage/offer_public_documents');if($base===false||is_link($base))throw new DomainException('Kundenlink-Verzeichnis nicht verfügbar.');
        $path=$base;foreach(explode('/',$relative) as $part){$path.='/'.$part;if(is_link($path))throw new DomainException('Dateiverknüpfungen sind nicht zulässig.');}
        $parent=realpath(dirname($path));if($parent===false||!str_starts_with($parent.'/',$base.'/')||!is_file($path))throw new DomainException('Kunden-PDF nicht verfügbar.');return $path;
    }

    private function cleanup(): void
    {
        foreach($this->createdFiles as $path=>$relative){try{$s=$this->pdo->prepare('SELECT COUNT(*) FROM tenant_offer_customer_links WHERE storage_path=?');$s->execute([$relative]);if(!(int)$s->fetchColumn()&&is_file($path))unlink($path);}catch(\Throwable){}}
        $this->createdFiles=[];
    }
}
