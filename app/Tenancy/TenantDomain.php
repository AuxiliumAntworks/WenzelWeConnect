<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;

/** Explicit host assignments and domain master data list candidates; neither grants permissions. */
final class TenantDomain
{
    /**
     * Deployment bridge only: the assignments migrated by 478 apply while tenant_domains does not exist yet,
     * so uploading the code before running the migration keeps the previous behaviour.
     */
    private const LEGACY_DOMAINS = [
        'wemail.wenzel-logistics.com' => ['code'=>'wenzel','requires_workspace'=>0,'login_branding'=>0],
        'wemail.global-mind.at' => ['code'=>'globalmind','requires_workspace'=>0,'login_branding'=>1],
        'weconnect.global-mind.at' => ['code'=>'globalmind','requires_workspace'=>1,'login_branding'=>0],
    ];
    /** @var array<string,list<array<string,mixed>>> request-scoped lookups per connection and host */
    private static array $rows = [];

    public static function dedicatedTenant(string $authority, ?\PDO $pdo = null): ?string
    {
        if (!preg_match('/^([a-z0-9.-]+)(?::(?:80|443))?$/iD', $authority, $match)) return null;
        return self::exclusive($match[1], $pdo)['code'] ?? null;
    }

    /** Exclusive assignment of a host (any port), including its presentation and lock flags. */
    public static function exclusive(string $host, ?\PDO $pdo = null): ?array
    {
        try { $host = self::normalize($host); } catch (\InvalidArgumentException) { return null; }
        if ($host === null) return null;
        $pdo ??= \App\Core\Database::optionalPdo();
        if ($pdo === null) return null;
        foreach (self::rows($pdo, $host) as $row) if ((int)$row['is_exclusive'] === 1) return $row;
        return null;
    }

    public static function normalize(string $value): ?string
    {
        if(preg_match('/[\x00-\x20\x7f]/',trim($value,' ')))throw new \InvalidArgumentException('Bitte eine Domain ohne Leerzeichen oder Steuerzeichen eingeben.');
        $value=strtolower(rtrim(trim($value),'.'));
        if($value==='')return null;
        if(strlen($value)>253 || !str_contains($value,'.') || filter_var($value,FILTER_VALIDATE_IP) || !filter_var($value,FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) {
            throw new \InvalidArgumentException('Bitte nur den Domainnamen eingeben, ohne https://, Port oder Pfad, z. B. weconnect.global-mind.at.');
        }
        return $value;
    }

    public static function tenant(string $authority, bool $local = false, ?\PDO $pdo = null): ?string
    {
        $tenants=self::tenants($authority,$local,$pdo);
        return count($tenants)===1?$tenants[0]:null;
    }

    /** @return list<string> */
    public static function tenants(string $authority, bool $local = false, ?\PDO $pdo = null): array
    {
        if ($local && in_array($authority, ['127.0.0.1:8088', 'localhost:8088'], true)) {
            return ['wenzel'];
        }
        if (!preg_match('/^([a-z0-9.-]+)(?::(?:80|443))?$/iD', $authority, $match)) {
            return [];
        }
        if(!$pdo)return [];
        try{$host=self::normalize($match[1]);}catch(\InvalidArgumentException){return [];}
        if($host===null)return [];
        $rows=self::rows($pdo,$host);
        foreach($rows as $row)if((int)$row['is_exclusive']===1)return [(string)$row['code']];
        $s=$pdo->prepare('SELECT code FROM app_tenants WHERE entry_domain=? ORDER BY code');$s->execute([$host]);
        $codes=array_merge($s->fetchAll(\PDO::FETCH_COLUMN),array_map(static fn($row)=>(string)$row['code'],$rows));
        $codes=array_values(array_unique($codes));sort($codes);
        return $codes;
    }

    public static function baseUrl(string $tenant, \PDO $pdo): string
    {
        $s=$pdo->prepare('SELECT entry_domain FROM app_tenants WHERE code=?');$s->execute([$tenant]);
        $host=$s->fetchColumn();
        if (!$host) { throw new \DomainException('Keine Mandantendomain hinterlegt.'); }
        return 'https://' . $host;
    }

    /** Early, database-free lock kept until Global Mind's release step (with the matching .htaccess rule). */
    public static function enforceSetupLock(array $server): void
    {
        // Lock all ports too, even though canonical link resolution allows only 80/443.
        if (!preg_match('/^weconnect\.global-mind\.at\.?(?::[0-9]+)?$/iD', (string)($server['HTTP_HOST'] ?? ''))) { return; }
        self::deny('GlobalMind');
    }

    /**
     * Data-driven lock for every tenant: an exclusive domain marked requires_workspace answers 503 until the
     * tenant's workspace is released. Called by each entry point directly after loading .env.
     */
    public static function enforceWorkspaceLock(array $server, ?\PDO $pdo): void
    {
        if ($pdo === null || !preg_match('/^([a-z0-9.-]+?)\.?(?::[0-9]+)?$/iD', (string)($server['HTTP_HOST'] ?? ''), $match)) { return; }
        $row = self::exclusive($match[1], $pdo);
        if ($row === null || (int)$row['requires_workspace'] !== 1) { return; }
        $s = $pdo->prepare('SELECT 1 FROM app_tenants t JOIN tenant_workspace_releases r ON r.tenant_id=t.id AND r.is_ready=1 WHERE t.id=? AND t.access_enabled=1');
        $s->execute([(int)$row['tenant_id']]);
        if ($s->fetchColumn()) { return; }
        self::deny((string)$row['name']);
    }

    private static function deny(string $name): never
    {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        exit($name.' WeConnect wird eingerichtet. Der Mandant ist noch nicht für den Betrieb freigegeben.');
    }

    /** @return list<array<string,mixed>> */
    private static function rows(\PDO $pdo, string $host): array
    {
        $key = spl_object_id($pdo).'|'.$host;
        if (array_key_exists($key, self::$rows)) return self::$rows[$key];
        if (DatabaseSchema::tableExists($pdo, 'tenant_domains')) {
            $s = $pdo->prepare('SELECT d.tenant_id,d.is_exclusive,d.requires_workspace,d.login_branding,t.code,t.name FROM tenant_domains d JOIN app_tenants t ON t.id=d.tenant_id WHERE d.domain=? ORDER BY t.code');
            $s->execute([$host]);
            $rows = $s->fetchAll(\PDO::FETCH_ASSOC);
        } else {
            $rows = [];
            if (isset(self::LEGACY_DOMAINS[$host])) {
                $legacy = self::LEGACY_DOMAINS[$host];
                $s = $pdo->prepare('SELECT id,code,name FROM app_tenants WHERE code=?');$s->execute([$legacy['code']]);
                if ($t = $s->fetch(\PDO::FETCH_ASSOC)) $rows[] = ['tenant_id'=>(int)$t['id'],'is_exclusive'=>1,'requires_workspace'=>$legacy['requires_workspace'],'login_branding'=>$legacy['login_branding'],'code'=>$t['code'],'name'=>$t['name']];
            }
        }
        return self::$rows[$key] = $rows;
    }

    /** Tests and long-running workers that change assignments within one process. */
    public static function forget(): void { self::$rows = []; }
}
