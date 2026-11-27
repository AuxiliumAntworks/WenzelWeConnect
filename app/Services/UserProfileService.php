<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use Throwable;
use App\Core\DatabaseSchema;
use App\Core\Audit;

final class UserProfileService
{
    public const OFFER_DEFAULTS_PERMISSION = 'offers.edit';
    public const OFFER_DEFAULTS_SALES = 'offer_defaults.sales';

    public static function process(PDO $pdo, array $actor, array $permissions, array $query, array $input, array $server, array &$state, ?int $actorId): array
    {

    \App\Services\UserSignatureSchemaService::ensureUserMail($pdo);
    $uid = (int)($actorId ?? 0);
    $userPreferenceDefinitions = array_filter(
        UserPreferenceService::definitions(),
        static fn(array $definition): bool => empty($definition['permission']) || !empty($permissions[(string)$definition['permission']])
    );
    $userPreferenceError = '';
    $offerDefaultTenants = self::offerDefaultTenants($pdo, $uid, $permissions);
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
            if ($offerDefaultTenants !== [] && isset($input['offer_defaults_present'])) {
                $offerDefaultsChange = UserOfferDefaultsService::saveProfile($pdo, $uid, $offerDefaultTenants, is_array($input['offer_defaults'] ?? null) ? $input['offer_defaults'] : []);
                Audit::log('user.offer_defaults.updated', $uid, 'user', (string)$uid, $offerDefaultsChange);
            }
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

    $offerDefaultValues = $offerDefaultTenants !== [] ? UserOfferDefaultsService::loadAll($pdo, $uid) : [];
    $offerDefaultPdfRoles = $offerDefaultTenants !== [] ? UserOfferDefaultsService::pdfRoleLabels($pdo) : [];
    return ['data'=>get_defined_vars()];
    }

    /**
     * Mandanten des Benutzers mit den aktuell zulässigen Vorbelegungsrollen seines verknüpften Ansprechpartners.
     * @return array<int,array{id:int,name:string,allowed:list<string>}>
     */
    private static function offerDefaultTenants(PDO $pdo, int $uid, array $permissions): array
    {
        if ($uid < 1 || empty($permissions[self::OFFER_DEFAULTS_PERMISSION]) || !UserOfferDefaultsService::ready($pdo)) return [];
        try {
            $contact = UserOfferDefaultsService::linkedContactId($pdo, $uid);
            $result = [];
            foreach ((new \App\Tenancy\TenantAccess($pdo))->availableForUser($uid) as $tenant) {
                $result[(int)$tenant['id']] = ['id' => (int)$tenant['id'], 'name' => (string)$tenant['name'],
                    'allowed' => UserOfferDefaultsService::allowedRoles($pdo, $contact, (int)$tenant['id'], !empty($permissions[self::OFFER_DEFAULTS_SALES]))];
            }
            return $result;
        } catch (Throwable $e) {
            error_log('User offer default tenants failed: '.$e->getMessage());
            return [];
        }
    }
}
