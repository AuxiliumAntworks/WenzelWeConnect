<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Services\OfferDeliveryStatusService;
use PDO;

/** Preserve a verified PDF binding across delivery bookkeeping, without rewriting historical hashes. */
final class TenantOfferDeliveredState
{
    private const ACTION = 'pdf.send.state_binding';
    private const FIELDS = [
        'delivered_at',
        'sales_reminder_days', 'sales_reminder_due_at', 'sales_reminder_sent_at', 'sales_reminder_last_error',
        'customer_reminder_days', 'customer_reminder_due_at', 'customer_reminder_sent_at', 'customer_reminder_last_error',
    ];

    private static function contentHash(array $snapshot): string
    {
        foreach (self::FIELDS as $field) unset($snapshot['offer'][$field]);
        return TenantOfferApprovalWorkflow::businessHash($snapshot);
    }

    private static function key(int $tenant, int $offer, string $hash): string
    {
        return substr(hash('sha256', self::ACTION.':'.$tenant.':'.$offer.':'.$hash), 0, 32);
    }

    public static function matches(PDO $pdo, int $tenant, int $offer, array $snapshot, string $hash): bool
    {
        if ($tenant < 1 || $offer < 1 || (int)($snapshot['offer']['tenant_id'] ?? 0) !== $tenant
            || (int)($snapshot['offer']['id'] ?? 0) !== $offer || !preg_match('/^[a-f0-9]{64}$/D', $hash)) return false;
        if (hash_equals($hash, TenantOfferApprovalWorkflow::businessHash($snapshot))) return true;
        if (!\App\Core\DatabaseSchema::tableExists($pdo, 'tenant_offer_workflow_audit')) return false;
        $s = $pdo->prepare('SELECT after_values FROM tenant_offer_workflow_audit WHERE tenant_id=? AND offer_id=? AND action_code=? AND request_key=?');
        $s->execute([$tenant, $offer, self::ACTION, self::key($tenant, $offer, $hash)]);
        $proof = json_decode((string)($s->fetchColumn() ?: '{}'), true);
        return is_array($proof) && ($proof['version'] ?? null) === 1
            && is_string($proof['business_hash'] ?? null) && hash_equals($hash, $proof['business_hash'])
            && is_string($proof['content_hash'] ?? null) && hash_equals(self::contentHash($snapshot), $proof['content_hash']);
    }

    public static function apply(PDO $pdo, int $actor, int $tenant, int $offer): void
    {
        self::remember($pdo, $actor, $tenant, $offer);
        OfferDeliveryStatusService::markDelivered($pdo, $offer, $actor, $tenant);
    }

    /** Called while the verified binding is locked, before transport or bookkeeping changes. */
    public static function remember(PDO $pdo, int $actor, int $tenant, int $offer): void
    {
        if (!$pdo->inTransaction()) throw new \LogicException('Delivery state requires the result transaction.');
        $s = $pdo->prepare('SELECT id FROM offers WHERE tenant_id=? AND id=? FOR UPDATE');
        $s->execute([$tenant, $offer]);
        if (!$s->fetchColumn()) throw new \DomainException('Angebot nicht verfügbar.');
        $s = $pdo->prepare('SELECT business_hash FROM tenant_offer_approval_documents WHERE tenant_id=? AND offer_id=? FOR UPDATE');
        $s->execute([$tenant, $offer]);
        $hash = $s->fetchColumn();
        $snapshot = (new TenantOfferContentSnapshot($pdo))->capture($tenant, $offer);
        // Only an exact, still-valid original binding can establish the compatibility proof.
        // A concurrent business edit must never be legitimized by the delivery result.
        if (is_string($hash) && hash_equals($hash, TenantOfferApprovalWorkflow::businessHash($snapshot))) {
            $key = self::key($tenant, $offer, $hash);
            $s = $pdo->prepare('SELECT id FROM tenant_offer_workflow_audit WHERE tenant_id=? AND request_key=?');
            $s->execute([$tenant, $key]);
            if (!$s->fetchColumn()) {
                $pdo->prepare('INSERT INTO tenant_offer_workflow_audit(tenant_id,offer_id,actor_id,action_code,request_key,before_values,after_values) VALUES(?,?,?,?,?,NULL,?)')
                    ->execute([$tenant, $offer, $actor, self::ACTION, $key, json_encode([
                        'version'=>1, 'business_hash'=>$hash, 'content_hash'=>self::contentHash($snapshot),
                    ], JSON_THROW_ON_ERROR)]);
            }
        }
    }
}
