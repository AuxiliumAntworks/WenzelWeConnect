<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use App\Services\MailMessage;
use App\Services\SystemMailTemplateService;
use PDO;

/**
 * Paket C-II-b2: mails about a price request (request, status change, conversation) go through the tenant's own mail
 * transport and archive copy (TenantMailDelivery, no global fallback), like the internal offer mail.
 * GM-5 (28.11.2026, Nutzerentscheidung, alle Mandanten): also for the legacy owner; Reply-To is the acting user
 * (setting „Antwortadresse“). Only requests without tenant (none live) keep the global mail path.
 */
final class TenantPriceRequestMail
{
    /** Tenant of the request, null without tenant. Read from the record, never from a caller row. */
    public static function tenantOf(PDO $pdo, array|int $request): ?int
    {
        $id = is_array($request) ? (int)($request['id'] ?? 0) : $request;
        if ($id < 1 || !DatabaseSchema::hasColumn($pdo, 'spot_price_requests', 'tenant_id')) return null;
        $s = $pdo->prepare('SELECT tenant_id FROM spot_price_requests WHERE id=?');
        $s->execute([$id]);
        $tenant = (int)$s->fetchColumn();
        return $tenant > 0 ? $tenant : null;
    }

    /** @param array $replyUser acting user; Reply-To follows the tenant's setting „Antwortadresse“ (GM-5, 28.11.2026). */
    public static function send(PDO $pdo, int $tenant, string $to, string $subject, string $body, array $replyUser = []): bool
    {
        // Mail frame (logo, colours, footer) and Reply-To setting of the request's tenant, not of the legacy owner.
        return \App\Services\TenantMailTemplateStore::within($pdo, $tenant, static function () use ($pdo, $tenant, $to, $subject, $body, $replyUser): bool {
            $replyTo = $replyUser !== [] ? \App\Services\MailSenderService::replyTo($replyUser) : '';
            [$prepared, $html] = SystemMailTemplateService::prepare($subject, $body, true);
            return TenantMailDelivery::send($pdo, $tenant, new MailMessage($to, $subject, $prepared, '', '', $replyTo, '', '', $html, [], 'text', $tenant), true);
        });
    }
}
