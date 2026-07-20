<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('Ansicht als Funktion', 'Superadmins können das Backend temporär mit den Rechten einer anderen Rolle prüfen.');
    $activeRole = method_exists(Auth::class, 'viewAsRole') ? Auth::viewAsRole() : null;
    if ($activeRole) {
        echo '<div class="uk-alert-warning" uk-alert><strong>Aktive Prüfansicht:</strong> Sie sehen das System aktuell als <strong>'.e((string)$activeRole['name']).'</strong>. Ihre echte Superadmin-Berechtigung bleibt nur für das Umschalten erhalten.</div>';
    }
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Berechtigungen prüfen</h2><p class="w-card-subtitle">Wählen Sie eine Rolle, z. B. Innendienst, Außendienst oder Benutzer. Danach greifen Menüs und Rechteprüfungen wie für diese Funktion.</p></div><div class="w-actions"><form method="post" style="display:inline">'.csrf_field().'<input type="hidden" name="role_id" value="0"><button class="uk-button uk-button-default"><span uk-icon="close"></span> Normale Superadmin-Ansicht</button></form></div></div>';
    echo '<form method="post" class="w-form-panel">'.csrf_field().'<div class="uk-grid-small" uk-grid><div class="uk-width-expand@m"><label>Funktion/Rolle für Prüfansicht</label><select class="uk-select" name="role_id" required><option value="">Bitte auswählen</option>';
    foreach ($roles as $role) {
        $code = (string)($role['code'] ?? '');
        $label = trim((string)($role['name'] ?? '')) ?: $code;
        $suffix = $code !== '' ? ' · '.$code : '';
        echo '<option value="'.(int)$role['id'].'"'.selected((int)($activeRole['id'] ?? 0),(int)$role['id']).'>'.e($label.$suffix).'</option>';
    }
    echo '</select><div class="w-small w-muted">Die Auswahl wirkt nur auf Ihre aktuelle Session und ändert keine Benutzerrollen.</div></div><div class="uk-width-auto@m uk-flex uk-flex-bottom"><button class="uk-button w-primary"><span uk-icon="eye"></span> Ansicht aktivieren</button></div></div></form>';
    echo '<div class="w-table-wrap uk-margin-top"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Rolle</th><th>Code</th><th>Rechte</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach ($roles as $role) {
        $isActive = $activeRole && (int)$activeRole['id'] === (int)$role['id'];
        $roleDescription = trim(wenzel_lead_content_text($role['description'] ?? ''));
        if ($roleDescription === '') { $roleDescription = '—'; }
        echo '<tr><td><strong>'.e((string)$role['name']).'</strong><div class="w-small w-muted">'.nl2br(e($roleDescription)).'</div></td><td><code>'.e((string)$role['code']).'</code></td><td><span class="uk-label w-badge-active">'.(int)($role['permission_count'] ?? 0).'</span></td><td>'.($isActive?'<span class="uk-label uk-label-warning">aktiv</span>':(!empty($role['is_system'])?'<span class="uk-label w-badge-disabled">System</span>':'<span class="uk-label w-badge-inactive">frei</span>')).'</td><td class="uk-text-right"><form method="post" style="display:inline">'.csrf_field().'<input type="hidden" name="role_id" value="'.(int)$role['id'].'"><button class="uk-button uk-button-default uk-button-small"><span uk-icon="eye"></span> Als diese Funktion anzeigen</button></form></td></tr>';
    }
    if (!$roles) { echo '<tr><td colspan="5"><div class="w-empty">Keine Rollen vorhanden.</div></td></tr>'; }
    echo '</tbody></table></div>';
    echo '<div class="uk-alert-primary uk-margin-top" uk-alert><strong>Wichtig:</strong> Diese Funktion simuliert Berechtigungen. Der echte Benutzer bleibt angemeldet, alle Aktionen werden weiterhin mit dem Superadmin-User protokolliert.</div>';
    page_end();\n
