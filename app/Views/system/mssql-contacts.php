<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('MSSQL-Datenbank', 'Verbindung, Datenbankstruktur und fachliche Referenzen der externen MSSQL-Datenbank prüfen.');

    $cfg = MssqlContacts::config();
    $mssqlTechnicalActions = current_user_is_sysadmin() ? '<a class="uk-button uk-button-default" href="/admin/system/mssql-drivers"><span uk-icon="cog"></span> Treiber prüfen</a><a class="uk-button uk-button-default" href="/admin/system">Systemstatus</a>' : '';
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">MSSQL-Datenbank</h2><p class="w-card-subtitle">Externe Datenbank lesen, Struktur analysieren und Referenzen für Unternehmen, Ansprechpartner und Umsätze prüfen.</p></div><div class="w-actions">'.$mssqlTechnicalActions.'</div></div>';
    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><h2 class="w-card-title">Verbindungsstatus</h2>';
    echo '<table class="uk-table uk-table-divider uk-table-small"><tbody>';
    echo '<tr><th>Aktiv</th><td>'.($cfg['enabled'] ? '<span class="uk-label w-badge-active">ja</span>' : '<span class="uk-label w-badge-disabled">nein</span>').'</td></tr>';
    echo '<tr><th>Modus</th><td><code>'.e((string)($cfg['mode'] ?? 'sqlsrv')).'</code></td></tr>';
    echo '<tr><th>Host</th><td><code>'.e($cfg['host']).'</code></td></tr>';
    echo '<tr><th>Port</th><td><code>'.e($cfg['port']).'</code></td></tr>';
    echo '<tr><th>Datenbank</th><td><code>'.e($cfg['database']).'</code></td></tr>';
    echo '<tr><th>User</th><td><code>'.e($cfg['username']).'</code></td></tr>';
    echo '<tr><th>Passwort</th><td>'.($cfg['password_set'] ? 'gesetzt' : '<span class="w-muted">nicht gesetzt</span>').'</td></tr>';
    echo '<tr><th>Tabelle/View</th><td><code>'.e($cfg['table']).'</code></td></tr>';
    echo '<tr><th>HTTP-URL</th><td><code>'.e((string)($cfg['http_url'] ?? '')).'</code></td></tr>';
    echo '<tr><th>HTTP-Token</th><td>'.(!empty($cfg['http_token_set']) ? 'gesetzt' : '<span class="w-muted">nicht gesetzt</span>').'</td></tr>';
    echo '</tbody></table>';
    echo '<div class="uk-flex uk-flex-wrap" style="gap:8px"><a class="uk-button w-primary" href="/admin/system/mssql-contacts?test=1"><span uk-icon="bolt"></span> Verbindung testen</a><a class="uk-button uk-button-default" href="/admin/system/mssql-contacts?address_test=1"><span uk-icon="check"></span> Adress-Abgleich testen</a><a class="uk-button uk-button-default" href="/admin/system/mssql-contacts?schema=1"><span uk-icon="database"></span> Datenbank analysieren</a><a class="uk-button uk-button-default" href="/admin/system/mssql-contacts?preview=1"><span uk-icon="list"></span> Kontakte anzeigen</a></div>';
    echo '</div>';

    if (isset($_GET['filled'])) {
        echo '<div class="uk-alert-success" uk-alert><strong>Daten übernommen.</strong> '.e((string)$_GET['filled']).' Vorhandene WeConnect-Werte wurden nicht überschrieben.</div>';
    }
    if (isset($_GET['fill_error'])) {
        echo '<div class="uk-alert-danger" uk-alert><strong>Daten konnten nicht übernommen werden.</strong> '.e((string)$_GET['fill_error']).'</div>';
    }
    if (isset($_GET['bulk_result'])) {
        echo '<div class="uk-alert-success" uk-alert><strong>Sammelaktion abgeschlossen.</strong> '.e((string)$_GET['bulk_result']);
        if (isset($_GET['bulk_error_examples'])) { echo '<div class="w-small uk-margin-small-top"><strong>Beispiele:</strong> '.e((string)$_GET['bulk_error_examples']).'</div>'; }
        echo '</div>';
    }
    if (!empty($_GET['relationship_saved'])) {
        echo '<div class="uk-alert-success" uk-alert><strong>Tochterunternehmen zugeordnet.</strong> '.e((string)($_GET['relationship_child'] ?? 'Das Unternehmen')).' wurde '.e((string)($_GET['relationship_parent'] ?? 'der Muttergesellschaft')).' untergeordnet.'.(!empty($_GET['shippingnet_moved']) ? ' Das Shipping.net-Nummernpaar wurde dem Tochterunternehmen zugeordnet.' : '').'</div>';
    }
    if (!empty($_GET['relationship_error'])) {
        echo '<div class="uk-alert-danger" uk-alert><strong>Unternehmensbeziehung konnte nicht gespeichert werden.</strong> '.e((string)$_GET['relationship_error']).'</div>';
    }

    if (isset($_GET['test'])) {
        $res = MssqlContacts::test();
        echo '<div class="'.($res['ok'] ? 'uk-alert-success' : 'uk-alert-danger').'" uk-alert><h3>'.($res['ok'] ? 'Verbindung erfolgreich' : 'Verbindung fehlgeschlagen').'</h3><p>'.e($res['message']).'</p><p class="w-small w-muted">Dauer: '.(int)$res['duration_ms'].' ms</p></div>';
    }

    if (isset($_GET['address_test'])) {
        $mssqlQueuePdo = Database::pdo();
        MssqlAddressJobService::ensureSchema($mssqlQueuePdo);
        $selectedAddressJob = (int)($_GET['job_id'] ?? 0) > 0 ? MssqlAddressJobService::find($mssqlQueuePdo, (int)$_GET['job_id']) : null;
        $latestAddressComparisonJob = MssqlAddressJobService::latestCompletedComparison($mssqlQueuePdo);
        $addressFilterJob = $selectedAddressJob ?: $latestAddressComparisonJob;
        $addressSearch = trim((string)($_GET['address_q'] ?? ''));
        $addressStatus = trim((string)($_GET['address_status'] ?? 'all'));
        $addressLimit = max(25, min(2500, (int)($_GET['address_limit'] ?? 250)));
        $showUnassigned = !empty($_GET['show_unassigned']);
        if ($addressFilterJob && !empty($addressFilterJob['payload'])) {
            $addressSearch = trim((string)($addressFilterJob['payload']['search'] ?? $addressSearch));
            $addressStatus = trim((string)($addressFilterJob['payload']['status'] ?? $addressStatus));
            $addressLimit = max(25, min(2500, (int)($addressFilterJob['payload']['limit'] ?? $addressLimit)));
            $showUnassigned = !empty($addressFilterJob['payload']['include_unassigned']);
        }
        $addressStatusLabels = [
            'all' => 'Alle Ergebnisse',
            'exact' => 'Adresse identisch',
            'deviation' => 'Adresse abweichend',
            'not_found' => 'Kein Kunde gefunden',
            'missing_uid' => 'UID fehlt',
            'ambiguous' => 'Zuordnung mehrdeutig',
        ];
        if (!isset($addressStatusLabels[$addressStatus])) { $addressStatus = 'all'; }

        $mssqlQueueCronKey = trim((string)offer_setting_value('mssql_address_queue_cron_key', ''));
        if ($mssqlQueueCronKey === '') {
            $mssqlQueueCronKey = bin2hex(random_bytes(20));
            wenzel_offer_setting_save('mssql_address_queue_cron_key', $mssqlQueueCronKey, 'text', 'MSSQL-Adressqueue: Cron-Schlüssel', 'Schlüssel für die serialisierte Verarbeitung von MSSQL-Adressjobs.');
        }
        $recentAddressJobs = MssqlAddressJobService::recent($mssqlQueuePdo, 10);
        $pendingAddressJobs = MssqlAddressJobService::pendingCount($mssqlQueuePdo);
        echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-actionbar"><div><h3 class="w-card-title">Adress-Abgleich MSSQL ↔ WeConnect</h3><p class="w-card-subtitle">Tests, Zuordnungen und Auffüllungen werden serialisiert über eine Queue verarbeitet. Sammelaktionen laufen in kleinen Batches.</p></div><div><span class="uk-label '.($pendingAddressJobs > 0 ? 'uk-label-warning' : 'w-badge-active').'">'.($pendingAddressJobs > 0 ? $pendingAddressJobs.' offen' : 'Queue frei').'</span></div></div>';
        if (!empty($_GET['queued'])) { echo '<div class="uk-alert-primary" uk-alert><strong>Aktion eingereiht.</strong> Die Verarbeitung läuft im Hintergrund; diese Seite aktualisiert den Status automatisch.</div>'; }
        if ($selectedAddressJob) {
            $jobStatus = (string)($selectedAddressJob['status'] ?? 'queued');
            $jobClass = $jobStatus === 'completed' ? 'uk-alert-success' : ($jobStatus === 'failed' ? 'uk-alert-danger' : 'uk-alert-primary');
            echo '<div class="'.$jobClass.'" uk-alert><strong>Job #'.(int)$selectedAddressJob['id'].' · '.e(MssqlAddressJobService::typeLabel((string)$selectedAddressJob['job_type'])).'</strong><br>'.e((string)($selectedAddressJob['message'] ?? '')).(!empty($selectedAddressJob['error_text']) ? '<div class="w-small uk-margin-small-top">'.e((string)$selectedAddressJob['error_text']).'</div>' : '').'</div>';
        }
        echo '<form method="post" class="uk-margin-bottom">'.csrf_field().'<input type="hidden" name="action" value="queue_address_test"><div class="uk-grid-small uk-flex-bottom" uk-grid>';
        echo '<div class="uk-width-expand@m"><label>Firma oder UID</label><input class="uk-input" name="return_q" value="'.e($addressSearch).'" placeholder="Suche optional einschränken"></div>';
        echo '<div class="uk-width-1-4@m"><label>Ergebnis</label><select class="uk-select" name="return_status">';
        foreach ($addressStatusLabels as $value => $label) { echo '<option value="'.e($value).'"'.($addressStatus === $value ? ' selected' : '').'>'.e($label).'</option>'; }
        echo '</select></div><div class="uk-width-1-6@m"><label>Max. Datensätze</label><select class="uk-select" name="return_limit">';
        foreach ([100,250,500,1000,2500] as $optionLimit) { echo '<option value="'.$optionLimit.'"'.($addressLimit === $optionLimit ? ' selected' : '').'>'.number_format($optionLimit, 0, ',', '.').'</option>'; }
        echo '</select></div><div class="uk-width-1-1"><label><input class="uk-checkbox" type="checkbox" name="return_show_unassigned" value="1"'.($showUnassigned ? ' checked' : '').'> Firmen ohne Zuordnung anzeigen</label></div><div><button class="uk-button w-primary"><span uk-icon="clock"></span> Test einreihen</button></div></div></form>';

        if ($recentAddressJobs) {
            echo '<details class="uk-margin-bottom"><summary><strong>Queue und letzte Jobs</strong> <span class="w-muted">('.count($recentAddressJobs).')</span></summary><div class="uk-overflow-auto uk-margin-small-top"><table class="uk-table uk-table-small uk-table-divider"><thead><tr><th>Job</th><th>Status</th><th>Fortschritt</th><th>Erstellt</th><th>Meldung</th></tr></thead><tbody>';
            foreach ($recentAddressJobs as $queueJob) {
                $queueStatus = (string)($queueJob['status'] ?? 'queued');
                $queueStatusClass = $queueStatus === 'completed' ? 'w-badge-active' : ($queueStatus === 'failed' ? 'w-badge-inactive' : 'uk-label-warning');
                $progressTotal = (int)($queueJob['progress_total'] ?? 0);
                $progressText = $progressTotal > 0 ? (int)$queueJob['progress_current'].' / '.$progressTotal : 'wartet';
                $jobUrl = '/admin/system/mssql-contacts?address_test=1&job_id='.(int)$queueJob['id'];
                echo '<tr><td><a href="'.e($jobUrl).'"><strong>#'.(int)$queueJob['id'].'</strong></a><div class="w-small">'.e(MssqlAddressJobService::typeLabel((string)$queueJob['job_type'])).'</div></td><td><span class="uk-label '.$queueStatusClass.'">'.e($queueStatus).'</span></td><td>'.e($progressText).'</td><td>'.e((string)($queueJob['created_at'] ?? '')).'</td><td>'.e((string)($queueJob['message'] ?? '')).'</td></tr>';
            }
            echo '</tbody></table></div><div class="w-small w-muted">Cron empfohlen alle 1–2 Minuten: <code>/cron/mssql-address-jobs?key='.e($mssqlQueueCronKey).'</code></div></details>';
        }

        $addressNumberErrors = MssqlContacts::recentAddressNumberErrors($mssqlQueuePdo, 100);
        $openAddressNumberErrors = count(array_filter($addressNumberErrors, static fn(array $row): bool => (string)($row['status'] ?? '') === 'open'));
        echo '<details class="uk-margin-bottom"'.($openAddressNumberErrors > 0 ? ' open' : '').'><summary><strong>Fehlerprotokoll Kundennummern</strong> <span class="uk-label '.($openAddressNumberErrors > 0 ? 'uk-label-warning' : 'w-badge-active').'">'.$openAddressNumberErrors.' offen</span></summary>';
        echo '<p class="w-small w-muted">Abweichende Shipping.net- und Translogica-Kundennummern werden beim Adress-Abgleich protokolliert. Nach einer Korrektur setzt der nächste Test den Eintrag automatisch auf gelöst.</p>';
        echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Status</th><th>Quelle</th><th>MSSQL-Kundennummer</th><th>WeConnect-Kundennummer</th><th>Kunde / Adresse</th><th>Zuletzt geprüft</th></tr></thead><tbody>';
        foreach ($addressNumberErrors as $numberError) {
            $isOpenNumberError = (string)($numberError['status'] ?? '') === 'open';
            $addressLabel = trim((string)($numberError['address_label'] ?: $numberError['address_name'] ?: 'Hauptadresse'));
            echo '<tr><td><span class="uk-label '.($isOpenNumberError ? 'uk-label-warning' : 'w-badge-active').'">'.($isOpenNumberError ? 'offen' : 'gelöst').'</span></td>';
            echo '<td>'.e((string)($numberError['source'] === 'shippingnet' ? 'Shipping.net' : 'Translogica')).'</td>';
            echo '<td><code>'.e((string)($numberError['mssql_customer_number'] ?? '')).'</code></td><td><code>'.e((string)($numberError['weconnect_customer_numbers'] ?? '')).'</code></td>';
            echo '<td><a href="/admin/customers/show?id='.(int)($numberError['customer_id'] ?? 0).'"><strong>'.e((string)(($numberError['customer_name'] ?? '') ?: ($numberError['source_customer_name'] ?? 'Kunde'))).'</strong></a><div class="w-small w-muted">'.e($addressLabel).'</div></td>';
            echo '<td>'.e((string)($numberError['last_detected_at'] ?? '')).'</td></tr>';
        }
        if (!$addressNumberErrors) { echo '<tr><td colspan="6"><div class="w-empty">Keine Abweichungen bei SN-/TL-Kundennummern protokolliert.</div></td></tr>'; }
        echo '</tbody></table></div></details>';

        if (Auth::can('customers.edit')) {
            $bulkHidden = csrf_field().'<input type="hidden" name="return_q" value="'.e($addressSearch).'"><input type="hidden" name="return_status" value="'.e($addressStatus).'"><input type="hidden" name="return_limit" value="'.$addressLimit.'">'.($showUnassigned ? '<input type="hidden" name="return_show_unassigned" value="1">' : '');
            echo '<div class="uk-flex uk-flex-wrap uk-margin-bottom" style="gap:8px"><form method="post">'.$bulkHidden.'<input type="hidden" name="action" value="bulk_save_address0_mappings"><button class="uk-button uk-button-default" onclick="return confirm(\'Alle eindeutigen Zuordnungen der aktuell geprüften '.(int)$addressLimit.' MSSQL-Datensätze speichern?\')"><span uk-icon="link"></span> Alle angezeigten Zuordnungen speichern</button></form><form method="post">'.$bulkHidden.'<input type="hidden" name="action" value="bulk_fill_missing_data"><button class="uk-button w-primary" onclick="return confirm(\'Bei allen eindeutig zugeordneten Firmen fehlende Daten ergänzen? Vorhandene Werte werden nicht überschrieben.\')"><span uk-icon="plus"></span> Alle fehlenden Daten auffüllen</button></form></div>';
        }

        $addressComparisonJob = $selectedAddressJob
            && (string)($selectedAddressJob['job_type'] ?? '') === 'compare'
            && (string)($selectedAddressJob['status'] ?? '') === 'completed'
                ? $selectedAddressJob
                : $latestAddressComparisonJob;
        $addressComparison = is_array($addressComparisonJob['result'] ?? null) ? $addressComparisonJob['result'] : [];
        if (!$addressComparison) {
            echo '<div class="uk-alert-primary" uk-alert><strong>Noch kein abgeschlossenes Prüfergebnis.</strong> Einen Test einreihen; die Queue lädt das Ergebnis nach Abschluss automatisch.</div>';
        } else {
        try {
            $addressSummary = $addressComparison['summary'] ?? [];
            echo '<div class="uk-alert-primary" uk-alert><strong>Prüfergebnis Job #'.(int)($addressComparisonJob['id'] ?? 0).'</strong> · Quelle: <code>'.e((string)($addressComparison['source_object'] ?? 'ADDRESS0')).'</code> · '.number_format((int)($addressSummary['scanned'] ?? 0), 0, ',', '.').' Firmenzeilen geprüft. Vollständige Zuordnungen wurden technisch abgeschlossen.'.((int)($addressSummary['automatic_fill_queued'] ?? 0) > 0 ? ' <strong>'.number_format((int)$addressSummary['automatic_fill_queued'], 0, ',', '.').' eindeutige Zuordnung(en) werden automatisch aufgefüllt.</strong>' : '').'</div>';
            echo '<div class="uk-grid-small uk-child-width-1-2 uk-child-width-1-3@m uk-child-width-1-6@l uk-margin-bottom" uk-grid>';
            foreach ([
                ['Geprüft', 'scanned', ''],
                ['Bereits abgeschlossen', 'checked', 'w-badge-active'],
                ['Identisch', 'exact', 'w-badge-active'],
                ['Abweichend', 'deviation', 'uk-label-warning'],
                ['Nicht gefunden', 'not_found', 'w-badge-inactive'],
                ['UID fehlt', 'missing_uid', 'w-badge-inactive'],
                ['Mehrdeutig', 'ambiguous', 'uk-label-warning'],
            ] as [$label, $key, $badge]) {
                echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-small w-muted">'.e($label).'</div><div class="uk-text-large"><strong>'.number_format((int)($addressSummary[$key] ?? 0), 0, ',', '.').'</strong></div></div></div>';
            }
            echo '</div>';

            $statusBadges = [
                'exact' => ['Adresse identisch', 'w-badge-active'],
                'deviation' => ['Abweichung', 'uk-label-warning'],
                'not_found' => ['Nicht gefunden', 'w-badge-inactive'],
                'missing_uid' => ['UID fehlt', 'w-badge-inactive'],
                'ambiguous' => ['Mehrdeutig', 'uk-label-warning'],
            ];
            echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Status</th><th>MSSQL / ADDRESS0</th><th>Externe Nummern</th><th>WeConnect</th><th>Zuordnung</th><th>Auffüllbar in WeConnect</th></tr></thead><tbody>';
            $visibleAddressRows = 0;
            foreach (($addressComparison['rows'] ?? []) as $comparisonRow) {
                if (!$showUnassigned && (int)($comparisonRow['customer_id'] ?? 0) < 1) { continue; }
                $visibleAddressRows++;
                [$statusLabel, $statusClass] = $statusBadges[$comparisonRow['status']] ?? [$comparisonRow['status'], 'w-badge-inactive'];
                echo '<tr><td><span class="uk-label '.e($statusClass).'">'.e($statusLabel).'</span>';
                if (!empty($comparisonRow['differences'])) { echo '<div class="w-small uk-margin-small-top">Abweichend: '.e(implode(', ', $comparisonRow['differences'])).'</div>'; }
                echo '</td><td><strong>'.e((string)$comparisonRow['source_name']).'</strong><div class="w-small"><code>'.e((string)$comparisonRow['source_uid']).'</code></div><div class="w-small w-muted">'.e((string)$comparisonRow['source_address']).'</div></td><td>';
                $externalStatusLabels = [
                    'present' => ['in WeConnect vorhanden', 'w-badge-active'],
                    'missing_in_weconnect' => ['fehlt in WeConnect', 'uk-label-warning'],
                    'different' => ['abweichend', 'uk-label-warning'],
                    'source_missing' => ['in MSSQL nicht vorhanden', 'w-badge-inactive'],
                    'unassigned' => ['keine Zuordnung', 'w-badge-inactive'],
                ];
                foreach (($comparisonRow['external_comparisons'] ?? []) as $externalComparison) {
                    [$externalStatusLabel, $externalStatusClass] = $externalStatusLabels[$externalComparison['status']] ?? [(string)$externalComparison['status'], 'w-badge-inactive'];
                    echo '<div class="w-small uk-margin-small-bottom"><strong>'.e((string)$externalComparison['label']).'</strong><br>';
                    echo ($externalComparison['source_value'] ?? '') !== '' ? '<span>MSSQL: <code>'.e((string)$externalComparison['source_value']).'</code></span> ' : '';
                    echo '<span class="uk-label '.e($externalStatusClass).'">'.e($externalStatusLabel).'</span>';
                    if (!empty($externalComparison['weconnect_values']) && $externalComparison['status'] !== 'present') {
                        echo '<div class="w-muted">WeConnect: <code>'.e(implode(', ', $externalComparison['weconnect_values'])).'</code></div>';
                    }
                    if (!empty($externalComparison['conflicting_customers'])) {
                        foreach ($externalComparison['conflicting_customers'] as $conflictingCustomer) {
                            echo '<div class="uk-text-danger"><strong>Bereits zugeordnet:</strong> <a href="/admin/customers/show?id='.(int)$conflictingCustomer['id'].'">'.e((string)$conflictingCustomer['name']).'</a></div>';
                        }
                    }
                    echo '</div>';
                }
                echo '</td><td>';
                if ((int)($comparisonRow['customer_id'] ?? 0) > 0) {
                    echo '<a href="/admin/customers/show?id='.(int)$comparisonRow['customer_id'].'"><strong>'.e((string)$comparisonRow['customer_name']).'</strong></a>';
                    if (empty($comparisonRow['name_matches'])) { echo '<div class="w-small uk-text-warning">Firmenname abweichend</div>'; }
                    echo '<div class="w-small">'.e((string)$comparisonRow['target_address_label']).'</div><div class="w-small w-muted">'.e((string)$comparisonRow['target_address']).'</div>';
                } elseif ((int)($comparisonRow['candidate_count'] ?? 0) > 1) {
                    echo '<span class="uk-text-warning">'.(int)$comparisonRow['candidate_count'].' mögliche Kunden</span>';
                } else { echo '<span class="w-muted">Keine Zuordnung</span>'; }
                echo '</td><td>'.e((string)$comparisonRow['match_method']);
                if (!empty($comparisonRow['mapping_saved'])) {
                    echo '<div class="uk-margin-small-top"><span class="uk-label w-badge-active">MSSQL-Zuordnung gespeichert</span></div>';
                } elseif ((int)($comparisonRow['customer_id'] ?? 0) > 0) {
                    echo '<form method="post" class="uk-margin-small-top">'.csrf_field().'<input type="hidden" name="action" value="save_address0_mapping"><input type="hidden" name="customer_id" value="'.(int)$comparisonRow['customer_id'].'"><input type="hidden" name="source_company_raw" value="'.e((string)$comparisonRow['source_company_raw']).'"><input type="hidden" name="source_uid_raw" value="'.e((string)$comparisonRow['source_uid_raw']).'"><input type="hidden" name="source_address_hash" value="'.e((string)$comparisonRow['source_address_hash']).'"><input type="hidden" name="source_record_key" value="'.e((string)$comparisonRow['source_record_key']).'"><input type="hidden" name="return_q" value="'.e($addressSearch).'"><input type="hidden" name="return_status" value="'.e($addressStatus).'"><input type="hidden" name="return_limit" value="'.$addressLimit.'">'.($showUnassigned ? '<input type="hidden" name="return_show_unassigned" value="1">' : '').'<button class="uk-button uk-button-small uk-button-default" onclick="return confirm(\'Diese eindeutige MSSQL-Zuordnung dauerhaft in WeConnect speichern?\')"><span uk-icon="link"></span> Zuordnung speichern</button><div class="w-small w-muted uk-margin-small-top">'.e((string)$comparisonRow['source_record_key_type']).'</div></form>';
                }
                echo '</td><td>';
                if (!empty($comparisonRow['blocked_fields'])) {
                    echo '<div class="uk-alert-danger uk-padding-small uk-margin-small-bottom"><strong>Nicht automatisch übernehmbar:</strong><br>'.e(implode(', ', $comparisonRow['blocked_fields'])).' ist bereits einem anderen Kunden zugeordnet.</div>';
                    $relationshipCandidates = [];
                    foreach (($comparisonRow['external_comparisons'] ?? []) as $relationshipComparison) {
                        foreach (($relationshipComparison['conflicting_customers'] ?? []) as $conflictingCustomer) {
                            $candidateId = (int)($conflictingCustomer['id'] ?? 0);
                            if ($candidateId > 0 && $candidateId !== (int)($comparisonRow['customer_id'] ?? 0)) {
                                $relationshipCandidates[$candidateId] = (string)($conflictingCustomer['name'] ?? ('Kunde #'.$candidateId));
                            }
                        }
                    }
                    if (Auth::can('customers.edit') && count($relationshipCandidates) === 1 && (int)($comparisonRow['customer_id'] ?? 0) > 0) {
                        $relationshipParentId = (int)array_key_first($relationshipCandidates);
                        $relationshipParentName = (string)$relationshipCandidates[$relationshipParentId];
                        $currentParentId = (int)($comparisonRow['customer_parent_id'] ?? 0);
                        if ($currentParentId === $relationshipParentId) {
                            echo '<div class="uk-alert-primary uk-padding-small uk-margin-small-bottom"><span uk-icon="git-branch"></span> Bereits als Tochterunternehmen von <strong>'.e($relationshipParentName).'</strong> zugeordnet.</div>';
                        } elseif ($currentParentId === 0) {
                            echo '<form method="post" class="uk-margin-small-bottom">'.csrf_field().'<input type="hidden" name="action" value="create_child_company_relationship"><input type="hidden" name="child_customer_id" value="'.(int)$comparisonRow['customer_id'].'"><input type="hidden" name="parent_customer_id" value="'.$relationshipParentId.'"><input type="hidden" name="child_customer_address_id" value="'.(int)($comparisonRow['customer_address_id'] ?? 0).'"><input type="hidden" name="shippingnet_customer_number" value="'.e((string)($comparisonRow['shippingnet_customer_number'] ?? '')).'"><input type="hidden" name="shippingnet_address_id" value="'.e((string)($comparisonRow['shippingnet_address_id'] ?? '')).'"><input type="hidden" name="return_q" value="'.e($addressSearch).'"><input type="hidden" name="return_status" value="'.e($addressStatus).'"><input type="hidden" name="return_limit" value="'.$addressLimit.'">'.($showUnassigned ? '<input type="hidden" name="return_show_unassigned" value="1">' : '').'<button class="uk-button uk-button-small uk-button-default" onclick="return confirm(\'Tochterunternehmen zuordnen und das angezeigte Shipping.net-Nummernpaar übertragen?\')"><span uk-icon="git-branch"></span> Als Tochterunternehmen zuordnen</button><div class="w-small w-muted uk-margin-small-top">Muttergesellschaft: '.e($relationshipParentName).' · SN-Nummern werden dem Tochterunternehmen zugeordnet.</div></form>';
                        } else {
                            echo '<div class="w-small uk-text-warning uk-margin-small-bottom">Das Unternehmen besitzt bereits eine andere Muttergesellschaft. Die Beziehung bitte in der Kundenakte prüfen.</div>';
                        }
                    }
                }
                if (!empty($comparisonRow['fillable_fields']) && (int)($comparisonRow['customer_id'] ?? 0) > 0) {
                    echo '<div class="uk-flex uk-flex-wrap uk-margin-small-bottom" style="gap:4px">';
                    foreach ($comparisonRow['fillable_fields'] as $fillableField) { echo '<span class="uk-label uk-label-warning">'.e((string)$fillableField).'</span>'; }
                    echo '</div><form method="post">'.csrf_field().'<input type="hidden" name="action" value="fill_missing_address_data"><input type="hidden" name="customer_id" value="'.(int)$comparisonRow['customer_id'].'"><input type="hidden" name="source_company_raw" value="'.e((string)$comparisonRow['source_company_raw']).'"><input type="hidden" name="source_uid_raw" value="'.e((string)$comparisonRow['source_uid_raw']).'"><input type="hidden" name="source_address_hash" value="'.e((string)$comparisonRow['source_address_hash']).'"><input type="hidden" name="source_record_key" value="'.e((string)$comparisonRow['source_record_key']).'"><input type="hidden" name="return_q" value="'.e($addressSearch).'"><input type="hidden" name="return_status" value="'.e($addressStatus).'"><input type="hidden" name="return_limit" value="'.$addressLimit.'">'.($showUnassigned ? '<input type="hidden" name="return_show_unassigned" value="1">' : '').'<button class="uk-button uk-button-small w-primary" onclick="return confirm(\'Nur fehlende WeConnect-Daten aus MSSQL ergänzen? Vorhandene Werte bleiben unverändert.\')"><span uk-icon="plus"></span> Fehlende Daten ergänzen</button></form>';
                } elseif ((int)($comparisonRow['customer_id'] ?? 0) > 0) {
                    echo '<span class="w-muted">Keine leeren Felder</span>';
                } else {
                    echo '<span class="w-muted">Keine eindeutige Zuordnung</span>';
                }
                echo '</td></tr>';
            }
            if ($visibleAddressRows === 0) { echo '<tr><td colspan="6"><div class="w-empty">Für den gewählten Filter wurden keine '.($showUnassigned ? '' : 'zugeordneten ').'Firmen gefunden.</div></td></tr>'; }
            echo '</tbody></table></div>';
        } catch (Throwable $e) {
            echo '<div class="uk-alert-danger" uk-alert><h3>Adress-Abgleich fehlgeschlagen</h3><p>'.e($e->getMessage()).'</p></div>';
        }
        }
        if ($pendingAddressJobs > 0) {
            echo '<form id="mssqlAddressQueueWorker" method="post" action="/admin/system/mssql-contacts/queue-worker" hidden>'.csrf_field().'<input type="hidden" name="watch_job_id" value="'.(int)($selectedAddressJob['id'] ?? 0).'"></form>';
            echo '<script>(function(){var form=document.getElementById("mssqlAddressQueueWorker");if(!form)return;var attempts=0;function work(){attempts++;fetch(form.action,{method:"POST",body:new FormData(form),headers:{"X-Requested-With":"XMLHttpRequest"}}).then(function(r){if(!r.ok)throw new Error("HTTP "+r.status);return r.json();}).then(function(data){var watched=data.watched_job||null;if(watched&&["completed","failed","cancelled"].indexOf(String(watched.status))!==-1){window.location.reload();return;}if(Number(data.pending||0)>0&&attempts<200){window.setTimeout(work,1200);return;}window.location.reload();}).catch(function(){if(attempts<10){window.setTimeout(work,3000);}});}window.setTimeout(work,300);})();</script>';
        }
        echo '</div>';
    }

    if (isset($_GET['schema'])) {
        $schemaSearch = trim((string)($_GET['schema_q'] ?? ''));
        $selectedSchema = trim((string)($_GET['object_schema'] ?? ''));
        $selectedObject = trim((string)($_GET['object'] ?? ''));
        try {
            $overview = MssqlContacts::schemaOverview($schemaSearch);
            $referenceAnalysis = MssqlContacts::referenceAnalysis();
            $databaseMeta = $overview['database'] ?? [];
            $schemaCounts = $overview['counts'] ?? [];

            echo '<div class="uk-alert-success" uk-alert><h3>Datenbankstruktur erfolgreich gelesen</h3><p><strong>'.e((string)($databaseMeta['database_name'] ?? $cfg['database'])).'</strong> auf <code>'.e((string)($databaseMeta['server_name'] ?? $cfg['host'])).'</code>. Alle Abfragen sind rein lesend.</p></div>';
            echo '<div class="uk-grid-small uk-child-width-1-2 uk-child-width-1-4@m uk-margin-bottom" uk-grid>';
            foreach ([
                ['Tabellen', (int)($schemaCounts['table_count'] ?? 0)],
                ['Views', (int)($schemaCounts['view_count'] ?? 0)],
                ['Spalten', (int)($schemaCounts['column_count'] ?? 0)],
                ['Fremdschlüssel', (int)($schemaCounts['foreign_key_count'] ?? 0)],
            ] as $stat) {
                echo '<div><div class="uk-card uk-card-default uk-card-body w-card"><div class="w-small w-muted">'.e($stat[0]).'</div><div class="uk-text-large"><strong>'.number_format($stat[1], 0, ',', '.').'</strong></div></div></div>';
            }
            echo '</div>';

            echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-actionbar"><div><h3 class="w-card-title">Fachliche Referenzanalyse</h3><p class="w-card-subtitle">Prüft die bekannten Quellstrukturen und zeigt den vorgesehenen Bezug zu WeConnect.</p></div></div>';
            echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Bereich</th><th>MSSQL-Quelle</th><th>WeConnect-Ziel</th><th>Abgleichsschlüssel</th><th>Pflichtspalten</th></tr></thead><tbody>';
            foreach ($referenceAnalysis as $analysisRow) {
                $sourceLabel = ($analysisRow['schema_name'] ?? '') !== ''
                    ? (string)$analysisRow['schema_name'].'.'.(string)$analysisRow['object_name']
                    : (string)$analysisRow['expected_object'];
                $detailUrl = '/admin/system/mssql-contacts?schema=1&amp;object_schema='.rawurlencode((string)($analysisRow['schema_name'] ?? '')).'&amp;object='.rawurlencode((string)($analysisRow['object_name'] ?? ''));
                echo '<tr><td><strong>'.e((string)$analysisRow['title']).'</strong><div class="uk-margin-small-top">'.(!empty($analysisRow['complete']) ? '<span class="uk-label w-badge-active">vollständig</span>' : '<span class="uk-label w-badge-inactive">prüfen</span>').'</div></td>';
                echo '<td>'.(($analysisRow['object_name'] ?? '') !== '' ? '<a href="'.$detailUrl.'"><code>'.e($sourceLabel).'</code></a>' : '<code>'.e($sourceLabel).'</code><div class="w-small uk-text-danger">Objekt nicht gefunden</div>').'</td>';
                echo '<td><code>'.e((string)$analysisRow['target']).'</code></td><td>'.e((string)$analysisRow['key']).'</td><td>';
                if (!empty($analysisRow['present_columns'])) { echo '<div class="w-small">'.e(implode(', ', $analysisRow['present_columns'])).'</div>'; }
                if (!empty($analysisRow['missing_columns'])) { echo '<div class="w-small uk-text-danger"><strong>Fehlt:</strong> '.e(implode(', ', $analysisRow['missing_columns'])).'</div>'; }
                echo '</td></tr>';
            }
            echo '</tbody></table></div></div>';

            if ($selectedSchema !== '' && $selectedObject !== '') {
                $structure = MssqlContacts::objectStructure($selectedSchema, $selectedObject);
                $structureMeta = $structure['meta'] ?? [];
                echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-actionbar"><div><h3 class="w-card-title">'.e((string)($structureMeta['schema_name'] ?? $selectedSchema)).'.'.e((string)($structureMeta['object_name'] ?? $selectedObject)).'</h3><p class="w-card-subtitle">'.e((string)($structureMeta['object_type'] ?? '')).' · Spalten und Schlüssel</p></div><div><a class="uk-button uk-button-default" href="/admin/system/mssql-contacts?schema=1">Detail schließen</a></div></div>';
                echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>#</th><th>Spalte</th><th>Datentyp</th><th>NULL</th><th>Schlüssel</th><th>Standard</th></tr></thead><tbody>';
                foreach (($structure['columns'] ?? []) as $column) {
                    $type = (string)($column['data_type'] ?? '');
                    $maxLength = (int)($column['max_length'] ?? 0);
                    if (in_array(strtolower($type), ['varchar','char','varbinary','binary'], true)) { $type .= '('.($maxLength === -1 ? 'max' : $maxLength).')'; }
                    elseif (in_array(strtolower($type), ['nvarchar','nchar'], true)) { $type .= '('.($maxLength === -1 ? 'max' : (int)($maxLength / 2)).')'; }
                    elseif (in_array(strtolower($type), ['decimal','numeric'], true)) { $type .= '('.(int)($column['precision'] ?? 0).','.(int)($column['scale'] ?? 0).')'; }
                    $keys = [];
                    if (!empty($column['is_primary_key'])) { $keys[] = 'PK'; }
                    if (!empty($column['is_identity'])) { $keys[] = 'IDENTITY'; }
                    echo '<tr><td>'.(int)($column['column_id'] ?? 0).'</td><td><code>'.e((string)($column['column_name'] ?? '')).'</code></td><td><code>'.e($type).'</code></td><td>'.(!empty($column['is_nullable']) ? 'ja' : 'nein').'</td><td>'.e(implode(', ', $keys)).'</td><td><code>'.e((string)($column['default_definition'] ?? '')).'</code></td></tr>';
                }
                echo '</tbody></table></div>';
                if (!empty($structure['relations'])) {
                    echo '<h4 class="w-section-title uk-margin-top">Fremdschlüssel dieses Objekts</h4><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Richtung</th><th>Quelle</th><th>Ziel</th><th>Constraint</th></tr></thead><tbody>';
                    foreach ($structure['relations'] as $relation) {
                        echo '<tr><td>'.($relation['direction'] === 'outbound' ? 'verweist auf' : 'wird referenziert').'</td><td><code>'.e((string)$relation['source_schema']).'.'.e((string)$relation['source_object']).'.'.e((string)$relation['source_column']).'</code></td><td><code>'.e((string)$relation['target_schema']).'.'.e((string)$relation['target_object']).'.'.e((string)$relation['target_column']).'</code></td><td>'.e((string)$relation['constraint_name']).'</td></tr>';
                    }
                    echo '</tbody></table></div>';
                } else {
                    echo '<div class="uk-alert-primary uk-margin-top" uk-alert>Für dieses Objekt sind keine SQL-Server-Fremdschlüssel definiert.</div>';
                }
                echo '</div>';
            }

            echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><div class="w-actionbar"><div><h3 class="w-card-title">Tabellen und Views</h3><p class="w-card-subtitle">Maximal '.(int)($overview['object_limit'] ?? 500).' Objekte. Über „Struktur“ werden Spalten und Beziehungen gelesen.</p></div></div>';
            echo '<form method="get" class="uk-margin-bottom"><input type="hidden" name="schema" value="1"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand"><label>Schema oder Objekt suchen</label><input class="uk-input" name="schema_q" value="'.e($schemaSearch).'" placeholder="z. B. ADDRESS, UMSATZ oder dbo"></div><div><button class="uk-button uk-button-default"><span uk-icon="search"></span> Suchen</button></div></div></form>';
            echo '<div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-small uk-table-middle"><thead><tr><th>Schema</th><th>Objekt</th><th>Typ</th><th>Spalten</th><th>Zeilen, geschätzt</th><th></th></tr></thead><tbody>';
            foreach (($overview['objects'] ?? []) as $objectRow) {
                $objectUrl = '/admin/system/mssql-contacts?schema=1&amp;schema_q='.rawurlencode($schemaSearch).'&amp;object_schema='.rawurlencode((string)$objectRow['schema_name']).'&amp;object='.rawurlencode((string)$objectRow['object_name']);
                echo '<tr><td><code>'.e((string)$objectRow['schema_name']).'</code></td><td><strong>'.e((string)$objectRow['object_name']).'</strong></td><td>'.e((string)$objectRow['object_type']).'</td><td>'.number_format((int)$objectRow['column_count'], 0, ',', '.').'</td><td>'.($objectRow['estimated_rows'] === null ? '—' : number_format((int)$objectRow['estimated_rows'], 0, ',', '.')).'</td><td><a class="uk-button uk-button-small uk-button-default" href="'.$objectUrl.'">Struktur</a></td></tr>';
            }
            if (empty($overview['objects'])) { echo '<tr><td colspan="6"><div class="w-empty">Keine passenden Tabellen oder Views gefunden.</div></td></tr>'; }
            echo '</tbody></table></div></div>';

            if (!empty($overview['relations'])) {
                echo '<details class="uk-card uk-card-default uk-card-body w-card uk-margin-bottom"><summary><strong>Datenbankbeziehungen anzeigen</strong> <span class="w-muted">('.count($overview['relations']).')</span></summary><div class="uk-overflow-auto uk-margin-top"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Quelle</th><th>Ziel</th><th>Constraint</th></tr></thead><tbody>';
                foreach ($overview['relations'] as $relation) {
                    echo '<tr><td><code>'.e((string)$relation['source_schema']).'.'.e((string)$relation['source_object']).'.'.e((string)$relation['source_column']).'</code></td><td><code>'.e((string)$relation['target_schema']).'.'.e((string)$relation['target_object']).'.'.e((string)$relation['target_column']).'</code></td><td>'.e((string)$relation['constraint_name']).'</td></tr>';
                }
                echo '</tbody></table></div></details>';
            }
        } catch (Throwable $e) {
            echo '<div class="uk-alert-danger" uk-alert><h3>Datenbankstruktur konnte nicht gelesen werden</h3><p>'.e($e->getMessage()).'</p></div>';
        }
    }

    if (isset($_GET['preview'])) {
        $q = trim((string)($_GET['q'] ?? ''));
        echo '<form method="get" class="uk-margin-bottom"><input type="hidden" name="preview" value="1"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand"><label>Suche</label><input class="uk-input" name="q" value="'.e($q).'" placeholder="Firma, Name oder E-Mail"></div><div><button class="uk-button uk-button-default">Suchen</button></div></div></form>';
        try {
            $rows = MssqlContacts::contacts((int)$cfg['limit'], $q);
            echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-small"><thead><tr><th>Firma</th><th>Name</th><th>E-Mail</th><th>Telefon</th><th>Abteilung/Position</th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $name = trim((string)($r['salutation'] ?? '').' '.(string)($r['first_name'] ?? '').' '.(string)($r['last_name'] ?? ''));
                $phone = trim((string)($r['phone'] ?? '').' '.(string)($r['mobile'] ?? ''));
                $dep = trim((string)($r['department'] ?? '').' '.(string)($r['position'] ?? ''));
                echo '<tr><td><strong>'.e((string)($r['company'] ?? '')).'</strong><div class="w-small w-muted">'.e((string)($r['id'] ?? '')).'</div></td><td>'.e($name).'</td><td>'.e((string)($r['email'] ?? '')).'</td><td>'.e($phone).'</td><td>'.e($dep).'</td></tr>';
            }
            if (!$rows) { echo '<tr><td colspan="5"><div class="w-empty">Keine Kontakte gefunden.</div></td></tr>'; }
            echo '</tbody></table></div>';
        } catch (Throwable $e) {
            echo '<div class="uk-alert-danger" uk-alert><h3>Kontakte konnten nicht gelesen werden</h3><p>'.e($e->getMessage()).'</p></div>';
        }
    }

    echo '<div class="uk-card uk-card-default uk-card-body w-card uk-margin-top"><h2 class="w-card-title">.env Beispiel</h2><pre><code>MSSQL_CONTACTS_ENABLED=1
MSSQL_CONTACTS_HOST=sql.example.local
MSSQL_CONTACTS_PORT=1433
MSSQL_CONTACTS_DATABASE=ExternalCRM
MSSQL_CONTACTS_USERNAME=wenzel_reader
MSSQL_CONTACTS_PASSWORD=secret
MSSQL_CONTACTS_ENCRYPT=yes
MSSQL_CONTACTS_TRUST_SERVER_CERTIFICATE=yes
MSSQL_CONTACTS_TABLE=dbo.ContactsView

MSSQL_CONTACTS_COL_ID=ContactID
MSSQL_CONTACTS_COL_COMPANY=CompanyName
MSSQL_CONTACTS_COL_SALUTATION=Salutation
MSSQL_CONTACTS_COL_FIRST_NAME=FirstName
MSSQL_CONTACTS_COL_LAST_NAME=LastName
MSSQL_CONTACTS_COL_EMAIL=Email
MSSQL_CONTACTS_COL_PHONE=Phone
MSSQL_CONTACTS_COL_MOBILE=Mobile
MSSQL_CONTACTS_COL_DEPARTMENT=Department
MSSQL_CONTACTS_COL_POSITION=Position
MSSQL_CONTACTS_LIMIT=100

# Alternative ohne pdo_sqlsrv:
MSSQL_CONTACTS_MODE=http
MSSQL_CONTACTS_HTTP_URL=https://connector.example.com/contacts.php
MSSQL_CONTACTS_HTTP_TOKEN=secret-token</code></pre></div>';
    page_end();\n
