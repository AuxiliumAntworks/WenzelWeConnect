<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('Hilfesystem', 'Kontextbezogene Hilfe und Hilfe-Center kontrolliert freischalten.', null, 'System & Kontrolle');
    if (isset($_GET['saved'])) echo '<div class="uk-alert-success" uk-alert>Die Sichtbarkeit des Hilfesystems wurde gespeichert.</div>';
    if (isset($_GET['error'])) echo '<div class="uk-alert-danger" uk-alert>Die Einstellung konnte nicht gespeichert werden.</div>';
    echo '<div class="uk-grid-medium" uk-grid><div class="uk-width-2-3@m"><form method="post" class="w-form-panel">'.csrf_field().'<h2 class="w-card-title">Sichtbarkeit</h2><p class="w-card-subtitle">Die Auswahl gilt serverseitig für Hilfe-Button, Hilfe-Center, Kontext-Endpunkt und direkte Artikel-URLs.</p><div class="w-help-mode-options uk-margin-top">';
    $helpModes = [
        HelpService::MODE_OFF => ['Aus', 'Das Hilfesystem ist für alle Benutzer deaktiviert. Die Einstellungsseite bleibt für Sysadmins erreichbar.'],
        HelpService::MODE_SYSADMIN => ['Nur Sysadmin', 'Sysadmins können Inhalte und Zuordnungen prüfen; alle anderen Benutzer sehen keine Hilfe.'],
        HelpService::MODE_ALL => ['Alle angemeldeten Benutzer', 'Die kontextbezogene Hilfe ist produktiv sichtbar. Sysadmin-Artikel bleiben geschützt.'],
    ];
    foreach ($helpModes as $value=>$meta) {
        echo '<label class="w-help-mode-option"><input class="uk-radio" type="radio" name="help_visibility_mode" value="'.e($value).'"'.checked($helpMode===$value).'><span><strong>'.e($meta[0]).'</strong><small>'.e($meta[1]).'</small></span></label>';
    }
    echo '</div><div class="uk-margin"><button class="uk-button w-primary" type="submit"><span uk-icon="check"></span> Einstellung speichern</button></div></form></div><div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-card-title">Aktueller Zustand</h3><p><span class="uk-label '.($helpMode===HelpService::MODE_ALL?'w-badge-active':($helpMode===HelpService::MODE_OFF?'w-badge-inactive':'w-badge-locked')).'">'.e($helpModes[$helpMode][0] ?? $helpMode).'</span></p><p class="w-muted">Empfehlung: zunächst im Modus <strong>Nur Sysadmin</strong> prüfen und erst nach fachlicher Freigabe für alle Benutzer aktivieren.</p>'.(HelpService::canView()?'<a class="uk-button uk-button-default uk-width-1-1" href="/admin/help"><span uk-icon="question"></span> Hilfe-Center öffnen</a>':'').'</div></div></div>';
    page_end();\n
