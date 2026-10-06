<?php
declare(strict_types=1);
namespace App\Tenancy;

/** Explicit host assignments and domain master data list candidates; neither grants permissions. */
final class TenantDomain
{
    /** Explicitly assigned entry points; canonical URL generation stays in master data. */
    private const DEDICATED_TENANTS = [
        'wemail.wenzel-logistics.com' => 'wenzel',
        'wemail.global-mind.at' => 'globalmind',
        'weconnect.global-mind.at' => 'globalmind',
    ];

    public static function dedicatedTenant(string $authority): ?string
    {
        if (!preg_match('/^([a-z0-9.-]+)(?::(?:80|443))?$/iD', $authority, $match)) return null;
        try { $host = self::normalize($match[1]); } catch (\InvalidArgumentException) { return null; }
        return self::DEDICATED_TENANTS[$host ?? ''] ?? null;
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
        $dedicatedTenant = self::dedicatedTenant($authority);
        if ($dedicatedTenant !== null) {
            $s = $pdo->prepare('SELECT code FROM app_tenants WHERE code=?');
            $s->execute([$dedicatedTenant]);
            return $s->fetchAll(\PDO::FETCH_COLUMN);
        }
        $s=$pdo->prepare('SELECT code FROM app_tenants WHERE entry_domain=? ORDER BY code');$s->execute([$host]);
        return $s->fetchAll(\PDO::FETCH_COLUMN);
    }

    public static function baseUrl(string $tenant, \PDO $pdo): string
    {
        $s=$pdo->prepare('SELECT entry_domain FROM app_tenants WHERE code=?');$s->execute([$tenant]);
        $host=$s->fetchColumn();
        if (!$host) { throw new \DomainException('Keine Mandantendomain hinterlegt.'); }
        return 'https://' . $host;
    }

    /** No environment switch can release unisolated legacy routes on this host. */
    public static function enforceSetupLock(array $server): void
    {
        // Lock all ports too, even though canonical link resolution allows only 80/443.
        if (!preg_match('/^weconnect\.global-mind\.at\.?(?::[0-9]+)?$/iD', (string)($server['HTTP_HOST'] ?? ''))) { return; }
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        exit('GlobalMind WeConnect wird eingerichtet. Der Mandant ist noch nicht für den Betrieb freigegeben.');
    }
}
