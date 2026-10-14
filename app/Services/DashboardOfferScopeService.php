<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;
use App\Core\DatabaseSchema;

final class DashboardOfferScopeService
{
    public static function scope(?int $actorId, PDO $pdo, array $user, string $offerAlias = 'o'): array {
        $userId = (int)($user['id'] ?? $actorId ?? 0);
        $contactId = (int)($user['wenzel_contact_id'] ?? 0);
        $a = preg_replace('/[^A-Za-z0-9_]/', '', $offerAlias) ?: 'o';
        $info = [
            'where' => [],
            'params' => [],
            'contact' => null,
            'label' => 'Benutzerbezug',
            'description' => 'von mir angelegt',
            'mode' => 'user',
        ];

        if ($contactId > 0 && DatabaseSchema::tableExists($pdo, 'wenzel_contacts') && DatabaseSchema::tableExists($pdo, 'offer_contact_assignments')) {
            try {
                $stmt = $pdo->prepare('SELECT wc.*, d.name AS department_name FROM wenzel_contacts wc LEFT JOIN wenzel_contact_departments d ON d.id=wc.department_id WHERE wc.id=:id AND wc.is_active=1 LIMIT 1');
                $stmt->execute([':id'=>$contactId]);
                $contact = $stmt->fetch();
                if ($contact) {
                    $roleLabels = [
                        'processor' => 'Innendienst',
                        'sales' => 'Kundenbetreuer',
                        'dispatcher' => 'Dispo',
                        'area_lead' => 'Bereichsleitung',
                        'mailbox' => 'Auftragsmail',
                    ];
                    $roles = [];
                    foreach (array_keys($roleLabels) as $role) {
                        if (\App\Services\OfferContactRoleService::isValid($pdo, (int)$contact['id'], $role)) {
                            $roles[] = $role;
                        }
                    }
                    if (!$roles) {
                        $dept = strtolower((string)($contact['department_name'] ?? ''));
                        if (!empty($contact['is_sales']) || str_contains($dept, 'außen') || str_contains($dept, 'aussen')) { $roles[] = 'sales'; }
                        if (!empty($contact['is_processor']) || str_contains($dept, 'innen')) { $roles[] = 'processor'; }
                    }
                    if (!$roles) { $roles = array_keys($roleLabels); }
                    $placeholders = [];
                    foreach (array_values(array_unique($roles)) as $idx=>$role) {
                        $key = ':dash_role_'.$idx;
                        $placeholders[] = $key;
                        $info['params'][$key] = $role;
                    }
                    $info['params'][':dash_contact_id'] = (int)$contact['id'];
                    $info['where'][] = 'EXISTS (SELECT 1 FROM offer_contact_assignments oca_dash WHERE oca_dash.offer_id='.$a.'.id AND oca_dash.contact_id=:dash_contact_id AND oca_dash.assignment_role IN ('.implode(',', $placeholders).'))';
                    $info['contact'] = $contact;
                    $roleNames = [];
                    foreach (array_values(array_unique($roles)) as $role) {
                        $roleNames[] = $roleLabels[$role] ?? 'Ansprechpartner';
                    }
                    $roleLabel = implode(' / ', array_unique($roleNames));
                    $info['label'] = $roleLabel.' + Anlage';
                    $info['description'] = 'zugeordnet als '.strtolower($roleLabel).' oder von mir angelegt';
                    $info['mode'] = 'contact';
                }
            } catch (Throwable) {}
        }

        if ($userId > 0 && DatabaseSchema::hasColumn($pdo, 'offers', 'created_by')) {
            $info['where'][] = $a.'.created_by = :dash_created_uid';
            $info['params'][':dash_created_uid'] = $userId;
        }
        if (!$info['where']) { $info['where'][] = '1=0'; }
        return $info;
    }
}
