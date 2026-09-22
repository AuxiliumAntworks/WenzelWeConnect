<?php
use App\Auth\Auth;
    page_start($id > 0 ? 'Benutzer bearbeiten' : 'Benutzer anlegen');
    if ($id > 0 && \App\Core\Env::get('APP_ENV')==='local' && \App\Core\Env::get('TENANT_PERMISSION_UI')==='1') {
        echo \App\Admin\Ui::button('Mandantenzuordnung','/system/settings/tenant-memberships?user='.(int)$id,'secondary','users');
        echo \App\Admin\Ui::button('Mandantenrechte verwalten','/system/settings/tenant-rights?user='.(int)$id,'secondary','users');
    }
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
        $userNameParts = \App\Services\PersonNameService::parts((string)$u['name']);
        $u['first_name'] = $userNameParts['first_name'];
        $u['last_name'] = $userNameParts['last_name'];
    }
    $displayUserName = \App\Services\PersonNameService::display((string)($u['first_name'] ?? ''), (string)($u['last_name'] ?? ''), (string)($u['name'] ?? ''));
    // Der produktive Webserver kanonisiert Verzeichnispfade auf einen
    // abschließenden Slash. Ein POST auf /system/users/edit würde dabei als GET
    // nach /system/users/edit/ umgeleitet und sämtliche Formulardaten verlieren.
    $userFormAction = '/system/users/edit/'.($id > 0 ? '?id='.(int)$id : '');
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
        foreach (\App\Services\PersonNameService::sorted($contactOptions) as $contact) {
            $label = \App\Services\PersonNameService::admin($contact);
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
        if (!$hasActiveDevice) {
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
    echo '</div></div><div class="uk-margin"><button class="uk-button w-primary">Speichern</button> <a class="uk-button uk-button-default" href="/system/users">Abbrechen</a></div></form>';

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
                echo '<tr><td>'.e((string)($device['name'] ?: 'Unbenannt')).'</td><td>'.e((string)($device['device_type'] ?? 'unknown')).'</td><td title="'.e($details).'" style="cursor:help;text-decoration:underline dotted;">'.e(\App\Services\UserAgentService::label((string)($device['user_agent'] ?? ''))).'</td><td>'.e($attachmentLabel).' <span class="w-small w-muted">('.e($transportsLabel).')</span></td><td>'.e((string)($device['created_at'] ?? '—')).'</td><td>'.e((string)($device['last_used_at'] ?? '—')).'</td><td>'.($isRevoked ? '<span class="uk-label w-badge-disabled">widerrufen</span>' : '<span class="uk-label w-badge-active">aktiv</span>').'</td><td>';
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

    echo (new \App\Views\ViewRenderer())->render('users/sales-assignment-access', $salesAssignmentUserData);
    echo (new \App\Views\ViewRenderer())->render('users/notification-preferences', $notificationPreferencesData);
    page_end();
