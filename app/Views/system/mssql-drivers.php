<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('MSSQL-Treiberprüfung', 'Prüft, ob der Server direkte Verbindungen zu Microsoft SQL Server herstellen kann.');
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">MSSQL-Treiberprüfung</h2><p class="w-card-subtitle">Für direkte Imports wird mindestens <code>pdo_sqlsrv</code> oder <code>sqlsrv</code> benötigt.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/system/mssql-contacts"><span uk-icon="database"></span> MSSQL-Kontakte</a><a class="uk-button uk-button-default" href="/admin/system">Systemstatus</a></div></div>';
    echo '<div class="'.($hasAnySqlServerDriver ? 'uk-alert-success' : 'uk-alert-danger').'" uk-alert><strong>'.($hasAnySqlServerDriver ? 'MS-SQL-Treiber vorhanden.' : 'MS-SQL-Treiber fehlt.').'</strong> '.($hasPdoSqlsrv ? 'PDO kann <code>sqlsrv</code> verwenden.' : ($hasSqlsrv ? 'Die <code>sqlsrv</code>-Erweiterung ist vorhanden, <code>pdo_sqlsrv</code> aber nicht.' : 'Bitte <code>pdo_sqlsrv</code> oder <code>sqlsrv</code> auf dem Server installieren.')).'</div>';
    echo '<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-2-3@m"><div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Komponente</th><th>Erweiterung</th><th>Status</th><th>Hinweis</th></tr></thead><tbody>';
    foreach($rows as $row){echo '<tr><td><strong>'.e($row[0]).'</strong></td><td><code>'.e($row[1]).'</code></td><td>'.($row[2]?'<span class="uk-label w-badge-active">vorhanden</span>':'<span class="uk-label w-badge-inactive">fehlt</span>').'</td><td>'.e($row[3]).'</td></tr>';}
    echo '</tbody></table></div></div>';
    echo '<div class="uk-width-1-3@m"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-section-title">PHP-Umgebung</h3><table class="uk-table uk-table-small"><tbody>';
    echo '<tr><th>PHP</th><td><code>'.e(PHP_VERSION).'</code></td></tr>';
    echo '<tr><th>SAPI</th><td><code>'.e(PHP_SAPI).'</code></td></tr>';
    echo '<tr><th>php.ini</th><td><code>'.e((string)(php_ini_loaded_file() ?: 'nicht geladen')).'</code></td></tr>';
    echo '<tr><th>PDO-Treiber</th><td>'.($pdoDrivers?'<code>'.e(implode(', ', $pdoDrivers)).'</code>':'<span class="w-muted">keine</span>').'</td></tr>';
    echo '</tbody></table></div></div>';
    echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-section-title">Aktuelle MSSQL-Kontakte-Konfiguration</h3><div class="uk-grid-small uk-child-width-1-4@m" uk-grid>';
    foreach([
        ['Aktiv', !empty($cfg['enabled']) ? 'ja' : 'nein'],
        ['Modus', (string)($cfg['mode'] ?? 'sqlsrv')],
        ['Host', (string)($cfg['host'] ?? '')],
        ['Port', (string)($cfg['port'] ?? '')],
        ['Datenbank', (string)($cfg['database'] ?? '')],
        ['Tabelle/View', (string)($cfg['table'] ?? '')],
        ['User', (string)($cfg['username'] ?? '')],
        ['Passwort', !empty($cfg['password_set']) ? 'gesetzt' : 'nicht gesetzt'],
    ] as $item){echo '<div><div class="w-soft uk-padding-small"><div class="w-kpi-label">'.e($item[0]).'</div><strong>'.e($item[1] !== '' ? $item[1] : '—').'</strong></div></div>';}
    echo '</div><div class="w-small w-muted uk-margin-top">Passwort und Token werden nicht angezeigt. Bei Modus <code>http</code> ist kein lokaler MS-SQL-PHP-Treiber nötig, weil ein externer Connector die Daten liefert.</div></div></div>';
    echo '<div class="uk-width-1-1"><div class="uk-card uk-card-default uk-card-body w-card"><h3 class="w-section-title">CLI-Prüfung</h3><p class="w-card-subtitle">Auf dem Server kann zusätzlich dieses Script ausgeführt werden:</p><pre><code>php tools/check-mssql-drivers.php</code></pre><p class="w-small w-muted">Mit Testverbindung: <code>MSSQL_TEST_SERVER="server,1433" MSSQL_TEST_DATABASE="db" MSSQL_TEST_USER="user" MSSQL_TEST_PASSWORD="pass" php tools/check-mssql-drivers.php</code></p></div></div>';
    echo '</div>';
    page_end();\n
