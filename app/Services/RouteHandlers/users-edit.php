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

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $username = trim((string)($_POST['username'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $name = \App\Services\PersonNameService::display($firstName, $lastName, trim((string)($_POST['name'] ?? '')));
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

    echo (new \App\Services\UserEditPageService())->render($pdo, get_defined_vars());
    exit;

};
