<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('Systemstatus','Technische Prüfung, Laufzeitumgebung und letzte Audit-Ereignisse.');
    if (!empty($_GET['pdf_debug_saved'])) {
        echo '<div class="uk-alert-success" uk-alert>PDF-Diagnoseeinstellung gespeichert.</div>';
    }
    echo '<div class="uk-grid-small uk-child-width-1-3@m" uk-grid>';
    foreach ([['PHP', PHP_VERSION, 'code'], ['Datenbank', Env::get('DB_DATABASE',''), 'database'], ['APP_ENV', Env::get('APP_ENV',''), 'settings']] as $box) {
        echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="uk-flex uk-flex-middle"><span class="w-module-icon uk-margin-small-right" uk-icon="icon:'.e($box[2]).'"></span><div><div class="w-kpi-label">'.e($box[0]).'</div><div class="w-card-title">'.e((string)$box[1]).'</div></div></div></div></div>';
    }
    echo '</div>';

    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-large-top"><div class="w-actionbar"><div><h2 class="w-card-title">Build- und OPcache-Prüfung</h2><p class="w-card-subtitle">Zeigt, welche <code>public/index.php</code> live ausgeführt wird und ob die Dashboard-/Cron-Marker im Code enthalten sind.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/system/build-check"><span uk-icon="search"></span> Build prüfen</a></div></div></div>';

    echo '<form method="post" class="uk-card uk-card-default uk-card-body w-card uk-margin-large-top">'.csrf_field().'<input type="hidden" name="action" value="save_pdf_debug">';
    echo '<div class="w-actionbar"><div><div class="uk-flex uk-flex-middle uk-flex-wrap" style="gap:10px"><h2 class="w-card-title uk-margin-remove">PDF-Diagnose</h2><span class="uk-label '.($pdfDebugEnabled ? 'uk-label-warning' : 'uk-label-success').'">'.($pdfDebugEnabled ? 'Aktiv' : 'Deaktiviert').'</span></div><p class="w-card-subtitle">Temporäre Laufzeitdiagnose für die mPDF-Erzeugung. Standardmäßig deaktiviert.</p></div><div class="w-actions"><button class="uk-button w-primary"><span uk-icon="check"></span> Einstellung speichern</button></div></div>';
    echo '<div class="uk-grid-small uk-flex-middle" uk-grid><div class="uk-width-expand@m"><label class="uk-flex uk-flex-middle" style="gap:10px"><input class="uk-checkbox" type="checkbox" name="pdf_debug_logging_enabled" value="1"'.checked($pdfDebugEnabled).'><span><strong>PDF-Diagnoseprotokoll aktivieren</strong><br><span class="w-small w-muted">Schreibt Angebots-ID, Laufzeiten, HTML-/Segmentgrößen und Seitenzahl in das Apache-/PHP-Fehlerprotokoll. Es werden keine Angebotsinhalte protokolliert.</span></span></label></div></div>';
    echo '<div class="uk-alert-warning uk-margin-top uk-margin-remove-bottom" uk-alert><strong>Nur zur Fehlersuche aktivieren.</strong> Nach Abschluss der Diagnose wieder deaktivieren, damit das Serverprotokoll übersichtlich bleibt.</div>';
    echo '</form>';

    echo '<div class="w-actionbar uk-margin-large-top"><div><h2 class="w-card-title">Audit-Ereignisse</h2><p class="w-card-subtitle">'.($auditFilter !== '' ? ('Bis zu 50 Ereignisse, gefiltert auf „'.e($auditFilter).'".') : 'Die letzten 30 protokollierten Systemereignisse.').'</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/system/oauth-login">Microsoft Login</a></div></div>';
    echo '<form method="get" action="/admin/system" class="uk-grid-small uk-flex-bottom uk-margin-small-bottom" uk-grid><div class="uk-width-expand@m"><label>Event-Typ filtern (Anfang des Namens, z. B. "login." oder "device.")</label><input class="uk-input" type="text" name="audit_filter" value="'.e($auditFilter).'"></div><div class="uk-width-auto"><button class="uk-button uk-button-default" type="submit">Filtern</button></div><div class="uk-width-auto"><a class="uk-button uk-button-default" href="/admin/system">Zurücksetzen</a></div></form>';
    echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-small"><thead><tr><th>Zeit</th><th>Event</th><th>User</th><th>Entity</th><th>IP</th></tr></thead><tbody>';
    foreach($logs as $l) echo '<tr><td>'.e($l['created_at']).'</td><td><strong>'.e($l['event_type']).'</strong></td><td>'.e((string)$l['user_id']).'</td><td>'.e(trim(($l['entity_type'] ?? '').' '.($l['entity_id'] ?? '')) ?: '—').'</td><td><code>'.e($l['ip_address']).'</code></td></tr>';
    if (!$logs) echo '<tr><td colspan="5"><div class="w-empty">Noch keine Audit-Ereignisse vorhanden.</div></td></tr>';
    echo '</tbody></table></div>';
    page_end();\n
