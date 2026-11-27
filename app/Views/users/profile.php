<?php
use App\Admin\Ui;
use App\Services\UserPreferenceService;
    page_start('Meine Benutzerdaten', 'Benutzerkonto, Microsoft-365-Profil und technische Signaturprüfung.');
    echo '<div class="uk-grid-large" uk-grid>';
    echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card">';
    echo '<h2 class="uk-margin-remove">Benutzerkonto</h2><div class="w-small w-muted uk-margin-small-bottom">Diese Daten werden für Anmeldung, Zuordnung und Systemprotokolle verwendet.</div>';
    echo '<table class="uk-table uk-table-small uk-table-divider uk-table-middle"><tbody>';
    echo '<tr><th>Name</th><td><strong>'.e((string)($profile['name'] ?? '—')).'</strong></td></tr>';
    echo '<tr><th>Benutzername</th><td>'.e((string)($profile['username'] ?? '—')).'</td></tr>';
    echo '<tr><th>E-Mail</th><td>'.e((string)($profile['email'] ?? '—')).'</td></tr>';
    echo '<tr><th>Reply-To</th><td>'.e((string)(($profile['reply_to_email'] ?? '') ?: 'Benutzer-E-Mail')).'</td></tr>';
    echo '<tr><th>Senden als</th><td>'.e((string)(($profile['send_as_email'] ?? '') ?: 'System-Absender')).'</td></tr>';
    echo '<tr><th>Status</th><td>'.status_label((string)($profile['status'] ?? '')).'</td></tr>';
    echo '<tr><th>Rollen</th><td>'.e($roleNames ? implode(', ', $roleNames) : '—').'</td></tr>';
    echo '<tr><th>Geräteprüfung</th><td>'.(\App\Services\UserDeviceAuthenticationPolicy::required($profile) ? 'Pflicht außerhalb des Firmennetzwerks' : 'Für diesen Benutzer deaktiviert').'; keine zusätzliche TOTP-2FA.</td></tr>';
    echo '<tr><th>Letzter Login</th><td>'.e((string)($profile['last_login_at'] ?? '—')).'</td></tr>';
    echo '<tr><th>Angelegt</th><td>'.e((string)($profile['created_at'] ?? '—')).'</td></tr>';
    echo '<tr><th>Zuletzt geändert</th><td>'.e((string)($profile['updated_at'] ?? '—')).'</td></tr>';
    echo '</tbody></table></div></div>';

    echo '<div class="uk-width-1-1" id="user-preferences"><form method="post" class="wc-card">'.csrf_field().'<input type="hidden" name="action" value="save_user_preferences">';
    echo '<div class="wc-card__header"><div><h2 class="wc-card__title">Persönliche Einstellungen</h2><p class="wc-card__subtitle">Legt fest, wie WeConnect für diesen Benutzer startet. Weitere persönliche Anzeige- und Filtereinstellungen werden hier ergänzt.</p></div><div class="wc-actions">'.Ui::button('Einstellungen speichern', '', 'primary', 'check', ['type' => 'submit']).'</div></div>';
    if (isset($query['preferences_saved'])) { echo '<div class="wc-alert wc-alert--success"><strong>Gespeichert.</strong> Die persönlichen Einstellungen werden ab dem nächsten Aufruf des jeweiligen Bereichs verwendet.</div>'; }
    if ($userPreferenceError !== '') { echo '<div class="wc-alert wc-alert--danger"><strong>Speichern fehlgeschlagen.</strong> '.e($userPreferenceError).'</div>'; }
    if ($userPreferenceDefinitions === [] && ($offerDefaultTenants ?? []) === []) {
        echo '<div class="wc-empty">Für die vorhandenen Berechtigungen stehen derzeit keine persönlichen Einstellungen zur Verfügung.</div>';
    } else {
        echo '<div class="wc-accordion-list" data-profile-sections>';
        $preferenceGroups = [];
        foreach ($userPreferenceDefinitions as $preferenceKey => $definition) { $preferenceGroups[(string)$definition['group']][$preferenceKey] = $definition; }
        foreach ($preferenceGroups as $groupLabel => $groupDefinitions) {
            // Nutzerauftrag 26.11.2026: Gruppen als zugeklapptes wc-accordion (alle Mandanten).
            echo '<details class="wc-accordion" data-profile-section="'.e(substr(hash('sha256', (string)$groupLabel), 0, 12)).'"><summary class="wc-accordion__summary"><span class="wc-accordion__icon" aria-hidden="true" uk-icon="settings"></span><span class="wc-accordion__heading"><span class="wc-accordion__title">'.e($groupLabel).'</span></span><span class="wc-accordion__chevron" aria-hidden="true" uk-icon="chevron-down"></span></summary><div class="wc-accordion__body"><div class="wc-stack wc-stack--vertical">';
            foreach ($groupDefinitions as $preferenceKey => $definition) {
                $checked = UserPreferenceService::booleanValue($userPreferenceValues, (string)$preferenceKey);
                echo Ui::checkbox('preferences['.(string)$definition['input_name'].']', (string)$definition['label'], $checked, '1', (string)$definition['description']);
            }
            echo '</div></div></details>';
        }
    }
    require __DIR__ . '/profile-offer-defaults.php';
    if ($userPreferenceDefinitions !== [] || ($offerDefaultTenants ?? []) !== []) {
        $profileSectionsScript = dirname(__DIR__, 3).'/public/assets/admin/profile-sections.js';
        echo '</div><script src="/assets/admin/profile-sections.js?v='.e(is_file($profileSectionsScript) ? substr((string)hash_file('sha256', $profileSectionsScript), 0, 16) : '1').'" defer></script>';
    }
    echo '</form></div>';

    $accountLinks = $accountLinks ?? ['available' => false];
    if (!empty($accountLinks['available'])) { require __DIR__ . '/account-links.php'; }

    echo '<div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card">';
    echo '<h2 class="uk-margin-remove">Verknüpfter Ansprechpartner</h2><div class="w-small w-muted uk-margin-small-bottom">Basis für Verantwortlichkeiten, Signatur und spätere Workflows.</div>';
    if (trim((string)($profile['linked_contact_name'] ?? '')) !== '') {
        $linkedProfileContactName = \App\Services\PersonNameService::admin([
            'first_name' => $profile['linked_contact_first_name'] ?? '',
            'last_name' => $profile['linked_contact_last_name'] ?? '',
            'name' => $profile['linked_contact_name'] ?? '',
        ]);
        echo '<p><strong>'.e($linkedProfileContactName).'</strong></p>';
        echo '<dl class="uk-description-list uk-description-list-divider">';
        echo '<dt>Abteilung</dt><dd>'.e((string)($profile['linked_contact_department'] ?: '—')).'</dd>';
        echo '<dt>Funktion/Rolle</dt><dd>'.e((string)($profile['linked_contact_role'] ?: '—')).'</dd>';
        echo '<dt>E-Mail</dt><dd>'.e((string)($profile['linked_contact_email'] ?: '—')).'</dd>';
        echo '<dt>Telefon</dt><dd>'.e((string)($profile['linked_contact_phone'] ?: '—')).'</dd>';
        echo '<dt>Mobil</dt><dd>'.e((string)($profile['linked_contact_mobile'] ?: '—')).'</dd>';
        echo '</dl>';
    } else {
        echo '<div class="uk-alert-primary" uk-alert>Dieses Benutzerkonto ist noch mit keinem Wenzel-Ansprechpartner verknüpft.</div>';
    }
    echo '</div></div>';

    echo '<div class="uk-width-2-3@m"><div class="uk-card uk-card-default uk-card-body w-card">';
    echo '<div class="uk-flex uk-flex-between uk-flex-top uk-flex-wrap"><div><h2 class="uk-margin-remove">Microsoft-365-Profil</h2><div class="w-small w-muted uk-margin-small-bottom">Live-Abfrage über Microsoft Graph zur technischen Prüfung eines zentralen Signaturtools.</div></div>';
    if(!$m365Connections)echo '<div class="w-actions"><a class="uk-button uk-button-default uk-button-small" href="/system/leads/microsoft/connect?mode=profile&amp;return='.rawurlencode('/system/profile?m365_connected=1').'"><span uk-icon="microsoft"></span> Microsoft-Profil verbinden</a></div>';
    echo '</div>';
    if(isset($query['m365_connected']))echo '<div class="uk-alert-success" uk-alert>Microsoft-Profil wurde verbunden und kann ausgelesen werden.</div>';
    if(isset($query['m365_error']))echo '<div class="uk-alert-danger" uk-alert>'.e((string)$query['m365_error']).'</div>';
    if($m365Connections){echo '<form method="get" action="/system/profile" class="uk-margin-small-bottom"><label>Microsoft-Konto</label><div class="uk-grid-small" uk-grid><div class="uk-width-expand"><select class="uk-select" name="m365_connection_id">';foreach($m365Connections as $connection){$label=trim((string)($connection['display_name']??''))?:((string)($connection['microsoft_email']??'Microsoft-Konto'));$status=(string)($connection['connection_status']??'');echo '<option value="'.(int)$connection['id'].'"'.selected($m365SelectedConnectionId,(int)$connection['id']).'>'.e($label.' · '.$connection['microsoft_email'].' · '.$status).'</option>';}echo '</select></div><div class="uk-width-auto"><button class="uk-button uk-button-default"><span uk-icon="refresh"></span> Profil laden</button></div></div></form>';}
    if($m365Error!==''){$retryUrl=$m365SelectedConnectionId>0?'/system/leads/microsoft/connect?mode=renew&connection_id='.$m365SelectedConnectionId.'&return='.rawurlencode('/system/profile?m365_connected=1'):'/system/leads/microsoft/connect?mode=profile&return='.rawurlencode('/system/profile?m365_connected=1');echo '<div class="uk-alert-warning" uk-alert><strong>Microsoft-Profil konnte nicht geladen werden.</strong><br>'.e($m365Error).'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="'.e($retryUrl).'"><span uk-icon="refresh"></span> Verbindung erneuern</a></div></div>';}
    elseif(!$m365Result){echo '<div class="uk-alert-primary" uk-alert>Noch kein Microsoft-Konto für die Profilprüfung verbunden. Die Verbindung benötigt <code>User.Read</code>. Der Signatur-Writeback läuft über die System-App.</div>';}
    else{
        $graph=is_array($m365Result['profile']??null)?$m365Result['profile']:[];$connection=is_array($m365Result['connection']??null)?$m365Result['connection']:[];$businessPhone=\App\Services\M365ProfileService::text($graph['businessPhones']??[]);$address=\App\Services\M365ProfileService::address($graph);$email=\App\Services\M365ProfileService::text($graph['mail']??'')?:\App\Services\M365ProfileService::text($graph['userPrincipalName']??'');
        echo '<div class="uk-grid-small uk-flex-middle uk-margin-small-bottom" uk-grid><div class="uk-width-auto">';if(!empty($m365Result['photo_available']))echo '<img src="/system/profile/microsoft-photo?connection_id='.(int)$connection['id'].'" alt="Microsoft-Profilfoto" width="96" height="96" style="width:96px;height:96px;object-fit:cover;border-radius:50%;border:1px solid rgba(17,20,41,.12)">';else echo '<div class="uk-flex uk-flex-middle uk-flex-center" style="width:96px;height:96px;border-radius:50%;background:#f4f5f7"><span uk-icon="icon: user; ratio: 2"></span></div>';echo '</div><div class="uk-width-expand"><h3 class="uk-margin-remove">'.e(\App\Services\M365ProfileService::text($graph['displayName']??'')?:'Microsoft-Benutzer').'</h3><div class="w-muted">'.e($email?:'Keine E-Mail geliefert').'</div><div class="w-small uk-margin-small-top"><span class="uk-label uk-label-success">Graph erreichbar</span> <span class="uk-label">User.Read</span> <span class="w-muted">Live geladen: '.e((string)$m365Result['loaded_at']).'</span></div><div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/system/leads/microsoft/connect?mode=renew&amp;connection_id='.(int)$connection['id'].'&amp;return='.rawurlencode('/system/profile?m365_connected=1').'&amp;login_hint='.rawurlencode((string)($connection['microsoft_email']??'')).'"><span uk-icon="refresh"></span> Verbindung erneuern</a></div></div></div>';
        $profileRows=[['Anzeigename','displayName',$graph['displayName']??''],['Vorname','givenName',$graph['givenName']??''],['Nachname','surname',$graph['surname']??''],['Funktion','jobTitle',$graph['jobTitle']??''],['Abteilung','department',$graph['department']??''],['Unternehmen','companyName',$graph['companyName']??''],['E-Mail','mail',$graph['mail']??''],['Benutzerprinzipalname','userPrincipalName',$graph['userPrincipalName']??''],['Telefon geschäftlich','businessPhones',$businessPhone],['Mobiltelefon','mobilePhone',$graph['mobilePhone']??''],['Fax','faxNumber',$graph['faxNumber']??''],['Büro/Standort','officeLocation',$graph['officeLocation']??''],['Adresse','streetAddress/postalCode/city/country',$address],['Sprache','preferredLanguage',$graph['preferredLanguage']??''],['Website','mySite',$graph['mySite']??''],['Mitarbeiter-ID','employeeId',$graph['employeeId']??''],['Mitarbeitertyp','employeeType',$graph['employeeType']??''],['Über mich / Profiltext','aboutMe',$graph['aboutMe']??'']];
        echo '<div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Benutzerdatum</th><th>Graph-Feld</th><th>Gelieferter Wert</th></tr></thead><tbody>';foreach($profileRows as $row){$value=\App\Services\M365ProfileService::text($row[2]);echo '<tr><td><strong>'.e($row[0]).'</strong></td><td><code>'.e($row[1]).'</code></td><td>'.($value!==''?nl2br(e($value)):'<span class="w-muted">nicht gepflegt / nicht geliefert</span>').'</td></tr>';}echo '<tr><td><strong>Profilfoto</strong></td><td><code>/me/photo/$value</code></td><td>'.(!empty($m365Result['photo_available'])?'<span class="uk-label uk-label-success">verfügbar</span>':'<span class="uk-label w-badge-inactive">nicht vorhanden</span>').'</td></tr></tbody></table></div>';
        echo '<details class="uk-margin-small-top"><summary class="w-small">Technische Verbindung anzeigen</summary><dl class="uk-description-list uk-description-list-divider uk-margin-small-top"><dt>Microsoft-Konto</dt><dd>'.e((string)($connection['microsoft_email']??'—')).'</dd><dt>Tenant-ID</dt><dd><code>'.e((string)($connection['tenant_id']??'—')).'</code></dd><dt>Microsoft-Benutzer-ID</dt><dd><code>'.e((string)($connection['microsoft_user_id']??'—')).'</code></dd><dt>Gewährte Scopes</dt><dd><code>'.e((string)($connection['granted_scopes']??'—')).'</code></dd></dl></details>';
    }
    echo '</div></div>';

    echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card"><h2 class="uk-margin-remove">Eignungsprüfung für Signaturen</h2><div class="w-small w-muted uk-margin-small-bottom">Prüft, welche Bestandteile direkt aus Microsoft 365 stammen können und welche zentral im WeConnect-System gepflegt werden müssen.</div>';
    $graph=is_array($m365Result['profile']??null)?$m365Result['profile']:[];$signatureAddress=$graph?\App\Services\M365ProfileService::address($graph):'';$signatureMail=$graph?(\App\Services\M365ProfileService::text($graph['mail']??'')?:\App\Services\M365ProfileService::text($graph['userPrincipalName']??'')):'';
    $checks=[['Name','Microsoft 365','displayName',\App\Services\M365ProfileService::text($graph['displayName']??'')],['Funktion','Microsoft 365','jobTitle',\App\Services\M365ProfileService::text($graph['jobTitle']??'')],['Unternehmen','Microsoft 365','companyName',\App\Services\M365ProfileService::text($graph['companyName']??'')],['Telefon','Microsoft 365','businessPhones',\App\Services\M365ProfileService::text($graph['businessPhones']??[])],['Mobiltelefon','Microsoft 365','mobilePhone',\App\Services\M365ProfileService::text($graph['mobilePhone']??'')],['Fax','Microsoft 365','faxNumber',\App\Services\M365ProfileService::text($graph['faxNumber']??'')],['E-Mail','Microsoft 365','mail / userPrincipalName',$signatureMail],['Website','Microsoft 365','mySite',\App\Services\M365ProfileService::text($graph['mySite']??'')],['Adresse','Microsoft 365','streetAddress / postalCode / city / country',$signatureAddress],['Mitarbeiterfoto','Microsoft 365','profilePhoto',!empty($m365Result['photo_available'])?'verfügbar':''],['Microsoft-Profiltext','Microsoft 365','aboutMe',\App\Services\M365ProfileService::text($graph['aboutMe']??'')],['Individueller Zusatztext','WeConnect','interne Signaturdaten','zentral bzw. je Benutzer zu pflegen'],['Unternehmenslogo','WeConnect','zentrales Asset','zentral zu pflegen'],['Werbebanner/Kampagne','WeConnect','zentrale Kampagnenlogik','zentral zu pflegen']];
    echo '<div class="w-table-wrap"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Signaturbestandteil</th><th>Quelle</th><th>Datenfeld/Logik</th><th>Status</th></tr></thead><tbody>';$availableCount=0;$m365Count=0;foreach($checks as $check){$isM365=$check[1]==='Microsoft 365';if($isM365)$m365Count++;$available=trim((string)$check[3])!=='';if($isM365&&$available)$availableCount++;$status=$isM365?($available?'<span class="uk-label uk-label-success">verfügbar</span><div class="w-small w-muted uk-margin-small-top">'.e((string)$check[3]).'</div>':'<span class="uk-label uk-label-warning">nicht gepflegt</span>'):'<span class="uk-label">im System pflegbar</span><div class="w-small w-muted uk-margin-small-top">'.e((string)$check[3]).'</div>';echo '<tr><td><strong>'.e($check[0]).'</strong></td><td>'.e($check[1]).'</td><td><code>'.e($check[2]).'</code></td><td>'.$status.'</td></tr>';}echo '</tbody></table></div>';
    if($m365Result){$class=$availableCount>=7?'uk-alert-success':'uk-alert-warning';echo '<div class="'.$class.' uk-margin-top" uk-alert><strong>Technisches Ergebnis:</strong> Microsoft Graph ist verwendbar. '.$availableCount.' von '.$m365Count.' geprüften Microsoft-365-Feldern sind aktuell befüllt. Fehlende Werte sind kein technisches Problem, müssen aber im Microsoft-365-/Entra-Benutzerprofil oder über interne Signaturfelder ergänzt werden.</div>';}
    else echo '<div class="uk-alert-primary uk-margin-top" uk-alert><strong>Technisches Ergebnis noch offen:</strong> Zuerst ein Microsoft-Profil verbinden. Danach zeigt diese Matrix unmittelbar, welche Signaturdaten tatsächlich verfügbar sind.</div>';
    echo '<p class="w-small w-muted uk-margin-top">Diese Prüfung liest ausschließlich das Profil des verbundenen Benutzers. Sie ändert keine Microsoft-Daten und speichert die ausgelesenen Profilwerte nicht dauerhaft.</p></div></div>';

    echo '</div>';
    page_end();

