<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use App\Core\DatabaseSchema;
use App\Core\Audit;

final class UserProfileService
{
    public static function process(PDO $pdo, array $actor, array $permissions, array $query, array $input, array $server, array &$state, ?int $actorId): array
    {

    \App\Services\UserSignatureSchemaService::ensureUserMail($pdo);
    $uid = (int)($actorId ?? 0);
    $userPreferenceDefinitions = array_filter(
        UserPreferenceService::definitions(),
        static fn(array $definition): bool => empty($definition['permission']) || !empty($permissions[(string)$definition['permission']])
    );
    $userPreferenceError = '';
    if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($input['action'] ?? '') === 'save_user_preferences') {
        try {
            $preferenceInput = is_array($input['preferences'] ?? null) ? $input['preferences'] : [];
            $beforePreferences = UserPreferenceService::storedValues($pdo, $uid);
            $savedPreferences = UserPreferenceService::saveDefined($pdo, $uid, $preferenceInput, array_keys($userPreferenceDefinitions));
            if (array_key_exists(UserPreferenceService::CUSTOMER_REVENUE_ONLY, $savedPreferences)) {
                if (!isset($state['admin_filter_memory']) || !is_array($state['admin_filter_memory'])) { $state['admin_filter_memory'] = []; }
                $customerFilterMemory = &$state['admin_filter_memory']['/system/customers'];
                if (!is_array($customerFilterMemory)) { $customerFilterMemory = ['query' => [], 'saved_at' => time()]; }
                if (!is_array($customerFilterMemory['query'] ?? null)) { $customerFilterMemory['query'] = []; }
                $customerFilterMemory['query']['revenue_only'] = $savedPreferences[UserPreferenceService::CUSTOMER_REVENUE_ONLY] ? '1' : '0';
                $customerFilterMemory['saved_at'] = time();
                unset($customerFilterMemory);
            }
            Audit::log('user.preferences.updated', $uid, 'user', (string)$uid, [
                'before' => array_intersect_key($beforePreferences, $userPreferenceDefinitions),
                'after' => $savedPreferences,
            ]);
            return ['redirect'=>'/system/profile?preferences_saved=1#user-preferences'];
        } catch (Throwable $e) {
            error_log('User preferences save failed: '.$e->getMessage());
            $userPreferenceError = 'Die persönlichen Einstellungen konnten nicht gespeichert werden. Bitte prüfen, ob die aktuelle Datenbankmigration ausgeführt wurde.';
        }
    }
    $userPreferenceValues = UserPreferenceService::storedValues($pdo, $uid);
    if (DatabaseSchema::tableExists($pdo, 'users') && !DatabaseSchema::hasColumn($pdo, 'users', 'signature_text')) { try { $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name"); } catch (Throwable) {} }
    $hasContactLink = DatabaseSchema::hasColumn($pdo, 'users', 'wenzel_contact_id') && DatabaseSchema::tableExists($pdo, 'wenzel_contacts');
    $select = 'SELECT u.*';
    $join = '';
    if ($hasContactLink) {
        $select .= ', wc.name AS linked_contact_name';
        $select .= DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'first_name') ? ', wc.first_name AS linked_contact_first_name' : ', NULL AS linked_contact_first_name';
        $select .= DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'last_name') ? ', wc.last_name AS linked_contact_last_name' : ', NULL AS linked_contact_last_name';
        $select .= ', wc.role_title AS linked_contact_role, wc.email AS linked_contact_email, wc.phone AS linked_contact_phone, wc.mobile AS linked_contact_mobile';
        if (DatabaseSchema::tableExists($pdo, 'wenzel_contact_departments') && DatabaseSchema::hasColumn($pdo, 'wenzel_contacts', 'department_id')) {
            $select .= ', wcd.name AS linked_contact_department';
            $join .= ' LEFT JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id LEFT JOIN wenzel_contact_departments wcd ON wcd.id=wc.department_id';
        } else {
            $select .= ', NULL AS linked_contact_department';
            $join .= ' LEFT JOIN wenzel_contacts wc ON wc.id=u.wenzel_contact_id';
        }
    } else {
        $select .= ', NULL AS linked_contact_name, NULL AS linked_contact_first_name, NULL AS linked_contact_last_name, NULL AS linked_contact_role, NULL AS linked_contact_email, NULL AS linked_contact_phone, NULL AS linked_contact_mobile, NULL AS linked_contact_department';
    }
    $stmt = $pdo->prepare($select . ' FROM users u' . $join . ' WHERE u.id=:id LIMIT 1');
    $stmt->execute([':id' => $uid]);
    $profile = $stmt->fetch() ?: $actor;

    $roleNames = [];
    try {
        $roleStmt = $pdo->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid ORDER BY r.name');
        $roleStmt->execute([':uid' => $uid]);
        $roleNames = array_values(array_filter(array_map(static fn($r) => (string)($r['name'] ?? ''), $roleStmt->fetchAll())));
    } catch (Throwable) { $roleNames = []; }

    $m365Connections=[];$m365SelectedConnectionId=(int)($query['m365_connection_id']??0);$m365Result=null;$m365Error='';
    try{$m365Connections=\App\Services\M365ProfileService::connections($pdo,$uid);if($m365Connections){if($m365SelectedConnectionId<1)$m365SelectedConnectionId=(int)$m365Connections[0]['id'];$m365Result=\App\Services\M365ProfileService::read($pdo,$uid,$m365SelectedConnectionId);$m365SelectedConnectionId=(int)($m365Result['connection']['id']??$m365SelectedConnectionId);}}
    catch(Throwable $e){$m365Error=$e->getMessage();}

    return ['data'=>get_defined_vars()];
    }
}
