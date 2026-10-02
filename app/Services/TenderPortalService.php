<?php
declare(strict_types=1);
namespace App\Services;

use DateTimeImmutable;
use DomainException;
use PDO;
use Throwable;

final class TenderPortalService
{
    public function __construct(private ?\App\Tenancy\TenantTenderPortalAccess $context=null) {}
    private function guard(PDO $pdo, int $level=2): void
    {
        if($this->context){
            if(!\App\Tenancy\TenantTenderPortalLink::ready($pdo))throw new DomainException('Die mandantenbezogene Portalverwaltung benötigt Migration 367.');
            $this->context->require($pdo,$level);return;
        }
        if(\App\Tenancy\TenantTenderMode::enabled())throw new DomainException('Ein ausdrücklicher Mandantenkontext ist erforderlich.');
        \App\Tenancy\LegacyTenderAccess::requireLegacy();
    }
    private function tenantSql(string $alias=''): string
    {
        return $this->context?' AND '.($alias!==''?$alias.'.':'').'tenant_id='.(int)$this->context->tenant:'';
    }

    public function registerTender(PDO $pdo, array $tender, int $actor, bool $specific = false): ?int
    {
        $this->guard($pdo,3);
        $url = trim((string)($tender['tender_link'] ?? ''));
        if ($url === '') { return null; }
        if (!self::ready($pdo)) {
            throw new DomainException('Für die automatische Portalübernahme bitte Migration 318 (tender_portals) ausführen.');
        }
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new DomainException('Bitte einen gültigen HTTP-/HTTPS-Ausschreibungslink ohne Zugangsdaten eingeben.');
        }
        $customer = (int)($tender['customer_id'] ?? 0);
        $username = trim((string)($tender['portal_username'] ?? ''));
        // Serialize automatic registrations for a customer in the surrounding write transaction.
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare('SELECT id FROM customers WHERE id=:id'.$lock);
        $stmt->execute([':id'=>$customer]);
        if (!$stmt->fetchColumn()) { throw new DomainException('Bitte ein vorhandenes Unternehmen auswählen.'); }
        $identity = static function(string $link): string {
            $parts = parse_url($link);
            $port = $parts['port'] ?? null;
            if (($port === 443 && strtolower($parts['scheme'] ?? '') === 'https') || ($port === 80 && strtolower($parts['scheme'] ?? '') === 'http')) { $port = null; }
            return strtolower((string)($parts['host'] ?? '')).':'.($port ?? '');
        };
        $stmt = $pdo->prepare('SELECT id,url,username,password_encrypted,is_active FROM tender_portals WHERE customer_id=:customer'.$this->tenantSql().' ORDER BY id'.$lock);
        $stmt->execute([':customer'=>$customer]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $portal) {
            if ((string)$portal['username'] !== $username) { continue; }
            if ($specific) {
                // A tender-specific URL or password must never replace a shared portal entry.
                if (!(int)$portal['is_active'] || (string)$portal['url'] !== $url) { continue; }
                $storedPassword = TenderCredentialService::portalPasswordDecrypt((string)$portal['password_encrypted'], $pdo);
                $tenderPassword = TenderCredentialService::portalPasswordDecrypt((string)($tender['portal_password_encrypted'] ?? ''), $pdo);
                if (!hash_equals($storedPassword, $tenderPassword)) { continue; }
            } elseif ($identity((string)$portal['url']) !== $identity($url)) { continue; }
            return (int)$portal['id'];
        }
        $owner = (int)($tender['owner_user_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id');
        $stmt->execute([':id'=>$owner]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || !UserNotificationPreferenceService::active($user)) { $owner = $actor; }
        return $this->save($pdo, [
            'customer_id'=>$customer, 'name'=>mb_substr(strtolower($parts['host']), 0, 180),
            'url'=>$url, 'username'=>$username,
            'password'=>TenderCredentialService::portalPasswordDecrypt((string)($tender['portal_password_encrypted'] ?? ''), $pdo),
            'responsible_user_id'=>$owner, 'is_active'=>1,
        ], $actor);
    }

    public static function ready(PDO $pdo): bool
    {
        try { $pdo->query('SELECT id FROM tender_portals LIMIT 0');return true; } catch (Throwable) { return false; }
    }

    public function find(PDO $pdo,int $id): array
    {
        $this->guard($pdo);
        $stmt=$pdo->prepare('SELECT p.*,c.name AS customer_name,u.name AS responsible_name,u.email AS responsible_email FROM tender_portals p JOIN customers c ON c.id=p.customer_id JOIN users u ON u.id=p.responsible_user_id WHERE p.id=:id'.$this->tenantSql('p'));
        $stmt->execute([':id'=>$id]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { throw new DomainException('Portal nicht gefunden.'); }
        return $row;
    }

    public function listing(PDO $pdo,string $query='',bool $dueOnly=false,int $page=1): array
    {
        $this->guard($pdo);
        $where=$this->context?['p.tenant_id='.(int)$this->context->tenant]:[];$params=[];
        if ($query!=='') { $where[]='(p.name LIKE :name OR c.name LIKE :customer OR p.username LIKE :username)';foreach (['name','customer','username'] as $key) { $params[':'.$key]='%'.$query.'%'; } }
        if ($dueOnly) { $where[]='p.is_active=1 AND p.next_login_due<=:today';$params[':today']=date('Y-m-d'); }
        $sql=' FROM tender_portals p JOIN customers c ON c.id=p.customer_id JOIN users u ON u.id=p.responsible_user_id'.($where?' WHERE '.implode(' AND ',$where):'');
        $stmt=$pdo->prepare('SELECT COUNT(*)'.$sql);$stmt->execute($params);$total=(int)$stmt->fetchColumn();
        $page=max(1,min($page,max(1,(int)ceil($total/50))));
        $stmt=$pdo->prepare('SELECT p.id,p.customer_id,p.name,p.url,p.username,p.responsible_user_id,p.login_interval_days,p.next_login_due,p.last_login_at,p.is_active,p.revision,p.mail_error,p.mail_sent_at,CASE WHEN p.password_encrypted IS NOT NULL AND p.password_encrypted<>\'\' THEN 1 ELSE 0 END AS has_password,c.name AS customer_name,u.name AS responsible_name'.$sql.' ORDER BY p.is_active DESC,p.name,p.id LIMIT 50 OFFSET '.(($page-1)*50));
        $stmt->execute($params);return ['rows'=>$stmt->fetchAll(PDO::FETCH_ASSOC),'total'=>$total,'page'=>$page,'pages'=>max(1,(int)ceil($total/50))];
    }

    public function users(PDO $pdo): array
    {
        $this->guard($pdo);
        if($this->context)return $this->context->users($pdo);
        return array_values(PersonNameService::forList(array_filter($pdo->query('SELECT * FROM users')->fetchAll(PDO::FETCH_ASSOC),[UserNotificationPreferenceService::class,'active'])));
    }

    public function customers(PDO $pdo,string $query): array
    {
        $this->guard($pdo);
        return (new CustomerLiveSearchService())->search($pdo, $query);
    }

    public function save(PDO $pdo,array $input,int $actor,?DateTimeImmutable $now=null): int
    {
        $this->guard($pdo,3);
        if($this->context&&$actor!==$this->context->actor)throw new DomainException('Falscher Akteur.');
        return $this->context?$this->context->write($pdo,fn()=>$this->saveRecord($pdo,$input,$actor,$now)):$this->saveRecord($pdo,$input,$actor,$now);
    }
    private function saveRecord(PDO $pdo,array $input,int $actor,?DateTimeImmutable $now): int
    {
        $now??=new DateTimeImmutable();$id=(int)($input['id'] ?? 0);$old=$id?$this->find($pdo,$id):[];
        $string=static function(string $key,int $limit)use($input): string {
            $value=$input[$key] ?? '';if (!is_scalar($value) || mb_strlen((string)$value)>$limit) { throw new DomainException('Ungültige oder zu lange Eingabe: '.$key); }return trim((string)$value);
        };
        $name=$string('name',180);$url=$string('url',2048);$username=$string('username',255);
        $parsed=parse_url($url);
        if ($name==='' || !filter_var($url,FILTER_VALIDATE_URL) || !in_array(strtolower($parsed['scheme'] ?? ''),['https','http'],true) || isset($parsed['user']) || isset($parsed['pass']) || preg_match('/[\x00-\x20\x7f]/',$url)) { throw new DomainException('Bitte Portalname und einen gültigen HTTP-/HTTPS-Link ohne Zugangsdaten eingeben.'); }
        $customerId=(int)($input['customer_id'] ?? 0);$owner=(int)($input['responsible_user_id'] ?? 0);
        $stmt=$pdo->prepare('SELECT id FROM customers WHERE id=:id');$stmt->execute([':id'=>$customerId]);if (!$stmt->fetchColumn()) { throw new DomainException('Bitte ein vorhandenes Unternehmen auswählen.'); }
        $stmt=$pdo->prepare('SELECT * FROM users WHERE id=:id');$stmt->execute([':id'=>$owner]);$user=$stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || !UserNotificationPreferenceService::active($user)) { throw new DomainException('Bitte einen aktiven zuständigen Benutzer auswählen.'); }
        if($this->context)(new \App\Tenancy\TenantTenderPortalAccess($owner,$this->context->tenant))->require($pdo);
        $interval=null;$due=null;
        if (!empty($input['reminder_enabled'])) {
            $raw=$string('login_interval_days',4);
            if (!ctype_digit($raw) || (int)$raw<1 || (int)$raw>3650) { throw new DomainException('Das Login-Intervall muss zwischen 1 und 3650 Tagen liegen.'); }
            $interval=(int)$raw;$due=$string('next_login_due',10);$date=DateTimeImmutable::createFromFormat('!Y-m-d',$due);
            if (!$date || $date->format('Y-m-d')!==$due) { throw new DomainException('Bitte ein gültiges Datum für den nächsten Login angeben.'); }
            if (!filter_var($user['email'] ?? '',FILTER_VALIDATE_EMAIL)) { throw new DomainException('Der zuständige Benutzer benötigt für Erinnerungen eine gültige E-Mail-Adresse.'); }
        }
        $active=!empty($input['is_active'])?1:0;
        $password=$input['password'] ?? '';
        if (!is_string($password) || strlen($password)>4096) { throw new DomainException('Ungültiges Passwort (maximal 4096 Bytes).'); }
        $encrypted=$password!==''?TenderCredentialService::portalPasswordEncrypt($password,$pdo):($old['password_encrypted'] ?? '');
        if (!empty($input['clear_password']) && $password==='') { $encrypted=''; }
        $reset=!$old || $due!==$old['next_login_due'] || $owner!==(int)$old['responsible_user_id'] || $active!==(int)$old['is_active'];
        $params=[':customer'=>$customerId,':name'=>$name,':url'=>$url,':username'=>$username,':password'=>$encrypted,':owner'=>$owner,':interval'=>$interval,':due'=>$due,':active'=>$active,':actor'=>$actor,':now'=>$now->format('Y-m-d H:i:s')];
        if ($id) {
            $params[':id']=$id;$params[':revision']=(int)($input['revision'] ?? 0);
            $resetSql=$reset?',mail_sent_for=NULL,mail_sent_at=NULL,mail_error=NULL':'';
            $stmt=$pdo->prepare('UPDATE tender_portals SET customer_id=:customer,name=:name,url=:url,username=:username,password_encrypted=:password,responsible_user_id=:owner,login_interval_days=:interval,next_login_due=:due,is_active=:active,updated_by=:actor,updated_at=:now,revision=revision+1,mail_claim_token=NULL,mail_retry_at=NULL'.$resetSql.' WHERE id=:id AND revision=:revision'.$this->tenantSql());$stmt->execute($params);
            if (!$stmt->rowCount()) { throw new DomainException('Das Portal wurde zwischenzeitlich geändert. Bitte neu laden.'); }
        } else {
            $params[':created_by']=$actor;$params[':created_at']=$params[':now'];
            $stmt=$pdo->prepare('INSERT INTO tender_portals ('.($this->context?'tenant_id,':'').'customer_id,name,url,username,password_encrypted,responsible_user_id,login_interval_days,next_login_due,is_active,created_by,updated_by,created_at,updated_at) VALUES ('.($this->context?(int)$this->context->tenant.',':'').':customer,:name,:url,:username,:password,:owner,:interval,:due,:active,:created_by,:actor,:created_at,:now)');$stmt->execute($params);$id=(int)(method_exists($pdo,'lastInsertIdForTable')?$pdo->lastInsertIdForTable('tender_portals'):$pdo->lastInsertId());
        }
        return $id;
    }

    public function loggedIn(PDO $pdo,int $id,int $revision,int $actor,?DateTimeImmutable $now=null): void
    {
        $this->guard($pdo,3);
        if($this->context&&$actor!==$this->context->actor)throw new DomainException('Falscher Akteur.');
        if($this->context){$this->context->write($pdo,fn()=>$this->confirmLogin($pdo,$id,$revision,$actor,$now));return;}
        $this->confirmLogin($pdo,$id,$revision,$actor,$now);
    }
    private function confirmLogin(PDO $pdo,int $id,int $revision,int $actor,?DateTimeImmutable $now): void
    {
        $now??=new DateTimeImmutable();$row=$this->find($pdo,$id);
        $next=$row['login_interval_days']?$now->modify('+'.(int)$row['login_interval_days'].' days')->format('Y-m-d'):null;
        $stmt=$pdo->prepare('UPDATE tender_portals SET last_login_at=:now,last_login_by=:actor,next_login_due=:due,mail_sent_for=NULL,mail_sent_at=NULL,mail_claim_token=NULL,mail_retry_at=NULL,mail_error=NULL,revision=revision+1,updated_by=:updated_by,updated_at=:updated_at WHERE id=:id AND revision=:revision AND is_active=1'.$this->tenantSql());
        $stmt->execute([':now'=>$now->format('Y-m-d H:i:s'),':actor'=>$actor,':updated_by'=>$actor,':updated_at'=>$now->format('Y-m-d H:i:s'),':due'=>$next,':id'=>$id,':revision'=>$revision]);
        if (!$stmt->rowCount()) { throw new DomainException('Das Portal ist inaktiv oder wurde zwischenzeitlich geändert. Bitte neu laden.'); }
    }

    public function dueForUser(PDO $pdo,int $userId): array
    {
        $this->guard($pdo);
        if($this->context&&$userId!==$this->context->actor)throw new DomainException('Falscher Empfänger.');
        if (!self::ready($pdo)) { return []; }
        $stmt=$pdo->prepare('SELECT p.id,p.name,p.next_login_due,c.name AS customer_name FROM tender_portals p JOIN customers c ON c.id=p.customer_id WHERE p.responsible_user_id=:user AND p.is_active=1 AND p.next_login_due<=:today'.$this->tenantSql('p').' ORDER BY p.next_login_due,p.name LIMIT 20');
        $stmt->execute([':user'=>$userId,':today'=>date('Y-m-d')]);return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
