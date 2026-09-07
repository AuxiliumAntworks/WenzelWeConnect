<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login();
    Auth::requirePermission('users.manage');
    $pdo = Database::pdo();
    $requestMethod = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
    // POST-Daten sind fuer den Speichermodus fuehrend. Eine eventuell noch in
    // der URL vorhandene ID darf eine Neuanlage nicht in eine Bearbeitung
    // verwandeln.
    $id = $requestMethod === 'POST'
        ? (int)($_POST['id'] ?? 0)
        : (int)($_GET['id'] ?? 0);
    $sysadminCount = 0;
    try {
        $sysadminCount = (int)$pdo->query('SELECT COUNT(DISTINCT ur.user_id) FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE LOWER(r.code)="sysadmin"')->fetchColumn();
    } catch (Throwable) {}
    $canManageSysadminRole = current_user_is_sysadmin() || ($sysadminCount === 0 && current_user_is_superadmin());
    $targetWasSysadmin = $id > 0 && Auth::isSysadmin($id);
    if ($targetWasSysadmin && !current_user_is_sysadmin()) {
        http_response_code(403);
        exit('Sysadmin-Konten dürfen ausschließlich von einem Sysadmin verwaltet werden.');
    }
    $formErrors = [];
    $loadWarnings = [];
    $targetIsDeleted = false;
    $targetHasDeletedAt = false;
    if ($id > 0) {
        $deletionSelect = 'status';
        if (db_column_exists('users', 'deleted_at')) { $deletionSelect .= ', deleted_at'; }
        $deletionStmt = $pdo->prepare('SELECT '.$deletionSelect.' FROM users WHERE id=:id LIMIT 1');
        $deletionStmt->execute([':id'=>$id]);
        $deletionState = $deletionStmt->fetch() ?: [];
        $deletionStatus = strtolower(trim((string)($deletionState['status'] ?? '')));
        $targetHasDeletedAt = !empty($deletionState['deleted_at']);
        $targetIsDeleted = $targetHasDeletedAt || in_array($deletionStatus, ['disabled', 'archived', 'deleted'], true);
        if ($targetIsDeleted && !current_user_is_superadmin()) {
            http_response_code(403);
            exit('Gelöschte Benutzer dürfen ausschließlich von Superadmins bearbeitet werden.');
        }
    }

    wenzel_device_pairing_schema_ensure($pdo);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $id > 0 && ($_POST['action'] ?? '') === 'create_device_invite') {
        $link = wenzel_create_device_pairing_invite($pdo, $id, trim((string)($_POST['device_label'] ?? '')));
        $_SESSION['device_pairing_link_' . $id] = $link;
        redirect('/admin/users/edit?id=' . $id . '&device_invite=1');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $id > 0 && ($_POST['action'] ?? '') === 'revoke_device') {
        $deviceId = (int)($_POST['device_id'] ?? 0);
        if ($deviceId > 0) {
            $pdo->prepare('UPDATE user_webauthn_credentials SET revoked_at=NOW(), revoked_by=:by, updated_at=NOW() WHERE id=:did AND user_id=:uid')
                ->execute([':by' => current_user_id(), ':did' => $deviceId, ':uid' => $id]);
            Audit::log('device.revoked', current_user_id(), 'user', (string)$id, ['device_id' => $deviceId]);
        }
        redirect('/admin/users/edit?id=' . $id);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $id > 0 && ($_POST['action'] ?? '') === 'revoke_all_devices') {
        $revokeStmt = $pdo->prepare('SELECT id FROM user_webauthn_credentials WHERE user_id=:uid AND revoked_at IS NULL');
        $revokeStmt->execute([':uid' => $id]);
        $revokedIds = array_map('intval', $revokeStmt->fetchAll(PDO::FETCH_COLUMN));
        if ($revokedIds) {
            $pdo->prepare('UPDATE user_webauthn_credentials SET revoked_at=NOW(), revoked_by=:by, updated_at=NOW() WHERE user_id=:uid AND revoked_at IS NULL')
                ->execute([':by' => current_user_id(), ':uid' => $id]);
            Audit::log('device.revoked_all', current_user_id(), 'user', (string)$id, ['device_ids' => $revokedIds]);
        }
        redirect('/admin/users/edit?id=' . $id . '&devices_revoked=' . count($revokedIds));
    }

    // v1323: Das Benutzerformular darf bei einem historisch abweichenden
    // Produktivschema nicht mit HTTP 500 abbrechen. Optionale Spalten werden
    // best-effort ergänzt und danach frisch aus der DB gelesen.
    \App\Services\UserSignatureSchemaService::ensureUserMail($pdo);
    if (db_table_exists($pdo, 'users') && !db_column_exists('users', 'signature_text')) {
        try { $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name"); }
        catch (Throwable $e) { error_log('User signature schema ensure failed: '.$e->getMessage()); }
    }
    if (db_table_exists($pdo, 'users') && !db_column_exists('users', 'first_name')) {
        try { $pdo->exec("ALTER TABLE users ADD COLUMN first_name VARCHAR(120) NULL AFTER name"); }
        catch (Throwable $e) { error_log('User first_name schema ensure failed: '.$e->getMessage()); }
    }
    if (db_table_exists($pdo, 'users') && !db_column_exists('users', 'last_name')) {
        try { $pdo->exec("ALTER TABLE users ADD COLUMN last_name VARCHAR(120) NULL AFTER first_name"); }
        catch (Throwable $e) { error_log('User last_name schema ensure failed: '.$e->getMessage()); }
    }
    if (db_table_exists($pdo, 'users') && db_column_exists('users', 'first_name') && db_column_exists('users', 'last_name')) {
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
    $contactColumns = db_table_exists($pdo, 'wenzel_contacts') ? $freshColumns($pdo, 'wenzel_contacts') : [];
    $hasContactLink = isset($userColumns['wenzel_contact_id']) && !empty($contactColumns['id']);
    $hasRoles = db_table_exists($pdo, 'roles');
    $hasUserRoles = db_table_exists($pdo, 'user_roles');

    $u = [
        'username'=>'', 'email'=>'', 'reply_to_email'=>'', 'send_as_email'=>'',
        'send_as_name'=>'', 'name'=>'', 'first_name'=>'', 'last_name'=>'', 'signature_text'=>'', 'status'=>'active',
        'two_factor_enabled'=>1, 'device_pairing_required'=>0,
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
                if ($targetIsDeleted && !current_user_is_superadmin()) {
                    http_response_code(403);
                    exit('Gelöschte Benutzer dürfen ausschließlich von Superadmins bearbeitet werden.');
                }
                if (trim((string)($u['first_name'] ?? '')) === '' && trim((string)($u['last_name'] ?? '')) === '' && trim((string)($u['name'] ?? '')) !== '') {
                    $userNameParts = wenzel_person_name_parts((string)$u['name']);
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

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $username = trim((string)($_POST['username'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $name = wenzel_person_display_name($firstName, $lastName, trim((string)($_POST['name'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $status = (string)($_POST['status'] ?? 'active');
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
            'reply_to_email'=>trim((string)($_POST['reply_to_email'] ?? '')),
            'send_as_email'=>trim((string)($_POST['send_as_email'] ?? '')),
            'send_as_name'=>trim((string)($_POST['send_as_name'] ?? '')),
            'signature_text'=>trim((string)($_POST['signature_text'] ?? '')),
            'status'=>$status,
            'two_factor_enabled'=>isset($_POST['two_factor_enabled']) ? 1 : 0,
            'device_pairing_required'=>isset($_POST['device_pairing_required']) ? 1 : 0,
            'wenzel_contact_id'=>($hasContactLink && (int)($_POST['wenzel_contact_id'] ?? 0) > 0) ? (int)$_POST['wenzel_contact_id'] : null,
        ]);
        $userRoles = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['roles'] ?? [])))));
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
        if ($id <= 0 && $password === '') { $formErrors[] = 'Für einen neuen Benutzer ist ein Passwort erforderlich.'; }
        foreach (['reply_to_email'=>'Reply-To-Adresse', 'send_as_email'=>'Senden-als-Adresse'] as $field => $label) {
            $value = trim((string)($u[$field] ?? ''));
            if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) { $formErrors[] = $label.' ist keine gültige E-Mail-Adresse.'; }
        }

        if (!$formErrors) {
            $resetTotp = isset($_POST['reset_totp']);
            $currentSecret = (string)($u['two_factor_secret_encrypted'] ?? '');
            $totpSetup = null;
            if ($resetTotp || $id <= 0 || (!empty($u['two_factor_enabled']) && $currentSecret === '')) {
                $totpSetup = Totp::createSecret($email);
                $secret = Totp::encryptSecret((string)$totpSetup['secret']);
            } else {
                // Auch ein noch nicht migrierter Bestandswert wird beim nächsten
                // Speichern des Benutzers opportunistisch verschlüsselt.
                $secret = $currentSecret !== ''
                    ? Totp::encryptSecret(Totp::decryptSecret($currentSecret))
                    : null;
            }

            try {
                $pdo->beginTransaction();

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
                    $setValue('two_factor_enabled', isset($_POST['two_factor_enabled']) ? 1 : 0);
                    $setValue('device_pairing_required', isset($_POST['device_pairing_required']) ? 1 : 0);
                    $setValue('two_factor_secret_encrypted', $secret);
                    $setValue('reply_to_email', \App\Services\MailAddressService::validOrEmpty((string)$u['reply_to_email']) ?: null);
                    $setValue('send_as_email', \App\Services\MailAddressService::validOrEmpty((string)$u['send_as_email']) ?: null);
                    $setValue('send_as_name', trim((string)$u['send_as_name']) ?: null);
                    $setValue('signature_text', (string)$u['signature_text']);
                    $setValue('wenzel_contact_id', $u['wenzel_contact_id']);
                    if ($password !== '') { $setValue('password_hash', password_hash($password, PASSWORD_DEFAULT)); }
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
                    $addValue('password_hash', password_hash($password, PASSWORD_DEFAULT));
                    $addValue('status', $status);
                    $addValue('two_factor_enabled', isset($_POST['two_factor_enabled']) ? 1 : 0);
                    $addValue('two_factor_secret_encrypted', $secret);
                    $addValue('device_pairing_required', isset($_POST['device_pairing_required']) ? 1 : 0);
                    $addValue('reply_to_email', \App\Services\MailAddressService::validOrEmpty((string)$u['reply_to_email']) ?: null);
                    $addValue('send_as_email', \App\Services\MailAddressService::validOrEmpty((string)$u['send_as_email']) ?: null);
                    $addValue('send_as_name', trim((string)$u['send_as_name']) ?: null);
                    $addValue('signature_text', (string)$u['signature_text']);
                    $addValue('wenzel_contact_id', $u['wenzel_contact_id']);
                    if (isset($userColumns['two_factor_confirmed_at'])) { $insert[] = 'two_factor_confirmed_at'; $values[] = 'NOW()'; }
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

                $pdo->commit();
                $targetHasSysadminRole = $sysadminRoleId > 0 && in_array($sysadminRoleId, $userRoles, true);
                if ($targetHasSysadminRole !== $targetWasSysadmin) {
                    Audit::log(
                        $targetHasSysadminRole ? 'sysadmin.role_assigned' : 'sysadmin.role_removed',
                        current_user_id(),
                        'user',
                        (string)$id,
                        ['bootstrap' => $targetHasSysadminRole && $sysadminCount === 0]
                    );
                }
                Audit::log('user.saved', current_user_id(), 'user', (string)$id);
                if ($resetTotp && $id > 0) {
                    Audit::log('user.2fa_reset', current_user_id(), 'user', (string)$id);
                }
                if ($totpSetup !== null && $id > 0) {
                    $_SESSION['user_totp_setup'] = [
                        'user_id' => $id,
                        'secret' => (string)($totpSetup['secret'] ?? ''),
                        'uri' => (string)($totpSetup['uri'] ?? ''),
                        'reason' => $resetTotp ? 'reset' : 'created',
                        'shown_at' => time(),
                    ];
                    redirect('/admin/users/edit?id='.$id.'&totp_setup=1');
                }
                $remainsDeleted = $targetHasDeletedAt || in_array($status, ['disabled', 'archived', 'deleted'], true);
                redirect('/admin/users?'.($remainsDeleted && current_user_is_superadmin() ? 'status=deleted&' : '').'saved=1');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $reference = 'USER-'.date('Ymd-His').'-'.substr(bin2hex(random_bytes(4)), 0, 8);
                error_log($reference.' user save failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine());
                if ($e instanceof PDOException && (string)$e->getCode() === '23000') {
                    $formErrors[] = 'Benutzername oder E-Mail-Adresse ist bereits vergeben.';
                } else {
                    $formErrors[] = 'Benutzer konnte nicht gespeichert werden. Fehlerreferenz: '.$reference;
                }
            }
        }
    }

    $totpSetupNotice = null;
    if ($id > 0 && isset($_SESSION['user_totp_setup']) && is_array($_SESSION['user_totp_setup']) && (int)($_SESSION['user_totp_setup']['user_id'] ?? 0) === $id) {
        $totpSetupNotice = $_SESSION['user_totp_setup'];
        unset($_SESSION['user_totp_setup']);
    }

    page_start($id > 0 ? 'Benutzer bearbeiten' : 'Benutzer anlegen');
    foreach (array_values(array_unique($formErrors)) as $message) {
        echo '<div class="uk-alert-danger" uk-alert>'.e($message).'</div>';
    }
    foreach (array_values(array_unique($loadWarnings)) as $message) {
        echo '<div class="uk-alert-warning" uk-alert>'.e($message).'</div>';
    }
    if ($targetIsDeleted) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Gelöschter oder deaktivierter Benutzer.</strong> Superadmins können die Stammdaten bearbeiten. Mit dem Status „aktiv“ wird ein nur deaktiviertes Konto wieder aktiviert; ein technisch soft-gelöschtes Konto bleibt gelöscht.</div>';
    }
    if ($id > 0) {
        $totpConfigured = trim((string)($u['two_factor_secret_encrypted'] ?? '')) !== '';
        echo '<div class="uk-alert-primary" uk-alert><strong>2FA eingerichtet:</strong> '.($totpConfigured ? 'ja' : 'nein').'<br><span class="w-small">Bestehende TOTP-Secrets werden aus Sicherheitsgründen nicht angezeigt.</span></div>';
    }
    if ($totpSetupNotice !== null && trim((string)($totpSetupNotice['secret'] ?? '')) !== '') {
        echo '<div class="uk-alert-warning" uk-alert><strong>Neuer TOTP-Secret - nur jetzt sichtbar.</strong><br>Bitte direkt in der Authenticator-App einrichten und danach diese Seite nicht erneut laden.<div class="uk-margin-small-top"><code>'.e((string)$totpSetupNotice['secret']).'</code></div>';
        if (trim((string)($totpSetupNotice['uri'] ?? '')) !== '') {
            echo '<details class="uk-margin-small-top"><summary>Authenticator-URI anzeigen</summary><code style="white-space:normal;word-break:break-all">'.e((string)$totpSetupNotice['uri']).'</code></details>';
        }
        echo '</div>';
    }

    if (trim((string)($u['first_name'] ?? '')) === '' && trim((string)($u['last_name'] ?? '')) === '' && trim((string)($u['name'] ?? '')) !== '') {
        $userNameParts = wenzel_person_name_parts((string)$u['name']);
        $u['first_name'] = $userNameParts['first_name'];
        $u['last_name'] = $userNameParts['last_name'];
    }
    $displayUserName = wenzel_person_display_name((string)($u['first_name'] ?? ''), (string)($u['last_name'] ?? ''), (string)($u['name'] ?? ''));
    // Der produktive Webserver kanonisiert Verzeichnispfade auf einen
    // abschließenden Slash. Ein POST auf /admin/users/edit würde dabei als GET
    // nach /admin/users/edit/ umgeleitet und sämtliche Formulardaten verlieren.
    $userFormAction = '/admin/users/edit/'.($id > 0 ? '?id='.(int)$id : '');
    echo '<form method="post" action="'.e($userFormAction).'" class="w-form-panel" autocomplete="off">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$id.'"><input type="hidden" name="name" value="'.e($displayUserName).'"><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Benutzername</label><input class="uk-input" name="username" value="'.e((string)($u['username'] ?? '')).'" required autocomplete="off" autocapitalize="none" spellcheck="false"></div>';
    echo '<div class="uk-width-1-2@m"><label>E-Mail</label><input class="uk-input" type="email" name="email" value="'.e((string)($u['email'] ?? '')).'" required></div>';
    echo '<div class="uk-width-1-2@m"><label>Vorname</label><input class="uk-input" name="first_name" value="'.e((string)($u['first_name'] ?? '')).'" required></div>';
    echo '<div class="uk-width-1-2@m"><label>Nachname</label><input class="uk-input" name="last_name" value="'.e((string)($u['last_name'] ?? '')).'" required></div>';

    echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="uk-margin-remove-bottom">Mailidentität</h3><p class="w-small w-muted uk-margin-small-top">Antwortadresse und optionaler Microsoft-365-Absender je Benutzer. Senden als andere Mailbox funktioniert nur mit Exchange-Rechten Send As oder Send on behalf.</p><div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Reply-To / Antwortadresse</label><input class="uk-input" type="email" name="reply_to_email" value="'.e((string)($u['reply_to_email'] ?? '')).'" placeholder="leer = Benutzer-E-Mail"><div class="w-small w-muted">Antworten auf Kundenmails gehen an diese Adresse.</div></div>';
    echo '<div class="uk-width-1-2@m"><label>Senden als / im Namen von</label><input class="uk-input" type="email" name="send_as_email" value="'.e((string)($u['send_as_email'] ?? '')).'" placeholder="nur Microsoft 365 mit Berechtigung"><div class="w-small w-muted">Optional. Benötigt Microsoft 365 Mail.Send.Shared plus Send-As/Send-on-behalf-Recht.</div></div>';
    echo '<div class="uk-width-1-2@m"><label>Absendername optional</label><input class="uk-input" name="send_as_name" value="'.e((string)($u['send_as_name'] ?? '')).'" placeholder="leer = Benutzername"></div>';
    echo '</div></div></div>';

    if (isset($userColumns['signature_text'])) {
        echo '<div class="uk-width-1-1"><label>User.Signatur</label><textarea class="uk-textarea" rows="5" name="signature_text">'.e((string)($u['signature_text'] ?? '')).'</textarea><div class="w-small w-muted">Diese Signatur ist die führende Signatur für verknüpfte Ansprechpartner und steht in Mailvorlagen als <code>{user.signature}</code> zur Verfügung.</div></div>';
    }

    if ($hasContactLink) {
        echo '<div class="uk-width-1-2@m"><label>Verknüpfter Ansprechpartner</label><select class="uk-select" name="wenzel_contact_id"><option value="">Nicht verknüpft</option>';
        foreach ($contactOptions as $contact) {
            $label = wenzel_person_admin_name($contact);
            if (trim((string)($contact['role_title'] ?? '')) !== '') { $label .= ' · '.(string)$contact['role_title']; }
            elseif (trim((string)($contact['email'] ?? '')) !== '') { $label .= ' · '.(string)$contact['email']; }
            echo '<option value="'.(int)($contact['id'] ?? 0).'"'.selected((int)($u['wenzel_contact_id'] ?? 0), (int)($contact['id'] ?? 0)).'>'.e($label).'</option>';
        }
        echo '</select><div class="w-small w-muted">Verwendbar für Reply-To, Signatur, Angebotsverantwortung und spätere Automationen.</div></div>';
    } else {
        echo '<div class="uk-width-1-2@m"><div class="uk-alert-warning uk-margin-remove" uk-alert>Die Ansprechpartner-Verknüpfung ist in diesem Datenbankstand nicht verfügbar.</div></div>';
    }

    echo '<div class="uk-width-1-2@m"><label>Passwort '.($id > 0 ? 'neu setzen' : '').'</label><input class="uk-input" type="password" name="password" autocomplete="new-password"'.($id > 0 ? '' : ' required').'></div>';
    echo '<div class="uk-width-1-2@m"><label>Status</label><select class="uk-select" name="status">';
    $userStatusChoices = ['active'=>'aktiv','invited'=>'eingeladen','locked'=>'gesperrt','disabled'=>'gelöscht / deaktiviert'];
    if ($targetIsDeleted && in_array((string)($u['status'] ?? ''), ['archived', 'deleted'], true)) {
        $userStatusChoices[(string)$u['status']] = 'gelöscht / archiviert';
    }
    foreach ($userStatusChoices as $value => $label) {
        echo '<option value="'.e($value).'"'.selected((string)($u['status'] ?? 'active'), $value).'>'.e($label).'</option>';
    }
    echo '</select></div>';

    $totpConfigured = trim((string)($u['two_factor_secret_encrypted'] ?? '')) !== '';
    echo '<div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="two_factor_enabled"'.checked(!empty($u['two_factor_enabled'])).'> 2FA aktiv</label>';
    echo ' &nbsp; <label><input class="uk-checkbox" type="checkbox" name="reset_totp"> 2FA zurücksetzen</label><div class="w-small w-muted uk-margin-small-top">2FA eingerichtet: '.($totpConfigured ? 'ja' : 'nein').'. Beim Zurücksetzen wird ein neuer Secret erzeugt und nur einmalig nach dem Speichern angezeigt.</div>';
    echo '<label class="uk-margin-small-top uk-display-block"><input class="uk-checkbox" type="checkbox" name="device_pairing_required"'.checked(!empty($u['device_pairing_required'])).'> Geräte-Authentifizierung erforderlich (zusätzlich zum Login muss ein registriertes Gerät bestätigt werden)</label>';
    if (!empty($u['device_pairing_required']) && $id > 0) {
        $checkStmt = $pdo->prepare('SELECT 1 FROM user_webauthn_credentials WHERE user_id=:uid AND revoked_at IS NULL LIMIT 1');
        $checkStmt->execute([':uid'=>$id]);
        if (!$checkStmt->fetchColumn()) {
            echo '<div class="w-small" style="color:#d63638">Achtung: Für diesen Benutzer ist noch kein Gerät registriert. Der Login ist erst nach einer Geräte-Registrierung (siehe unten) wieder möglich.</div>';
        }
    }
    echo '</div>';

    echo '<div class="uk-width-1-1"><h3>Rollen</h3>';
    if ($sysadminCount === 0 && current_user_is_superadmin() && !current_user_is_sysadmin()) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Erste Sysadmin-Zuweisung:</strong> Es existiert noch kein Sysadmin. Einmalig darf ein Superadmin diese Rolle vergeben. Danach ist die Rolle ausschließlich durch Sysadmins wartbar.</div>';
    }
    if ($roles) {
        foreach ($roles as $role) {
            $roleId = (int)($role['id'] ?? 0);
            echo '<label class="uk-margin-right"><input class="uk-checkbox" type="checkbox" name="roles[]" value="'.$roleId.'"'.checked(in_array($roleId, $userRoles, true)).'> '.e((string)($role['name'] ?? '')).'</label>';
        }
    } else {
        echo '<div class="w-small w-muted">Keine Rollen verfügbar.</div>';
    }
    echo '</div></div><div class="uk-margin"><button class="uk-button w-primary">Speichern</button> <a class="uk-button uk-button-default" href="/admin/users">Abbrechen</a></div></form>';

    if ($id > 0) {
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h3 class="uk-margin-remove-bottom">Geräte</h3><p class="w-small w-muted uk-margin-small-top">Registrierte Geräte (Passkeys) für die Geräte-Authentifizierung. Neue Geräte können nur über einen hier erzeugten Einladungslink registriert werden, niemals durch den Benutzer selbst.</p>';

        if (isset($_GET['devices_revoked'])) {
            $revokedCount = (int)$_GET['devices_revoked'];
            echo $revokedCount > 0
                ? '<div class="uk-alert-success" uk-alert>'.$revokedCount.' Gerät(e) widerrufen. Laufende Sessions dieses Benutzers, die über eines dieser Geräte freigegeben wurden, werden beim nächsten Klick automatisch beendet.</div>'
                : '<div class="uk-alert-primary" uk-alert>Es gab keine aktiven Geräte zum Widerrufen.</div>';
        }

        if (!empty($_GET['device_invite']) && !empty($_SESSION['device_pairing_link_' . $id])) {
            $pairingLink = (string)$_SESSION['device_pairing_link_' . $id];
            unset($_SESSION['device_pairing_link_' . $id]);
            echo '<div class="uk-alert-success" uk-alert><strong>Registrierungslink erzeugt (24h gültig, einmalig verwendbar):</strong><br><code style="word-break:break-all">'.e($pairingLink).'</code><br><span class="w-small">Diesen Link sicher an den Mitarbeiter übermitteln (z. B. verschlüsselte Nachricht) und <strong>nicht erneut erzeugen</strong>, solange dieser Link noch offen ist – ein neu erzeugter Link entwertet diesen hier sofort. Auf dem Zielgerät öffnen und Face ID/Fingerabdruck/PIN bestätigen.</span></div>';
        }

        $deviceStmt = $pdo->prepare('SELECT * FROM user_webauthn_credentials WHERE user_id=:uid ORDER BY revoked_at IS NULL DESC, created_at DESC');
        $deviceStmt->execute([':uid'=>$id]);
        $devices = $deviceStmt->fetchAll() ?: [];
        $activeDeviceCount = count(array_filter($devices, static fn(array $d): bool => empty($d['revoked_at'])));
        if ($activeDeviceCount > 0) {
            echo '<form method="post" class="uk-margin-small-bottom" onsubmit="return confirm(\'Wirklich ALLE '.$activeDeviceCount.' aktiven Geräte dieses Benutzers widerrufen? Der Zugriff wird für alle diese Geräte sofort gesperrt, inklusive laufender Sessions.\');">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$id.'"><input type="hidden" name="action" value="revoke_all_devices"><button class="uk-button uk-button-danger uk-button-small" type="submit"><span uk-icon="ban"></span> Alle Geräte sofort widerrufen ('.$activeDeviceCount.' aktiv)</button></form>';
        }
        if ($devices) {
            echo '<table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Name</th><th>Typ</th><th>Betriebssystem / Browser</th><th>Anbindung</th><th>Registriert</th><th>Zuletzt genutzt</th><th>Status</th><th></th></tr></thead><tbody>';
            foreach ($devices as $device) {
                $isRevoked = !empty($device['revoked_at']);
                $transports = json_decode((string)($device['transports'] ?? ''), true);
                $transportsLabel = is_array($transports) && $transports ? implode(', ', array_map('strval', $transports)) : '—';
                $attachmentLabel = match ((string)($device['authenticator_attachment'] ?? '')) {
                    'platform' => 'Geräteintern',
                    'cross-platform' => 'Extern (Security Key)',
                    default => '—',
                };
                $details = 'IP bei Registrierung: '.((string)($device['registered_ip'] ?? '') !== '' ? (string)$device['registered_ip'] : '—')."\n";
                $details .= 'AAGUID: '.((string)($device['aaguid'] ?? '') !== '' ? (string)$device['aaguid'] : 'unbekannt')."\n";
                $details .= 'User-Agent: '.((string)($device['user_agent'] ?? '') !== '' ? (string)$device['user_agent'] : '—');
                echo '<tr><td>'.e((string)($device['name'] ?: 'Unbenannt')).'</td><td>'.e((string)($device['device_type'] ?? 'unknown')).'</td><td title="'.e($details).'" style="cursor:help;text-decoration:underline dotted;">'.e(wenzel_user_agent_label((string)($device['user_agent'] ?? ''))).'</td><td>'.e($attachmentLabel).' <span class="w-small w-muted">('.e($transportsLabel).')</span></td><td>'.e((string)($device['created_at'] ?? '—')).'</td><td>'.e((string)($device['last_used_at'] ?? '—')).'</td><td>'.($isRevoked ? '<span class="uk-label w-badge-disabled">widerrufen</span>' : '<span class="uk-label w-badge-active">aktiv</span>').'</td><td>';
                if (!$isRevoked) {
                    echo '<form method="post" class="uk-display-inline" onsubmit="return confirm(\'Dieses Gerät wirklich widerrufen? Der Zugriff von diesem Gerät wird sofort gesperrt.\');">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$id.'"><input type="hidden" name="action" value="revoke_device"><input type="hidden" name="device_id" value="'.(int)$device['id'].'"><button class="uk-button uk-button-danger uk-button-small" type="submit">Widerrufen</button></form>';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table><p class="w-small w-muted uk-margin-small-top">Betriebssystem/Browser-Erkennung basiert auf dem übermittelten User-Agent (kann grundsätzlich gefälscht sein, dient nur als Zusatzinfo). Details zu IP-Adresse, AAGUID und vollständigem User-Agent beim Überfahren mit der Maus.</p>';
        } else {
            echo '<div class="w-empty">Noch kein Gerät registriert.</div>';
        }

        echo '<form method="post" class="uk-margin-top uk-grid-small uk-flex-bottom" uk-grid>'.csrf_field().'<input type="hidden" name="id" value="'.(int)$id.'"><input type="hidden" name="action" value="create_device_invite">';
        echo '<div class="uk-width-expand"><label>Bezeichnung (optional, z. B. "iPhone Werner")</label><input class="uk-input" name="device_label" maxlength="150" onkeydown="if(event.key===\'Enter\'){event.preventDefault();}"></div>';
        echo '<div class="uk-width-auto"><button class="uk-button uk-button-default" type="submit">Einladungslink erzeugen</button></div>';
        echo '</form></div>';
    }

    page_end();
    exit;

};
