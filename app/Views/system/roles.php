<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('Benutzerrollen & Berechtigungen', 'Rollen definieren, Rechte bündeln und Benutzern zuweisen. Sysadmin steht über Superadmin und verwaltet technische Systembereiche.'); alert_saved();
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Rollen & Rechte</h2><p class="w-card-subtitle">Zentrale Berechtigungsbasis für Adminbereich, Angebote, Kunden, Einstellungen und Systemfunktionen.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/users"><span uk-icon="users"></span> Benutzer</a><a class="uk-button w-primary" href="/admin/roles/edit"><span uk-icon="plus"></span> Rolle anlegen</a></div></div>';
    echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Rolle</th><th>Code</th><th>Benutzer</th><th>Rechte</th><th>Typ</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach($roles as $r){
        $system=!empty($r['is_system']);
        $isProtectedSysadmin = strtolower((string)($r['code'] ?? '')) === 'sysadmin' && !current_user_is_sysadmin();
        echo '<tr><td><strong>'.e($r['name']).'</strong><div class="w-small w-muted">'.e($r['description'] ?: '—').'</div></td><td><code>'.e($r['code']).'</code></td><td><span class="uk-label w-badge-inactive">'.(int)$r['user_count'].'</span></td><td><span class="uk-label w-badge-active">'.(int)$r['permission_count'].'</span></td><td>'.($system?'<span class="uk-label w-badge-disabled">System</span>':'<span class="uk-label w-badge-inactive">frei</span>').'</td><td><div class="w-table-actions">';
        if ($isProtectedSysadmin) {
            echo '<span class="uk-label w-badge-disabled"><span uk-icon="lock"></span> Nur Sysadmin</span>';
        } else {
            echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/roles/edit?id='.(int)$r['id'].'"><span uk-icon="pencil"></span> Bearbeiten</a>';
        }
        if(!$system){ echo '<form method="post" class="uk-display-inline" onsubmit="return confirm(\'Rolle wirklich löschen?\')">'.csrf_field().'<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.(int)$r['id'].'"><button class="uk-button uk-button-danger uk-button-small"><span uk-icon="trash"></span> Löschen</button></form>'; }
        echo '</div></td></tr>';
    }
    if(!$roles) echo '<tr><td colspan="6"><div class="w-empty">Noch keine Rollen vorhanden.</div></td></tr>';
    echo '</tbody></table></div>';
    echo '<div class="uk-alert-primary uk-margin-top" uk-alert><strong>Hinweis:</strong> Neue Funktionsbereiche sollen künftig nur noch über Berechtigungen geprüft werden. Dadurch kann die Oberfläche später je Rolle gezielt reduziert werden.</div>';
    page_end();\n
