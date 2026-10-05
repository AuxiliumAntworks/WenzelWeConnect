<?php
declare(strict_types=1);

namespace App\Tenancy;

use PDO;

/** Resolves an existing pending reviewer row; never grants offer/action access. */
final class TenantOfferApproverIdentity
{
    public function __construct(private readonly PDO $pdo) {}

    /** Call after live offer/action authorization. $sysadmin is verified by SysadminAccess. */
    public function pendingRowId(int $actor, int $tenant, int $offerId, bool $sysadmin, bool $lock = false): int
    {
        if ($lock && !$this->pdo->inTransaction()) {
            throw new \LogicException('Reviewer identity locking requires a transaction');
        }
        $suffix = $lock ? ' FOR UPDATE' : '';
        $query = $this->pdo->prepare("SELECT * FROM users WHERE id=? AND status='active'".$suffix);
        $query->execute([$actor]);
        $user = $query->fetch(PDO::FETCH_ASSOC);
        if (!$user) { return 0; }
        $linked = (int)($user['wenzel_contact_id'] ?? 0);
        $params = [$tenant, $offerId];
        $joins = '';
        $identity = '0=1';
        if ($linked > 0) {
            $identity = 'oa.approver_contact_id=?';
            $params[] = $linked;
        }
        if (!$sysadmin) {
            // Preserve the legacy email/username matching, but only among active
            // internal contacts belonging to this offer's tenant. No alias expansion.
            $emails = [];
            foreach (['email', 'username'] as $field) {
                $value = trim((string)($user[$field] ?? ''));
                if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $emails[] = mb_strtolower($value);
                }
            }
            $emails = array_values(array_unique($emails));
            $joins = ' JOIN wenzel_contacts wc ON wc.id=oa.approver_contact_id AND wc.is_active=1'
                .' JOIN tenant_internal_contacts tc ON tc.contact_id=wc.id AND tc.tenant_id=o.tenant_id';
            if ($emails) {
                $identity .= ' OR LOWER(wc.email) IN ('.implode(',', array_fill(0, count($emails), '?')).')';
                array_push($params, ...$emails);
            }
        }
        // A Sysadmin override keeps its existing explicit-contact behavior and does
        // not claim somebody else's email-matched vote. Other pending rows are handled
        // by the existing decision workflow, with the actual global actor in its audit.
        $query = $this->pdo->prepare("SELECT oa.id FROM offer_approvals oa"
            .' JOIN offers o ON o.id=oa.offer_id'.$joins
            ." WHERE o.tenant_id=? AND o.id=? AND o.hidden_at IS NULL AND oa.status='pending'"
            .' AND ('.$identity.') ORDER BY oa.id LIMIT 1'.$suffix);
        $query->execute($params);
        return (int)$query->fetchColumn();
    }
}
