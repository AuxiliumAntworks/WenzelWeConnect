<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;

/** Ranks already permitted senders. A domain match never grants mailbox access. */
final class TenantSenderPreference
{
    public static function tenant(PDO $pdo, ?int $tenant = null): int
    {
        if ($tenant !== null) return $tenant;
        $explicit = TenantMailTemplateStore::explicitTenant($pdo);
        if ($explicit !== null) return $explicit;
        // Legacy send paths retain their owner even when another workspace is open.
        return TenantMailTemplateStore::legacyTenantId($pdo);
    }

    /** Never use the OAuth login domain: a shared mailbox can use another company's login. */
    public static function identity(PDO $pdo, int $tenant): array
    {
        $system = ''; $company = '';
        if ($tenant <= 0) return ['system'=>'', 'domains'=>[]];
        if (DatabaseSchema::cachedTableExists($pdo, 'tenant_mail_settings')) {
            $s = $pdo->prepare('SELECT values_json FROM tenant_mail_settings WHERE tenant_id=?');
            $s->execute([$tenant]);
            $profile = json_decode((string)($s->fetchColumn() ?: '{}'), true);
            $system = self::email((string)($profile['from_email'] ?? ''));
        }
        if (DatabaseSchema::cachedTableExists($pdo, 'tenant_company_contacts')) {
            $s = $pdo->prepare('SELECT central_json FROM tenant_company_contacts WHERE tenant_id=?');
            $s->execute([$tenant]);
            $central = json_decode((string)($s->fetchColumn() ?: '{}'), true);
            $company = self::email((string)($central['email'] ?? ''));
        }
        // Before mail-profile activation, global mail settings belong only to their legacy owner.
        if ($system === '' && !TenantMailConfiguration::active($pdo)
            && $tenant === TenantMailTemplateStore::legacyTenantId($pdo)) {
            $system = self::email(SettingsReader::offer($pdo, 'offer_mail_from_email', ''));
        }
        $domains = [];
        foreach ([$system, $company] as $email) {
            if ($email !== '') $domains[] = substr($email, strrpos($email, '@') + 1);
        }
        return ['system'=>$system, 'domains'=>array_values(array_unique($domains))];
    }

    public static function select(PDO $pdo, int $tenant, array $options, array $preferences): ?array
    {
        return self::choose($options, $preferences, self::identity($pdo, $tenant));
    }

    public static function choose(array $options, array $preferences, array $identity): ?array
    {
        $best = []; $bestRank = 3;
        foreach ($options as $option) {
            $email = self::email((string)($option['mailbox_address'] ?? ''));
            $domain = $email === '' ? '' : substr($email, strrpos($email, '@') + 1);
            $matches = $domain !== '' && in_array($domain, $identity['domains'], true);
            $rank = $matches && ($option['mailbox_type'] ?? '') === 'personal' ? 0
                : ($email !== '' && $email === $identity['system'] ? 1 : ($matches ? 2 : 3));
            if ($rank < $bestRank) { $best = []; $bestRank = $rank; }
            if ($rank === $bestRank) $best[] = $option;
        }
        // Preserve the established last/default/first order inside the best matching group.
        $preferred = (int)($preferences['last_sender_mailbox_id'] ?? $preferences['default_sender_mailbox_id'] ?? 0);
        foreach ($best as $option) if ((int)$option['id'] === $preferred) return $option;
        foreach ($best as $option) if (!empty($option['is_default_sender'])) return $option;
        return $best[0] ?? null;
    }

    private static function email(string $email): string
    {
        $email = strtolower(trim($email));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }
}
