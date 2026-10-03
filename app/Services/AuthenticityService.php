<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\{Database, Env};
use App\Tenancy\TenantDomain;
use PDO;

/** Tenant identity is explicit. Never infer it from a user's current workspace or a mail recipient. */
final class AuthenticityService
{
    public function __construct(private readonly PDO $pdo, private readonly AuthenticityRegistry $registry = new AuthenticityRegistry()) {}

    public static function enabled(): bool { return Env::get('AUTHENTICITY_CHECK_ENABLED', '0') === '1'; }

    public static function configured(): ?self
    {
        if (!self::enabled()) { return null; }
        return new self(Database::pdo());
    }

    public function identity(?int $tenant): ?array
    {
        if ($tenant !== null && $tenant <= 0) { return null; }
        $legacy = (string)Env::get('AUTHENTICITY_LEGACY_TENANT_CODE', 'wenzel');
        if ($tenant === null && $legacy === '') { return null; }
        $s = $this->pdo->prepare('SELECT id,name,code,entry_domain FROM app_tenants WHERE '.($tenant === null ? 'code' : 'id').'=? AND access_enabled=1');
        $s->execute([$tenant ?? $legacy]); $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) { return null; }
        $domain = TenantDomain::normalize((string)$row['entry_domain']);
        if ($domain === null) { return null; }
        return ['tenant_id'=>(int)$row['id'], 'tenant_name'=>(string)$row['name'], 'url'=>'https://'.$domain.'/check'];
    }

    /** Persist the reservation before handing its code to the transport; failures retain the original mail. */
    public function prepare(?int $tenant): ?array
    {
        if ($tenant === null) { $tenant = TenantMailTemplateStore::tenant($this->pdo) ?: null; }
        $identity = $this->identity($tenant);
        if ($identity === null) { return null; }
        $identity['primary'] = TenantMailTemplateStore::within($this->pdo, $identity['tenant_id'], static fn(): string => SystemMailTemplateService::primary());
        $code = strtoupper(bin2hex(random_bytes(16)));
        $proof = $identity + ['code_hash'=>hash('sha256', $code)];
        $this->registry->put('mail', $proof['code_hash'], ['status'=>'pending', 'tenant_id'=>$proof['tenant_id']]);
        return $proof + ['code'=>implode('-', str_split($code, 4))];
    }

    public static function append(string $body, bool $html, array $proof): string
    {
        return \App\Views\AuthenticityMailRenderer::append($body, $html, $proof);
    }

    /** Only the successfully saved accepted mail archive can publish a positive mail result. */
    public function publish(array $row): void
    {
        $proof = $row['authenticity'] ?? null;
        if (!is_array($proof) || !isset($proof['code_hash'], $proof['tenant_id'])) { return; }
        // A replay of an older pending snapshot must never downgrade an accepted proof.
        if ($row['status'] !== 'accepted') { return; }
        $record = ['status'=>$row['status'], 'tenant_id'=>(int)$proof['tenant_id'], 'log_key'=>$row['log_key']];
        $this->registry->put('mail', $proof['code_hash'], $record);
        foreach ($row['message']['attachments'] as $attachment) {
            if (!empty($attachment['inline']) || !is_string($attachment['content_base64'] ?? null)) { continue; }
            $bytes = base64_decode($attachment['content_base64'], true);
            if ($bytes === false) { continue; }
            $hash = hash('sha256', $bytes);
            $this->registerFile((int)$proof['tenant_id'], $hash, strlen($bytes), 'mail', $row['log_key']);
        }
    }

    public function registerFile(int $tenant, string $hash, int $size, string $source, string $sourceId): void
    {
        if ($tenant < 1 || $size < 0 || !preg_match('/^[a-f0-9]{64}$/D', $hash)
            || !in_array($source, ['mail','offer_pdf','tender_package','tender_archive'], true)) { throw new \InvalidArgumentException('Ungültiger Dateinachweis.'); }
        $key = hash('sha256', $tenant.':'.$hash);
        // Keep separate tenant proofs for identical bytes. Never key only by hash.
        $this->registry->put('file', $key, ['tenant_id'=>$tenant, 'sha256'=>$hash, 'size'=>$size, 'source'=>$source, 'source_id'=>$sourceId]);
    }

    public function hasRegisteredFile(int $tenant, string $hash): bool
    {
        $record = $this->registry->get('file', hash('sha256', $tenant.':'.$hash));
        return $record !== null && (int)($record['tenant_id'] ?? 0) === $tenant && ($record['sha256'] ?? '') === $hash;
    }

    public function checkMail(string $input, string $authority, ?MailLogService $logs = null): ?array
    {
        if (strlen($input) > 80) { return null; }
        $code = strtoupper(preg_replace('/[\s-]+/', '', $input) ?? '');
        if (!preg_match('/^[A-F0-9]{32}$/D', $code)) { return null; }
        $hash = hash('sha256', $code);
        $proof = $this->registry->get('mail', $hash);
        if (!$proof || ($proof['status'] ?? null) !== 'accepted') { return null; }
        $identity = $this->publicIdentity((int)($proof['tenant_id'] ?? 0), $authority);
        if (!$identity) { return null; }
        $row = ($logs ?? new MailLogService())->read((string)$proof['log_key']);
        if ($row['status'] !== 'accepted' || ($row['authenticity']['code_hash'] ?? '') !== $hash
            || (int)($row['authenticity']['tenant_id'] ?? 0) !== (int)$identity['tenant_id']) { return null; }
        return ['kind'=>'mail', 'company'=>$identity['tenant_name'], 'sent_at'=>$row['finished_at'],
            'subject'=>$row['message']['subject'], 'sender'=>$row['message']['from_email']];
    }

    public function checkFile(string $hash, string $authority): array
    {
        $hash = strtolower(trim($hash));
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash)) { return []; }
        $results = [];
        foreach (TenantDomain::tenants($authority, false, $this->pdo) as $code) {
            $s = $this->pdo->prepare('SELECT id FROM app_tenants WHERE code=? AND access_enabled=1');
            $s->execute([$code]); $tenant = (int)$s->fetchColumn();
            if (!$tenant) { continue; }
            $proof = $this->registry->get('file', hash('sha256', $tenant.':'.$hash));
            if (!$proof || (int)($proof['tenant_id'] ?? 0) !== $tenant || ($proof['sha256'] ?? '') !== $hash) { continue; }
            $identity = $this->publicIdentity($tenant, $authority);
            if ($identity) { $results[] = ['kind'=>'file', 'company'=>$identity['tenant_name'], 'sha256'=>$hash, 'size'=>$proof['size']]; }
        }
        return $results;
    }

    private function publicIdentity(int $tenant, string $authority): ?array
    {
        $identity = $this->identity($tenant);
        if (!$identity) { return null; }
        $s = $this->pdo->prepare('SELECT code FROM app_tenants WHERE id=?'); $s->execute([$tenant]);
        return in_array($s->fetchColumn(), TenantDomain::tenants($authority, false, $this->pdo), true) ? $identity : null;
    }
}
