<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Auth\SysadminAccess;
use DomainException;
use InvalidArgumentException;
use PDO;
use Throwable;

/** Explicit per-tenant permissions. Transport, membership and campaign checks remain separate. */
final class TenantNewsletterPolicy
{
    public const TYPES = [
        'presentation' => 'Firmenvorstellungen',
        'newsletter_classic' => 'Newsletter klassisch',
        'newsletter_compact' => 'Newsletter kompakt',
        'info_mail' => 'Allgemeine Info-Mails',
    ];

    public function __construct(private readonly PDO $pdo) {}

    public static function ready(PDO $pdo): bool
    {
        $s = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('tenant_newsletter_policies','tenant_newsletter_policy_audit')");
        return (int)$s->fetchColumn() === 2;
    }

    public static function administrationVisible(): bool
    {
        if (\App\Core\Env::get('TENANT_NEWSLETTER_POLICY_UI') !== '1') return false;
        if (\App\Auth\Auth::isViewAsActive() || \App\Auth\Auth::isImpersonating() || !\App\Auth\Auth::isSysadmin()) return false;
        try {
            $pdo = \App\Core\Database::optionalPdo();
            return $pdo !== null && self::ready($pdo);
        } catch (Throwable) {
            return false;
        }
    }

    public function authorizeAdministrator(int $actor, bool $lock = false): void
    {
        if (!SysadminAccess::allows($this->pdo, $actor, $lock)) {
            throw new DomainException('Keine Berechtigung für diese Einstellungen.');
        }
    }

    public static function normalize(array $types): array
    {
        foreach ($types as $type) {
            if (!is_string($type) || !array_key_exists($type, self::TYPES)) {
                throw new InvalidArgumentException('Ungültige Versandart.');
            }
        }
        return array_values(array_intersect(array_keys(self::TYPES), $types));
    }

    public function read(int $tenant): array
    {
        $s = $this->pdo->prepare('SELECT t.id,t.name,p.allowed_types_json,p.revision FROM app_tenants t LEFT JOIN tenant_newsletter_policies p ON p.tenant_id=t.id WHERE t.id=?');
        $s->execute([$tenant]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('Mandant nicht gefunden.');
        // An unconfigured tenant never inherits another tenant's permissions.
        $types = $row['allowed_types_json'] === null ? [] : json_decode($row['allowed_types_json'], true, 512, JSON_THROW_ON_ERROR);
        return ['id' => (int)$row['id'], 'name' => $row['name'], 'types' => self::normalize($types), 'revision' => (int)($row['revision'] ?? 0)];
    }

    public function load(int $actor, int $tenant): array
    {
        $this->authorizeAdministrator($actor);
        $contexts = $this->pdo->query('SELECT id,name FROM app_tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        return ['contexts' => $contexts, 'target' => $this->read($tenant)];
    }

    public function save(int $actor, int $tenant, int $expectedRevision, array $types): bool
    {
        $types = self::normalize($types);
        if ($tenant < 1 || $expectedRevision < 0) throw new InvalidArgumentException('Ungültiger Formularbezug.');
        $this->pdo->beginTransaction();
        try {
            $this->authorizeAdministrator($actor, true);
            // Lock the parent as well: two first-time saves cannot both create revision 1.
            $s = $this->pdo->prepare('SELECT id FROM app_tenants WHERE id=? FOR UPDATE');
            $s->execute([$tenant]);
            if (!$s->fetchColumn()) throw new DomainException('Mandant nicht gefunden.');
            $before = $this->read($tenant);
            if ($before['revision'] !== $expectedRevision) throw new PermissionConflict('Die Versandarten wurden inzwischen geändert. Bitte neu laden.');
            if ($before['types'] === $types && $before['revision'] > 0) {
                $this->pdo->commit();
                return false;
            }
            $json = json_encode($types, JSON_THROW_ON_ERROR);
            $s = $this->pdo->prepare('INSERT INTO tenant_newsletter_policies(tenant_id,allowed_types_json,revision) VALUES(?,?,1) ON DUPLICATE KEY UPDATE allowed_types_json=VALUES(allowed_types_json),revision=revision+1');
            $s->execute([$tenant, $json]);
            $s = $this->pdo->prepare('INSERT INTO tenant_newsletter_policy_audit(tenant_id,actor_id,before_types_json,after_types_json) VALUES(?,?,?,?)');
            $s->execute([$tenant, $actor, json_encode($before['types'], JSON_THROW_ON_ERROR), $json]);
            $this->pdo->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }
}
