<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\MailMessage;
use App\Services\SystemMailTemplateService;
use PDO;

/**
 * Paket C-II-b2: mails about a price request of a further tenant (request, status change, conversation) go through
 * the tenant's own mail transport and archive copy (TenantMailDelivery, no global fallback), like the internal offer
 * mail. Requests of the previous path (tenant_id NULL or legacy owner) keep the existing global mail path unchanged.
 */
final class TenantPriceRequestMail
{
    /** Tenant of a further tenant's request, null for the previous path. Read from the record, never from a caller row. */
    public static function tenantOf(PDO $pdo, array|int $request): ?int
    {
        $id = is_array($request) ? (int)($request['id'] ?? 0) : $request;
        if ($id < 1 || !DatabaseSchema::hasColumn($pdo, 'spot_price_requests', 'tenant_id')) return null;
        $s = $pdo->prepare('SELECT tenant_id FROM spot_price_requests WHERE id=?');
        $s->execute([$id]);
        $tenant = (int)$s->fetchColumn();
        return $tenant > 0 && $tenant !== TenantLegacyOwner::id($pdo) ? $tenant : null;
    }

    public static function send(PDO $pdo, int $tenant, string $to, string $subject, string $body): bool
    {
        [$body, $html] = SystemMailTemplateService::prepare($subject, $body, true);
        return TenantMailDelivery::send($pdo, $tenant, new MailMessage($to, $subject, $body, '', '', '', '', '', $html, [], 'text', $tenant));
    }
}
