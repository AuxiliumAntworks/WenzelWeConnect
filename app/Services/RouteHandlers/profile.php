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
    \App\Services\UserSignatureSchemaService::ensureUserMail(Database::pdo());
    $pdo = Database::pdo();
    $uid = (int)(current_user_id() ?? 0);
    $userPreferenceDefinitions = array_filter(
        UserPreferenceService::definitions(),
        static fn(array $definition): bool => empty($definition['permission']) || Auth::can((string)$definition['permission'])
    );
    $userPreferenceError = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['action'] ?? '') === 'save_user_preferences') {
        try {
            $preferenceInput = is_array($_POST['preferences'] ?? null) ? $_POST['preferences'] : [];
            $beforePreferences = UserPreferenceService::storedValues($pdo, $uid);
            $savedPreferences = UserPreferenceService::saveDefined($pdo, $uid, $preferenceInput, array_keys($userPreferenceDefinitions));
            if (array_key_exists(UserPreferenceService::CUSTOMER_REVENUE_ONLY, $savedPreferences)) {
                if (!isset($_SESSION['admin_filter_memory']) || !is_array($_SESSION['admin_filter_memory'])) { $_SESSION['admin_filter_memory'] = []; }
                $customerFilterMemory = &$_SESSION['admin_filter_memory']['/admin/customers'];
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
            redirect('/admin/profile?preferences_saved=1#user-preferences');
        } catch (Throwable $e) {
            error_log('User preferences save failed: '.$e->getMessage());
            $userPreferenceError = 'Die persönlichen Einstellungen konnten nicht gespeichert werden. Bitte prüfen, ob die aktuelle Datenbankmigration ausgeführt wurde.';
        }
    }
    $userPreferenceValues = UserPreferenceService::storedValues($pdo, $uid);
    if (db_table_exists($pdo, 'users') && !db_column_exists('users', 'signature_text')) { try { $pdo->exec("ALTER TABLE users ADD COLUMN signature_text TEXT NULL AFTER name"); } catch (Throwable) {} }
    $hasContactLink = db_column_exists('users', 'wenzel_contact_id') && db_table_exists($pdo, 'wenzel_contacts');
    $select = 'SELECT u.*';
    $join = '';
    if ($hasContactLink) {
        $select .= ', wc.name AS linked_contact_name';
        $select .= db_column_exists('wenzel_contacts', 'first_name') ? ', wc.first_name AS linked_contact_first_name' : ', NULL AS linked_contact_first_name';
        $select .= db_column_exists('wenzel_contacts', 'last_name') ? ', wc.last_name AS linked_contact_last_name' : ', NULL AS linked_contact_last_name';
        $select .= ', wc.role_title AS linked_contact_role, wc.email AS linked_contact_email, wc.phone AS linked_contact_phone, wc.mobile AS linked_contact_mobile';
        if (db_table_exists($pdo, 'wenzel_contact_departments') && db_column_exists('wenzel_contacts', 'department_id')) {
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
    $profile = $stmt->fetch() ?: Auth::user();

    $roleNames = [];
    try {
        $roleStmt = $pdo->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:uid ORDER BY r.name');
        $roleStmt->execute([':uid' => $uid]);
        $roleNames = array_values(array_filter(array_map(static fn($r) => (string)($r['name'] ?? ''), $roleStmt->fetchAll())));
    } catch (Throwable) { $roleNames = []; }

    $m365Connections=[];$m365SelectedConnectionId=(int)($_GET['m365_connection_id']??0);$m365Result=null;$m365Error='';
    try{$m365Connections=\App\Services\M365ProfileService::connections($pdo,$uid);if($m365Connections){if($m365SelectedConnectionId<1)$m365SelectedConnectionId=(int)$m365Connections[0]['id'];$m365Result=\App\Services\M365ProfileService::read($pdo,$uid,$m365SelectedConnectionId);$m365SelectedConnectionId=(int)($m365Result['connection']['id']??$m365SelectedConnectionId);}}
    catch(Throwable $e){$m365Error=$e->getMessage();}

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
    echo '<tr><th>2FA</th><td>'.(!empty($profile['two_factor_enabled']) ? '<span class="uk-label w-badge-active">aktiv</span>' : '<span class="uk-label w-badge-inactive">aus</span>').'</td></tr>';
    echo '<tr><th>Letzter Login</th><td>'.e((string)($profile['last_login_at'] ?? '—')).'</td></tr>';
    echo '<tr><th>Angelegt</th><td>'.e((string)($profile['created_at'] ?? '—')).'</td></tr>';
    echo '<tr><th>Zuletzt geändert</th><td>'.e((string)($profile['updated_at'] ?? '—')).'</td></tr>';
    echo '</tbody></table></div></div>';

    echo '<div class="uk-width-1-1" id="user-preferences"><form method="post" class="wc-card">'.csrf_field().'<input type="hidden" name="action" value="save_user_preferences">';
    echo '<div class="wc-card__header"><div><h2 class="wc-card__title">Persönliche Einstellungen</h2><p class="wc-card__subtitle">Legt fest, wie WeConnect für diesen Benutzer startet. Weitere persönliche Anzeige- und Filtereinstellungen werden hier ergänzt.</p></div><div class="wc-actions">'.Ui::button('Einstellungen speichern', '', 'primary', 'check', ['type' => 'submit']).'</div></div>';
    if (isset($_GET['preferences_saved'])) { echo '<div class="wc-alert wc-alert--success"><strong>Gespeichert.</strong> Die persönlichen Einstellungen werden ab dem nächsten Aufruf des jeweiligen Bereichs verwendet.</div>'; }
    if ($userPreferenceError !== '') { echo '<div class="wc-alert wc-alert--danger"><strong>Speichern fehlgeschlagen.</strong> '.e($userPreferenceError).'</div>'; }
    if ($userPreferenceDefinitions === []) {
        echo '<div class="wc-empty">Für die vorhandenen Berechtigungen stehen derzeit keine persönlichen Einstellungen zur Verfügung.</div>';
    } else {
        $preferenceGroups = [];
        foreach ($userPreferenceDefinitions as $preferenceKey => $definition) { $preferenceGroups[(string)$definition['group']][$preferenceKey] = $definition; }
        foreach ($preferenceGroups as $groupLabel => $groupDefinitions) {
            echo '<section class="wc-section"><header class="wc-section__header"><span class="wc-section__icon" aria-hidden="true" uk-icon="settings"></span><div class="wc-section__heading"><h3 class="wc-section__title">'.e($groupLabel).'</h3></div></header><div class="wc-section__body"><div class="wc-stack wc-stack--vertical">';
            foreach ($groupDefinitions as $preferenceKey => $definition) {
                $checked = UserPreferenceService::booleanValue($userPreferenceValues, (string)$preferenceKey);
                echo Ui::checkbox('preferences['.(string)$definition['input_name'].']', (string)$definition['label'], $checked, '1', (string)$definition['description']);
            }
            echo '</div></div></section>';
        }
    }
    echo '</form></div>';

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
    if(!$m365Connections)echo '<div class="w-actions"><a class="uk-button uk-button-default uk-button-small" href="/admin/leads/microsoft/connect?mode=profile&amp;return='.rawurlencode('/admin/profile?m365_connected=1').'"><span uk-icon="microsoft"></span> Microsoft-Profil verbinden</a></div>';
    echo '</div>';
    if(isset($_GET['m365_connected']))echo '<div class="uk-alert-success" uk-alert>Microsoft-Profil wurde verbunden und kann ausgelesen werden.</div>';
    if(isset($_GET['m365_error']))echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_GET['m365_error']).'</div>';
    if($m365Connections){echo '<form method="get" action="/admin/profile" class="uk-margin-small-bottom"><label>Microsoft-Konto</label><div class="uk-grid-small" uk-grid><div class="uk-width-expand"><select class="uk-select" name="m365_connection_id">';foreach($m365Connections as $connection){$label=trim((string)($connection['display_name']??''))?:((string)($connection['microsoft_email']??'Microsoft-Konto'));$status=(string)($connection['connection_status']??'');echo '<option value="'.(int)$connection['id'].'"'.selected($m365SelectedConnectionId,(int)$connection['id']).'>'.e($label.' · '.$connection['microsoft_email'].' · '.$status).'</option>';}echo '</select></div><div class="uk-width-auto"><button class="uk-button uk-button-default"><span uk-icon="refresh"></span> Profil laden</button></div></div></form>';}
    if($m365Error!==''){$retryUrl=$m365SelectedConnectionId>0?'/admin/leads/microsoft/connect?mode=renew&connection_id='.$m365SelectedConnectionId.'&return='.rawurlencode('/admin/profile?m365_connected=1'):'/admin/leads/microsoft/connect?mode=profile&return='.rawurlencode('/admin/profile?m365_connected=1');echo '<div class="uk-alert-warning" uk-alert><strong>Microsoft-Profil konnte nicht geladen werden.</strong><br>'.e($m365Error).'<div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="'.e($retryUrl).'"><span uk-icon="refresh"></span> Verbindung erneuern</a></div></div>';}
    elseif(!$m365Result){echo '<div class="uk-alert-primary" uk-alert>Noch kein Microsoft-Konto für die Profilprüfung verbunden. Die Verbindung benötigt <code>User.Read</code>. Der Signatur-Writeback läuft über die System-App.</div>';}
    else{
        $graph=is_array($m365Result['profile']??null)?$m365Result['profile']:[];$connection=is_array($m365Result['connection']??null)?$m365Result['connection']:[];$businessPhone=\App\Services\M365ProfileService::text($graph['businessPhones']??[]);$address=\App\Services\M365ProfileService::address($graph);$email=\App\Services\M365ProfileService::text($graph['mail']??'')?:\App\Services\M365ProfileService::text($graph['userPrincipalName']??'');
        echo '<div class="uk-grid-small uk-flex-middle uk-margin-small-bottom" uk-grid><div class="uk-width-auto">';if(!empty($m365Result['photo_available']))echo '<img src="/admin/profile/microsoft-photo?connection_id='.(int)$connection['id'].'" alt="Microsoft-Profilfoto" width="96" height="96" style="width:96px;height:96px;object-fit:cover;border-radius:50%;border:1px solid rgba(17,20,41,.12)">';else echo '<div class="uk-flex uk-flex-middle uk-flex-center" style="width:96px;height:96px;border-radius:50%;background:#f4f5f7"><span uk-icon="icon: user; ratio: 2"></span></div>';echo '</div><div class="uk-width-expand"><h3 class="uk-margin-remove">'.e(\App\Services\M365ProfileService::text($graph['displayName']??'')?:'Microsoft-Benutzer').'</h3><div class="w-muted">'.e($email?:'Keine E-Mail geliefert').'</div><div class="w-small uk-margin-small-top"><span class="uk-label uk-label-success">Graph erreichbar</span> <span class="uk-label">User.Read</span> <span class="w-muted">Live geladen: '.e((string)$m365Result['loaded_at']).'</span></div><div class="uk-margin-small-top"><a class="uk-button uk-button-default uk-button-small" href="/admin/leads/microsoft/connect?mode=renew&amp;connection_id='.(int)$connection['id'].'&amp;return='.rawurlencode('/admin/profile?m365_connected=1').'&amp;login_hint='.rawurlencode((string)($connection['microsoft_email']??'')).'"><span uk-icon="refresh"></span> Verbindung erneuern</a></div></div></div>';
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
    page_end(); exit;

};
