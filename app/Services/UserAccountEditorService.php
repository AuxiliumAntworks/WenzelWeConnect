<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use PDOException;
use Throwable;
use RuntimeException;
use App\Core\DatabaseSchema;
use App\Core\Audit;

final class UserAccountEditorService
{
    public static function process(PDO $pdo, array $query, array $input, array $server, array &$state, ?int $actorId, bool $isSysadmin, bool $isSuperadmin): array
    {

    $requestMethod = (string)($server['REQUEST_METHOD'] ?? 'GET');
    // POST-Daten sind fuer den Speichermodus fuehrend. Eine eventuell noch in
    // der URL vorhandene ID darf eine Neuanlage nicht in eine Bearbeitung
    // verwandeln.
    $id = $requestMethod === 'POST'
        ? (int)($input['id'] ?? 0)
        : (int)($query['id'] ?? 0);
    $sysadminCount = 0;
    try {
        $sysadminCount = (int)$pdo->query('SELECT COUNT(DISTINCT ur.user_id) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE LOWER(r.code)="sysadmin"')->fetchColumn();
    } catch (Throwable) {}
    $canManageSysadminRole = $isSysadmin || ($sysadminCount === 0 && $isSuperadmin);
    $targetWasSysadmin = $id > 0 && UserAccountPolicy::isSysadmin($pdo, $id);
    if ($targetWasSysadmin && !$isSysadmin) {
        return ['status'=>403, 'error'=>'Sysadmin-Konten dürfen ausschließlich von einem Sysadmin verwaltet werden.'];
    }
    $formErrors = [];
    $loadWarnings = [];
    $targetIsDeleted = false;
    $targetHasDeletedAt = false;
    if ($id > 0) {
        $deletionSelect = 'status';
        if (DatabaseSchema::hasColumn($pdo, 'users', 'deleted_at')) { $deletionSelect .= ', deleted_at'; }
        $deletionStmt = $pdo->prepare('SELECT '.$deletionSelect.' FROM users WHERE id=:id LIMIT 1');
        $deletionStmt->execute([':id'=>$id]);
        $deletionState = $deletionStmt->fetch() ?: [];
        $deletionStatus = strtolower(trim((string)($deletionState['status'] ?? '')));
        $targetHasDeletedAt = !empty($deletionState['deleted_at']);
        $targetIsDeleted = $targetHasDeletedAt || in_array($deletionStatus, ['disabled', 'archived', 'deleted'], true);
        if ($targetIsDeleted && !$isSuperadmin) {
            return ['status'=>403, 'error'=>'Gelöschte Benutzer dürfen ausschließlich von Superadmins bearbeitet werden.'];
        }
    }

    \App\Services\DevicePairingSchemaService::ensure($pdo);
    if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST' && $id > 0 && ($input['action'] ?? '') === 'create_device_invite') {
        $link = \App\Services\DevicePairingInviteService::create($actorId, $pdo, $id, trim((string)($input['device_label'] ?? '')), $server);
        $state['device_pairing_link_' . $id] = $link;
        return ['redirect'=>'/system/users/edit?id=' . $id . '&device_invite=1'];
    }
    if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST' && $id > 0 && ($input['action'] ?? '') === 'revoke_device') {
        $deviceId = (int)($input['device_id'] ?? 0);
        if ($deviceId > 0) {
            $pdo->prepare('UPDATE user_webauthn_credentials SET revoked_at=NOW(), revoked_by=:by, updated_at=NOW() WHERE id=:did AND user_id=:uid')
                ->execute([':by' => $actorId, ':did' => $deviceId, ':uid' => $id]);
            Audit::log('device.revoked', $actorId, 'user', (string)$id, ['device_id' => $deviceId]);
        }
        return ['redirect'=>'/system/users/edit?id=' . $id];
    }
    if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST' && $id > 0 && ($input['action'] ?? '') === 'revoke_all_devices') {
        $revokeStmt = $pdo->prepare('SELECT id FROM user_webauthn_credentials WHERE user_id=:uid AND revoked_at IS NULL');
        $revokeStmt->execute([':uid' => $id]);
        $revokedIds = array_map('intval', $revokeStmt->fetchAll(PDO::FETCH_COLUMN));
        if ($revokedIds) {
            $pdo->prepare('UPDATE user_webauthn_credentials SET revoked_at=NOW(), revoked_by=:by, updated_at=NOW() WHERE user_id=:uid AND revoked_at IS NULL')
                ->execute([':by' => $actorId, ':uid' => $id]);
            Audit::log('device.revoked_all', $actorId, 'user', (string)$id, ['device_ids' => $revokedIds]);
        }
        return ['redirect'=>'/system/users/edit?id=' . $id . '&devices_revoked=' . count($revokedIds)];
    }

    // v1323: Das Benutzerformular darf bei einem historisch abweichenden
    // Produktivschema nicht mit HTTP 500 abbrechen. Optionale Spalten werden
    // best-effort ergänzt und danach frisch aus der DB gelesen.
    \App\Services\UserSignatureSchemaService::ensureUserMail($pdo);
    if (DatabaseSchema::tableExists($pdo, 'users') && !DatabaseSchema::hasColumn($pdo, 'users', 'signature_text')) {
        try { $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name"); }
        catch (Throwable $e) { error_log('User signature schema ensure failed: '.$e->getMessage()); }
    }
    if (DatabaseSchema::tableExists($pdo, 'users') && !DatabaseSchema::hasColumn($pdo, 'users', 'first_name')) {
        try { $pdo->exec("ALTER TABLE users ADD COLUMN first_name VARCHAR(120) NULL AFTER name"); }
        catch (Throwable $e) { error_log('User first_name schema ensure failed: '.$e->getMessage()); }
    }
    if (DatabaseSchema::tableExists($pdo, 'users') && !DatabaseSchema::hasColumn($pdo, 'users', 'last_name')) {
        try { $pdo->exec("ALTER TABLE users ADD COLUMN last_name VARCHAR(120) NULL AFTER first_name"); }
        catch (Throwable $e) { error_log('User last_name schema ensure failed: '.$e->getMessage()); }
    }
    if (DatabaseSchema::tableExists($pdo, 'users') && DatabaseSchema::hasColumn($pdo, 'users', 'first_name') && DatabaseSchema::hasColumn($pdo, 'users', 'last_name')) {
        try {
            $pdo->exec("UPDATE users
                SET first_name = CASE
                        WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING(TRIM(name), 1, LENGTH(TRIM(name)) - LENGTH(SUBSTRING_INDEX(TRIM(name), ' ', -1)) - 1))
                        ELSE TRIM(name)
                    END,
                    last_name = CASE
                        WHEN LOCATE(' ', TRIM(name)) > 0 THEN TRIM(SUBSTRING_INDEX(TRIM(name), ' ', -1))
                        ELSE ''
                    END
                WHERE COALESCE(first_name,'')='' AND COALESCE(last_name,'')='' AND TRIM(COALESCE(name,''))<>''");
        } catch (Throwable $e) { error_log('User name split migration failed: '.$e->getMessage()); }
    }

    $freshColumns = static function (PDO $pdo, string $table): array {
        $columns = [];
        $safeTable = str_replace('`', '``', $table);
        try {
            $stmt = $pdo->query('SHOW COLUMNS FROM `'.$safeTable.'`');
            foreach (($stmt ? $stmt->fetchAll() : []) as $row) {
                $name = (string)($row['Field'] ?? '');
                if ($name !== '') { $columns[$name] = true; }
            }
        } catch (Throwable $e) {
            error_log('Schema read failed for '.$table.': '.$e->getMessage());
        }
        return $columns;
    };

    $userColumns = $freshColumns($pdo, 'users');
    $contactColumns = DatabaseSchema::tableExists($pdo, 'wenzel_contacts') ? $freshColumns($pdo, 'wenzel_contacts') : [];
    $hasContactLink = isset($userColumns['wenzel_contact_id']) && !empty($contactColumns['id']);
    $hasRoles = DatabaseSchema::tableExists($pdo, 'roles');
    $hasUserRoles = DatabaseSchema::tableExists($pdo, 'user_roles');

    $u = [
        'username'=>'', 'email'=>'', 'reply_to_email'=>'', 'send_as_email'=>'',
        'send_as_name'=>'', 'name'=>'', 'first_name'=>'', 'last_name'=>'', 'signature_text'=>'', 'status'=>'active',
        'two_factor_enabled'=>0, 'device_pairing_required'=>1,
        'two_factor_secret_encrypted'=>null, 'wenzel_contact_id'=>null,
    ];
    $userRoles = [];
    $roles = [];
    $contactOptions = [];

    if ($hasContactLink) {
        try {
            $select = ['id', 'name'];
            $select[] = isset($contactColumns['first_name']) ? 'first_name' : "NULL AS first_name";
            $select[] = isset($contactColumns['last_name']) ? 'last_name' : "NULL AS last_name";
            $select[] = isset($contactColumns['role_title']) ? 'role_title' : "'' AS role_title";
            $select[] = isset($contactColumns['email']) ? 'email' : "'' AS email";
            $sql = 'SELECT '.implode(', ', $select).' FROM wenzel_contacts';
            if (isset($contactColumns['is_active'])) { $sql .= ' WHERE is_active=1'; }
            $contactOptionOrder = [];
            if (isset($contactColumns['last_name'])) { $contactOptionOrder[] = 'last_name'; }
            if (isset($contactColumns['first_name'])) { $contactOptionOrder[] = 'first_name'; }
            $contactOptionOrder[] = 'name';
            $sql .= ' ORDER BY '.implode(', ', $contactOptionOrder);
            $contactOptions = $pdo->query($sql)->fetchAll() ?: [];
        } catch (Throwable $e) {
            $contactOptions = [];
            $loadWarnings[] = 'Die Ansprechpartner konnten nicht geladen werden.';
            error_log('User edit contact load failed: '.$e->getMessage());
        }
    }

    if ($id > 0) {
        try {
            $stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id LIMIT 1');
            $stmt->execute([':id'=>$id]);
            $loadedUser = $stmt->fetch();
            if ($loadedUser) {
                $u = array_merge($u, $loadedUser);
                $loadedUserStatus = strtolower(trim((string)($loadedUser['status'] ?? '')));
                $targetHasDeletedAt = !empty($loadedUser['deleted_at']);
                $targetIsDeleted = $targetHasDeletedAt
                    || in_array($loadedUserStatus, ['disabled', 'archived', 'deleted'], true);
                if ($targetIsDeleted && !$isSuperadmin) {
                    return ['status'=>403, 'error'=>'Gelöschte Benutzer dürfen ausschließlich von Superadmins bearbeitet werden.'];
                }
                if (trim((string)($u['first_name'] ?? '')) === '' && trim((string)($u['last_name'] ?? '')) === '' && trim((string)($u['name'] ?? '')) !== '') {
                    $userNameParts = \App\Services\PersonNameService::parts((string)$u['name']);
                    $u['first_name'] = $userNameParts['first_name'];
                    $u['last_name'] = $userNameParts['last_name'];
                }
            } else {
                $formErrors[] = 'Der gewählte Benutzer wurde nicht gefunden.';
                $id = 0;
            }
        } catch (Throwable $e) {
            $loadWarnings[] = 'Die Benutzerdaten konnten nicht vollständig geladen werden.';
            error_log('User edit user load failed: '.$e->getMessage());
        }

        if ($id > 0 && $hasUserRoles) {
            try {
                $stmt = $pdo->prepare('SELECT role_id FROM user_roles WHERE user_id=:id');
                $stmt->execute([':id'=>$id]);
                $userRoles = array_map('intval', array_column($stmt->fetchAll() ?: [], 'role_id'));
            } catch (Throwable $e) {
                $loadWarnings[] = 'Die Rollen des Benutzers konnten nicht geladen werden.';
                error_log('User edit role assignment load failed: '.$e->getMessage());
            }
        }
    }

    if ($id > 0 && $hasContactLink && (int)($u['wenzel_contact_id'] ?? 0) > 0) {
        $linkedContactId = (int)$u['wenzel_contact_id'];
        $linkedContactAvailable = false;
        foreach ($contactOptions as $contactOption) {
            if ((int)($contactOption['id'] ?? 0) === $linkedContactId) {
                $linkedContactAvailable = true;
                break;
            }
        }
        if (!$linkedContactAvailable) {
            try {
                $select = ['id', 'name'];
                $select[] = isset($contactColumns['first_name']) ? 'first_name' : "NULL AS first_name";
                $select[] = isset($contactColumns['last_name']) ? 'last_name' : "NULL AS last_name";
                $select[] = isset($contactColumns['role_title']) ? 'role_title' : "'' AS role_title";
                $select[] = isset($contactColumns['email']) ? 'email' : "'' AS email";
                $linkedContactStmt = $pdo->prepare('SELECT '.implode(', ', $select).' FROM wenzel_contacts WHERE id=:id LIMIT 1');
                $linkedContactStmt->execute([':id'=>$linkedContactId]);
                $linkedContactOption = $linkedContactStmt->fetch();
                if ($linkedContactOption) { $contactOptions[] = $linkedContactOption; }
            } catch (Throwable $e) {
                $loadWarnings[] = 'Der bisher verknüpfte Ansprechpartner konnte nicht geladen werden.';
            }
        }
    }

    if ($hasRoles) {
        try { $roles = $pdo->query('SELECT * FROM roles ORDER BY name')->fetchAll() ?: []; }
        catch (Throwable $e) {
            $roles = [];
            $loadWarnings[] = 'Die Benutzerrollen konnten nicht geladen werden.';
            error_log('User edit roles load failed: '.$e->getMessage());
        }
    } else {
        $loadWarnings[] = 'Die Rollentabelle ist nicht vorhanden. Benutzer können ohne Rollenzuordnung gespeichert werden.';
    }
    if (!$canManageSysadminRole) {
        $roles = array_values(array_filter($roles, static fn(array $role): bool => strtolower((string)($role['code'] ?? '')) !== 'sysadmin'));
    }

    $devicePolicyAvailable = isset($userColumns['device_authentication_required']);
    $devicePolicyExpected = (int)UserDeviceAuthenticationPolicy::required($u);
    $devicePolicySubmitted = false;
    $devicePolicyValue = $devicePolicyExpected;

    $originalPolicyAvailable = isset($userColumns['tender_original_documents_required']);
    $originalPolicyExpected = (int)UserTenderOriginalPolicy::required($u);
    $originalPolicySubmitted = false;
    $originalPolicyValue = $originalPolicyExpected;

    $approvalPolicyAvailable=(new ApprovalRequirementService($pdo))->available();
    $microsoftLoginError='';
    if (($server['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $devicePolicySubmitted = array_key_exists('device_authentication_required', $input);
        if ($devicePolicySubmitted) {
            if (!$devicePolicyAvailable) {
                $formErrors[] = 'Die Geräte-Einstellung ist noch nicht eingerichtet. Bitte die Datenbankmigration ausführen.';
            } elseif (!is_string($input['device_authentication_required']) || !in_array($input['device_authentication_required'], ['0', '1'], true)
                || !is_string($input['device_authentication_expected'] ?? null) || !in_array($input['device_authentication_expected'], ['0', '1'], true)) {
                $formErrors[] = 'Bitte die Geräte-Authentifizierung prüfen und das Formular neu öffnen.';
            } else {
                $devicePolicyValue = (int)$input['device_authentication_required'];
                $devicePolicyExpected = (int)$input['device_authentication_expected'];
                $u['device_authentication_required'] = $devicePolicyValue;
            }
        }
        $originalPolicySubmitted = array_key_exists('tender_original_documents_required', $input);
        if ($originalPolicySubmitted) {
            if (!$originalPolicyAvailable) {
                $formErrors[] = 'Die Originaldokumentpflicht ist noch nicht eingerichtet. Bitte die Datenbankmigration ausführen.';
            } elseif (!is_string($input['tender_original_documents_required']) || !in_array($input['tender_original_documents_required'], ['0', '1'], true)
                || !is_string($input['tender_original_documents_expected'] ?? null) || !in_array($input['tender_original_documents_expected'], ['0', '1'], true)) {
                $formErrors[] = 'Bitte die Originaldokumentpflicht prüfen und das Formular neu öffnen.';
            } else {
                $originalPolicyValue = (int)$input['tender_original_documents_required'];
                $originalPolicyExpected = (int)$input['tender_original_documents_expected'];
                $u['tender_original_documents_required'] = $originalPolicyValue;
            }
        }
        $approvalValues=ApprovalRequirementService::input($input);
        $approvalExpected=$approvalValues?ApprovalRequirementService::expected($input):[];
        $username = trim((string)($input['username'] ?? ''));
        $email = trim((string)($input['email'] ?? ''));
        $firstName = trim((string)($input['first_name'] ?? ''));
        $lastName = trim((string)($input['last_name'] ?? ''));
        $name = \App\Services\PersonNameService::display($firstName, $lastName, trim((string)($input['name'] ?? '')));
        $status = (string)($input['status'] ?? 'active');
        $allowedUserStatuses = ['active','invited','locked','disabled'];
        $currentUserStatus = strtolower(trim((string)($u['status'] ?? '')));
        if ($targetIsDeleted && in_array($currentUserStatus, ['archived', 'deleted'], true)) {
            $allowedUserStatuses[] = $currentUserStatus;
        }
        if (!in_array($status, $allowedUserStatuses, true)) {
            $status = in_array($currentUserStatus, $allowedUserStatuses, true) ? $currentUserStatus : 'active';
        }

        $u = array_merge($u, [
            'username'=>$username,
            'email'=>$email,
            'name'=>$name,
            'first_name'=>$firstName,
            'last_name'=>$lastName,
            'reply_to_email'=>trim((string)($input['reply_to_email'] ?? '')),
            'send_as_email'=>trim((string)($input['send_as_email'] ?? '')),
            'send_as_name'=>trim((string)($input['send_as_name'] ?? '')),
            'signature_text'=>trim((string)($input['signature_text'] ?? '')),
            'status'=>$status,
            'two_factor_enabled'=>0,
            'device_pairing_required'=>1,
            'wenzel_contact_id'=>($hasContactLink && (int)($input['wenzel_contact_id'] ?? 0) > 0) ? (int)$input['wenzel_contact_id'] : null,
        ]);
        $userRoles = array_values(array_unique(array_filter(array_map('intval', (array)($input['roles'] ?? [])))));
        $validRoleIds = array_values(array_unique(array_map('intval', array_column($roles, 'id'))));
        $invalidRoleIds = array_values(array_diff($userRoles, $validRoleIds));
        if ($invalidRoleIds) {
            $formErrors[] = 'Mindestens eine gewählte Rolle ist nicht verfügbar oder darf nicht zugewiesen werden.';
        }
        if ($userRoles && (!$hasRoles || !$hasUserRoles)) {
            $formErrors[] = 'Die Rollenzuordnung ist in diesem Datenbankstand nicht verfügbar.';
        }
        $sysadminRoleId = 0;
        foreach ($roles as $availableRole) {
            if (strtolower((string)($availableRole['code'] ?? '')) === 'sysadmin') {
                $sysadminRoleId = (int)($availableRole['id'] ?? 0);
                break;
            }
        }
        if ($targetWasSysadmin && $sysadminCount <= 1 && ($sysadminRoleId <= 0 || !in_array($sysadminRoleId, $userRoles, true))) {
            $formErrors[] = 'Die letzte Sysadmin-Zuweisung kann nicht entfernt werden. Weisen Sie zuerst einem weiteren Benutzer die Sysadmin-Rolle zu.';
        }

        if ($username === '') { $formErrors[] = 'Benutzername ist ein Pflichtfeld.'; }
        if ($firstName === '') { $formErrors[] = 'Vorname ist ein Pflichtfeld.'; }
        if ($lastName === '') { $formErrors[] = 'Nachname ist ein Pflichtfeld.'; }
        if ($name === '') { $formErrors[] = 'Name ist ein Pflichtfeld.'; }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $formErrors[] = 'Bitte eine gültige E-Mail-Adresse eingeben.'; }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $duplicateEmailStmt = $pdo->prepare('SELECT id, name FROM users WHERE LOWER(TRIM(email))=LOWER(TRIM(:email)) AND id<>:id LIMIT 1');
                $duplicateEmailStmt->execute([':email'=>$email, ':id'=>$id]);
                $duplicateUser = $duplicateEmailStmt->fetch(PDO::FETCH_ASSOC);
                if ($duplicateUser) {
                    $duplicateName = trim((string)($duplicateUser['name'] ?? ''));
                    $formErrors[] = 'Die E-Mail-Adresse '.$email.' ist bereits bei einem Benutzer hinterlegt'.($duplicateName!==''?' ('.$duplicateName.')':'').'.';
                }
            } catch (Throwable $duplicateEmailException) {
                error_log('User duplicate email check failed: '.$duplicateEmailException->getMessage());
                $formErrors[] = 'Die E-Mail-Adresse konnte nicht auf bestehende Benutzer geprüft werden.';
            }
        }
        foreach (['reply_to_email'=>'Reply-To-Adresse', 'send_as_email'=>'Senden-als-Adresse'] as $field => $label) {
            $value = trim((string)($u[$field] ?? ''));
            if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) { $formErrors[] = $label.' ist keine gültige E-Mail-Adresse.'; }
        }

        if (!$formErrors) {
            try {
                $microsoftSources=null;
                // Microsoft-Anmeldekonto (09.11.2026): nur gesendet, wenn das Feld für einen Sysadmin angezeigt wurde.
                $microsoftLoginSubmitted=array_key_exists('microsoft_login_account_expected',$input);
                $microsoftLoginValue=null;$microsoftLoginChange=null;
                if($microsoftLoginSubmitted) {
                    if(!is_string($input['microsoft_login_account_expected'])) throw new \DomainException('Ungültiges Microsoft-Anmeldekonto.');
                    $microsoftLoginRaw=$input['microsoft_login_account']??'';
                    // Unverändert gesendeter Wert: nichts prüfen oder schreiben.
                    if(is_string($microsoftLoginRaw) && strtolower(trim($microsoftLoginRaw))===strtolower(trim($input['microsoft_login_account_expected']))) {
                        $microsoftLoginSubmitted=false;
                    } else {
                        $microsoftLoginValue=UserMicrosoftLoginAccount::normalize($pdo,$microsoftLoginRaw);
                    }
                }
                if(array_key_exists('microsoft_assignment_expected',$input)) {
                    if(!is_string($input['microsoft_assignment_expected']) || !is_array($input['microsoft_assignment']??[])) throw new \DomainException('Ungültige Microsoft-Zuordnung.');
                    $microsoftSources=(new UserMicrosoftAssignmentService($pdo))->prepare((int)$actorId,$id,$input['microsoft_assignment_expected'],$input['microsoft_assignment']??[]);
                }
                $pdo->beginTransaction();
                if(array_key_exists('tenant_assignment_expected',$input) || array_key_exists('microsoft_assignment_expected',$input)) {
                    (new \App\Tenancy\UserTenantAssignment($pdo))->authorizeWrite((int)$actorId,$id);
                }
                if ($devicePolicySubmitted) {
                    UserDeviceAuthenticationPolicy::authorizeChange($pdo, (int)$actorId, $id, $devicePolicyExpected);
                }

                if ($originalPolicySubmitted) {
                    UserTenderOriginalPolicy::authorizeChange($pdo, (int)$actorId, $id, $originalPolicyExpected);
                }

                if ($id > 0) {
                    $sets = [];
                    $params = [':id'=>$id];
                    $setValue = static function (string $column, mixed $value) use (&$sets, &$params, $userColumns): void {
                        if (!isset($userColumns[$column])) { return; }
                        $placeholder = ':u_'.$column;
                        $sets[] = '`'.$column.'`='.$placeholder;
                        $params[$placeholder] = $value;
                    };
                    $setValue('username', $username);
                    $setValue('email', $email);
                    $setValue('name', $name);
                    $setValue('first_name', $firstName);
                    $setValue('last_name', $lastName);
                    $setValue('status', $status);
                    $setValue('two_factor_enabled', 0);
                    $setValue('force_two_factor_setup', 0);
                    $setValue('force_password_change', 0);
                    $setValue('device_pairing_required', 1);
                    if ($devicePolicySubmitted) { $setValue('device_authentication_required', $devicePolicyValue); }
                    if ($originalPolicySubmitted) { $setValue('tender_original_documents_required', $originalPolicyValue); }
                    $setValue('reply_to_email', \App\Services\MailAddressService::validOrEmpty((string)$u['reply_to_email']) ?: null);
                    $setValue('send_as_email', \App\Services\MailAddressService::validOrEmpty((string)$u['send_as_email']) ?: null);
                    $setValue('send_as_name', trim((string)$u['send_as_name']) ?: null);
                    $setValue('signature_text', (string)$u['signature_text']);
                    $setValue('wenzel_contact_id', $u['wenzel_contact_id']);
                    if (isset($userColumns['updated_at'])) { $sets[] = 'updated_at=NOW()'; }
                    if (!$sets) { throw new RuntimeException('Keine beschreibbaren Benutzerspalten gefunden.'); }
                    $pdo->prepare('UPDATE users SET '.implode(', ', $sets).' WHERE id=:id')->execute($params);
                } else {
                    $insert = [];
                    $values = [];
                    $params = [];
                    $addValue = static function (string $column, mixed $value) use (&$insert, &$values, &$params, $userColumns): void {
                        if (!isset($userColumns[$column])) { return; }
                        $placeholder = ':u_'.$column;
                        $insert[] = '`'.$column.'`';
                        $values[] = $placeholder;
                        $params[$placeholder] = $value;
                    };
                    $addValue('username', $username);
                    $addValue('email', $email);
                    $addValue('name', $name);
                    $addValue('first_name', $firstName);
                    $addValue('last_name', $lastName);
                    // Legacy NOT NULL column: no usable or distributed local credential.
                    $addValue('password_hash', password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT));
                    $addValue('force_password_change', 0);
                    $addValue('status', $status);
                    $addValue('two_factor_enabled', 0);
                    $addValue('force_two_factor_setup', 0);
                    $addValue('two_factor_secret_encrypted', null);
                    $addValue('device_pairing_required', 1);
                    if ($devicePolicySubmitted) { $addValue('device_authentication_required', $devicePolicyValue); }
                    if ($originalPolicySubmitted) { $addValue('tender_original_documents_required', $originalPolicyValue); }
                    $addValue('reply_to_email', \App\Services\MailAddressService::validOrEmpty((string)$u['reply_to_email']) ?: null);
                    $addValue('send_as_email', \App\Services\MailAddressService::validOrEmpty((string)$u['send_as_email']) ?: null);
                    $addValue('send_as_name', trim((string)$u['send_as_name']) ?: null);
                    $addValue('signature_text', (string)$u['signature_text']);
                    $addValue('wenzel_contact_id', $u['wenzel_contact_id']);
                    if (isset($userColumns['created_at'])) { $insert[] = 'created_at'; $values[] = 'NOW()'; }
                    if (isset($userColumns['updated_at'])) { $insert[] = 'updated_at'; $values[] = 'NOW()'; }
                    foreach (['username','email','name','password_hash'] as $requiredColumn) {
                        if (!isset($userColumns[$requiredColumn])) { throw new RuntimeException('Pflichtspalte users.'.$requiredColumn.' fehlt.'); }
                    }
                    $pdo->prepare('INSERT INTO users ('.implode(', ', $insert).') VALUES ('.implode(', ', $values).')')->execute($params);
                    // Nicht allein auf LAST_INSERT_ID vertrauen: produktive
                    // Altschemata bzw. Trigger koennen den Rueckgabewert
                    // beeinflussen. Benutzername und E-Mail sind eindeutig und
                    // identifizieren exakt den soeben angelegten Datensatz.
                    $createdUserStmt = $pdo->prepare('SELECT id, username, email FROM users WHERE username=:username AND email=:email LIMIT 1');
                    $createdUserStmt->execute([':username'=>$username, ':email'=>$email]);
                    $createdUser = $createdUserStmt->fetch();
                    if (!$createdUser || (int)($createdUser['id'] ?? 0) <= 0) {
                        throw new RuntimeException('Der neu angelegte Benutzer konnte nicht eindeutig zurückgelesen werden.');
                    }
                    if ((string)($createdUser['username'] ?? '') !== $username || strcasecmp((string)($createdUser['email'] ?? ''), $email) !== 0) {
                        throw new RuntimeException('Die gespeicherten Benutzerstammdaten weichen von der Eingabe ab.');
                    }
                    $id = (int)$createdUser['id'];
                }

                if ($id > 0 && $hasUserRoles) {
                    $pdo->prepare('DELETE FROM user_roles WHERE user_id=:user_id')->execute([':user_id'=>$id]);
                    if ($hasRoles && $userRoles) {
                        $roleInsert = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)');
                        foreach ($userRoles as $roleId) {
                            $roleInsert->execute([':user_id'=>$id, ':role_id'=>$roleId]);
                        }
                    }
                    $savedRoleStmt = $pdo->prepare('SELECT role_id FROM user_roles WHERE user_id=:user_id ORDER BY role_id');
                    $savedRoleStmt->execute([':user_id'=>$id]);
                    $savedRoleIds = array_values(array_unique(array_map('intval', $savedRoleStmt->fetchAll(PDO::FETCH_COLUMN) ?: [])));
                    $expectedRoleIds = $hasRoles ? $userRoles : [];
                    sort($savedRoleIds);
                    sort($expectedRoleIds);
                    if ($savedRoleIds !== $expectedRoleIds) {
                        throw new RuntimeException('Die gewählten Benutzerrollen konnten nicht vollständig gespeichert werden.');
                    }
                }

                if(array_key_exists('tenant_assignment_expected',$input)) {
                    if(!is_string($input['tenant_assignment_expected']))throw new \DomainException('Ungültige Mandantenauswahl.');
                    // Decision 09.11.2026: exactly one tenant and its role. Forms opened before carry allowed_tenants[]:
                    // accepted with exactly one tenant (role unchanged), otherwise reload required.
                    if(array_key_exists('tenant_id',$input)) {
                        $tenant=filter_var($input['tenant_id'],FILTER_VALIDATE_INT);$role=($input['tenant_role_id']??'')===''?0:filter_var($input['tenant_role_id'],FILTER_VALIDATE_INT);
                        if(!is_string($input['tenant_id'])||$input['tenant_id']==='')throw new \DomainException('Bitte einen Mandanten auswählen.');
                        if($tenant===false||$tenant<1)throw new \DomainException('Ungültige Mandantenauswahl.');
                        if($role===false||$role<0)throw new \DomainException('Ungültige Rolle im Mandanten.');
                        $roleExpected=is_string($input['tenant_role_expected']??null)?$input['tenant_role_expected']:null;
                    } else {
                        $allowedRaw=$input['allowed_tenants']??[];
                        if(!is_array($allowedRaw))throw new \DomainException('Ungültige Mandantenauswahl.');
                        $allowed=[];foreach($allowedRaw as $value){$t=filter_var($value,FILTER_VALIDATE_INT);if($t===false||$t<1)throw new \DomainException('Ungültige Mandantenauswahl.');$allowed[]=$t;}
                        $allowed=array_values(array_unique($allowed));
                        if(count($allowed)!==1)throw new \DomainException('Ein Benutzer kann nur einem Mandanten zugeordnet werden. Bitte die Seite neu laden.');
                        $tenant=$allowed[0];$role=null;$roleExpected=null;
                    }
                    (new \App\Tenancy\UserTenantAssignment($pdo))->assign((int)$actorId,$id,$input['tenant_assignment_expected'],$tenant,$role,$roleExpected);
                }
                if($microsoftSources!==null) {
                    (new \App\Tenancy\LeadMicrosoftBindings($pdo))->save((int)$actorId,$id,$input['microsoft_assignment_expected'],$microsoftSources);
                } elseif(array_key_exists('microsoft_assignment_expected',$input)) {
                    $current=(new \App\Tenancy\LeadMicrosoftBindings($pdo))->snapshot($id);
                    if(!hash_equals(\App\Tenancy\UserTenantAssignment::version($current),$input['microsoft_assignment_expected'])) throw new \App\Tenancy\PermissionConflict('Die Microsoft-Zuordnung wurde inzwischen geändert. Bitte neu laden.');
                }
                if($microsoftLoginSubmitted) {
                    // Nach der Mandantenzuordnung: die Eindeutigkeit gilt je Mandant des Benutzers.
                    $microsoftLoginChange=UserMicrosoftLoginAccount::save($pdo,(int)$actorId,$id,$input['microsoft_login_account_expected'],$microsoftLoginValue);
                }
                (new ApprovalRequirementService($pdo))->save((int)$actorId,'user',$id,$approvalValues,$approvalExpected);
                $pdo->commit();
                if($microsoftLoginChange!==null) {
                    Audit::log('user.microsoft_login_account_changed',$actorId,'user',(string)$id,$microsoftLoginChange);
                }
                $targetHasSysadminRole = $sysadminRoleId > 0 && in_array($sysadminRoleId, $userRoles, true);
                if ($targetHasSysadminRole !== $targetWasSysadmin) {
                    Audit::log(
                        $targetHasSysadminRole ? 'sysadmin.role_assigned' : 'sysadmin.role_removed',
                        $actorId,
                        'user',
                        (string)$id,
                        ['bootstrap' => $targetHasSysadminRole && $sysadminCount === 0]
                    );
                }
                Audit::log('user.saved', $actorId, 'user', (string)$id);
                if ($devicePolicySubmitted && $devicePolicyValue !== $devicePolicyExpected) {
                    Audit::log('user.device_authentication_changed', $actorId, 'user', (string)$id,
                        ['before'=>$devicePolicyExpected, 'after'=>$devicePolicyValue]);
                }
                if ($originalPolicySubmitted && $originalPolicyValue !== $originalPolicyExpected) {
                    Audit::log('user.tender_original_documents_changed', $actorId, 'user', (string)$id,
                        ['before'=>$originalPolicyExpected, 'after'=>$originalPolicyValue]);
                }
                if ((int)($input['id'] ?? 0) <= 0) {
                    return ['redirect'=>'/system/users/edit?id='.$id.'&created=1'];
                }
                $remainsDeleted = $targetHasDeletedAt || in_array($status, ['disabled', 'archived', 'deleted'], true);
                return ['redirect'=>'/system/users?'.($remainsDeleted && $isSuperadmin ? 'status=deleted&' : '').'saved=1'];
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $reference = 'USER-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
                error_log($reference.' user save failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
                if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
                    $formErrors[] = 'Benutzername oder E-Mail-Adresse ist bereits vergeben.';
                } elseif($e instanceof \DomainException || $e instanceof \App\Tenancy\PermissionConflict) {
                    $formErrors[]=$e->getMessage();
                    if($e instanceof UserMicrosoftLoginAccountException) { $microsoftLoginError=$e->getMessage(); }
                } else {
                    $formErrors[] = 'Benutzer konnte nicht gespeichert werden. Fehlerreferenz: '.$reference;
                }
            }
        }
    }

    unset($state['user_totp_setup']);

    return ['data'=>get_defined_vars()];
    }
}
