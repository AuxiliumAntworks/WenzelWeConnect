<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DatabaseSchema;
use PDO;
use Throwable;

final class OfferApprovalShowStateReference
{
    public static function rows(PDO $pdo, int $offerId): array {
        if ($offerId <= 0 || !DatabaseSchema::tableExists($pdo, 'offer_approvals')) { return []; }
        try {
            $stmt = $pdo->prepare('SELECT oa.*,wc.name AS approver_name,wc.email AS approver_email,u.name AS decided_by_name
            FROM offer_approvals oa
            LEFT JOIN wenzel_contacts wc ON wc.id=oa.approver_contact_id
            LEFT JOIN users u ON u.id=oa.decided_by_user_id
            WHERE oa.offer_id=:offer_id
            ORDER BY wc.name,oa.id');
            $stmt->execute([':offer_id'=>$offerId]);
            return $stmt->fetchAll() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function userContactIds(PDO $pdo, array $user): array {
        $ids = [];
        $linked = (int)($user['wenzel_contact_id'] ?? 0);
        if ($linked > 0) { $ids[] = $linked; }
        if (DatabaseSchema::tableExists($pdo, 'wenzel_contacts')) {
            $emails = [];
            foreach (['email','username'] as $field) {
                $value = trim((string)($user[$field] ?? ''));
                if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL)) { $emails[] = mb_strtolower($value); }
            }
            $emails = array_values(array_unique($emails));
            if ($emails) {
                try {
                    $ph = [];
                    $params = [];
                    foreach ($emails as $i => $email) { $key=':approval_email_'.$i; $ph[]=$key; $params[$key]=$email; }
                    $stmt = $pdo->prepare('SELECT id FROM wenzel_contacts WHERE is_active=1 AND LOWER(email) IN ('.implode(',', $ph).')');
                    $stmt->execute($params);
                    foreach (($stmt->fetchAll(PDO::FETCH_COLUMN) ?: []) as $id) { $ids[] = (int)$id; }
                } catch (Throwable $e) {}
            }
        }
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    public static function contacts(PDO $pdo,?int $tenant=null): array {
        try {
            if (!DatabaseSchema::tableExists($pdo, 'wenzel_contacts')) { return []; }
            return $pdo->query('SELECT wc.*, COALESCE(ca.name,d.name,"Allgemein") AS area_name, cr.name AS role_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id LEFT JOIN wenzel_contact_areas ca ON ca.id=wc.area_id LEFT JOIN wenzel_contact_roles cr ON cr.id=wc.role_id WHERE wc.is_active=1'.\App\Tenancy\TenantContactScope::optionPredicate($pdo,$tenant).' ORDER BY COALESCE(ca.sort_order,d.sort_order,999), COALESCE(ca.name,d.name,"Allgemein"), COALESCE(cr.sort_order,999), wc.name')->fetchAll() ?: [];
        } catch (Throwable $e) { return []; }
    }
}
