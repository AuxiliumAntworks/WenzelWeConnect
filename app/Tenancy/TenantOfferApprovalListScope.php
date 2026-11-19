<?php
declare(strict_types=1);
namespace App\Tenancy;

use App\Core\DatabaseSchema;
use PDO;

/**
 * Paket C-II-d, decision D11 (12.11.2026): list filter "Meine Freigaben" in the tenant offer mode.
 * Same reviewer identity as TenantOfferApproverIdentity (linked internal contact or e-mail/username match), restricted to
 * active internal contacts of the working tenant. Only narrows the already tenant-filtered list; grants no access.
 */
final class TenantOfferApprovalListScope
{
    /** @return array{contactIds:list<int>,where:list<string>,params:array<string,int>} */
    public static function forUser(PDO $pdo, array $user, int $tenant): array
    {
        $none = ['contactIds'=>[], 'where'=>['1=0'], 'params'=>[]];
        if ($tenant < 1 || !DatabaseSchema::tableExists($pdo, 'wenzel_contacts') || !DatabaseSchema::tableExists($pdo, 'tenant_internal_contacts')) {
            return $none;
        }
        $identity = [];
        $params = [':approval_scope_tenant'=>$tenant];
        $linked = (int)($user['wenzel_contact_id'] ?? 0);
        if ($linked > 0) {
            $identity[] = 'wc.id=:approval_scope_linked';
            $params[':approval_scope_linked'] = $linked;
        }
        $emails = [];
        foreach (['email', 'username'] as $field) {
            $value = trim((string)($user[$field] ?? ''));
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) $emails[] = mb_strtolower($value);
        }
        $placeholders = [];
        foreach (array_values(array_unique($emails)) as $index => $email) {
            $placeholders[] = ':approval_scope_email_'.$index;
            $params[':approval_scope_email_'.$index] = $email;
        }
        if ($placeholders) $identity[] = 'LOWER(wc.email) IN ('.implode(',', $placeholders).')';
        if (!$identity) return $none;
        $statement = $pdo->prepare('SELECT DISTINCT wc.id FROM wenzel_contacts wc
            JOIN tenant_internal_contacts tc ON tc.contact_id=wc.id AND tc.tenant_id=:approval_scope_tenant
            WHERE wc.is_active=1 AND ('.implode(' OR ', $identity).') ORDER BY wc.id');
        $statement->execute($params);
        $contactIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if (!$contactIds) return $none;
        $where = ["COALESCE(o.approval_status,'not_requested')='requested'"];
        $listParams = [];
        $keys = [];
        foreach ($contactIds as $index => $id) {
            $keys[] = ':approval_list_contact_'.$index;
            $listParams[':approval_list_contact_'.$index] = $id;
        }
        $where[] = 'EXISTS (SELECT 1 FROM offer_approvals oa WHERE oa.offer_id=o.id AND oa.status=\'pending\' AND oa.approver_contact_id IN ('.implode(',', $keys).'))';
        return ['contactIds'=>$contactIds, 'where'=>$where, 'params'=>$listParams];
    }
}
