<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('Adressdaten & UID', 'Adressimport, Adressprüfung und UID-Prüfung zentral überwachen.');
    echo '<div class="w-actionbar"><div><h2 class="w-card-title">Zentrale Adressdaten-Kontrolle</h2><p class="w-card-subtitle">Stammdatenprüfung und UID-Prüfläufe sind hier zusammengefasst.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/settings/monthly-vat-check"><span uk-icon="check"></span> UID-Prüfung</a><a class="uk-button uk-button-default" href="/admin/vat-checks"><span uk-icon="file-text"></span> Berichte</a></div></div>';

    $latestVatRun = $vatRuns[0] ?? [];
    $latestBmdRun = $bmdRuns[0] ?? [];
    $vatRunSummary = $latestVatRun
        ? ((string)($latestVatRun['run_month'] ?? 'UID-Prüfung').' · '.(string)($latestVatRun['status'] ?? '').' · '.(int)($latestVatRun['checked_customers'] ?? 0).' / '.(int)($latestVatRun['total_customers'] ?? 0))
        : 'kein letzter Lauf geladen';
    $bmdRunSummary = $latestBmdRun
        ? (basename((string)($latestBmdRun['source_file'] ?? 'BMD-Import')).' · '.(string)($latestBmdRun['status'] ?? '').' · '.(int)($latestBmdRun['processed_candidates'] ?? 0).' / '.(int)($latestBmdRun['total_candidates'] ?? 0))
        : 'kein letzter Lauf geladen';
    $vatDbCountLabel = $vatRunCount === null ? 'Tabelle/Count nicht verfügbar' : ((int)$vatRunCount.' Lauf/Läufe in DB');
    $bmdDbCountLabel = $bmdRunCount === null ? 'Tabelle/Count nicht verfügbar' : ((int)$bmdRunCount.' Lauf/Läufe in DB');
    echo '<div class="uk-alert-primary w-dashboard-cron-panel" uk-alert>';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-flex-wrap" style="gap:8px"><strong>Hintergrundstatus</strong><span class="w-small">UID-Fenster: '.e($vatCronWindowStart).' bis '.e($vatCronWindowEnd).' Uhr</span></div>';
    echo '<div class="w-small"><strong>UID-Cron:</strong> '.e(wenzel_cron_status_line($cronStatuses['monthly_vat_check'] ?? [])).'</div>';
    echo '<div class="w-small"><strong>UID-Prüfung:</strong> '.e($vatDbCountLabel).' · '.e($vatRunSummary).($vatStatusMessage !== '' ? ' · '.e($vatStatusMessage) : '').'</div>';
    echo '<div class="w-small"><strong>BMD-Cron:</strong> '.e(wenzel_cron_status_line($cronStatuses['address0_bmd_import'] ?? [])).'</div>';
    echo '<div class="w-small"><strong>BMD-Import:</strong> '.e($bmdDbCountLabel).' · '.e($bmdRunSummary).($bmdStatusMessage !== '' ? ' · '.e($bmdStatusMessage) : '').'</div>';
    echo '<div class="w-small"><strong>Kontaktdaten-Cron:</strong> '.e(wenzel_cron_status_line($cronStatuses['contact_data_completion'] ?? [])).'</div>';
    echo '<div class="uk-margin-small-top uk-flex uk-flex-wrap" style="gap:6px">';
    if ($vatCronKey !== '') {
        echo '<a class="uk-button uk-button-default uk-button-small" href="/cron/monthly-vat-check?key='.e(rawurlencode($vatCronKey)).'" target="_blank" rel="noopener"><span uk-icon="bolt"></span> UID-Cron testen</a>';
    } else {
        echo '<span class="uk-label uk-label-warning">UID-Cron-Key fehlt</span>';
    }
    if ($bmdCronKey !== '') {
        echo '<a class="uk-button uk-button-default uk-button-small" href="/cron/address0-bmd-import?key='.e(rawurlencode($bmdCronKey)).'" target="_blank" rel="noopener"><span uk-icon="bolt"></span> BMD-Cron testen</a>';
    } else {
        echo '<span class="uk-label uk-label-warning">BMD-Cron-Key fehlt</span>';
    }
    echo '<a class="uk-button uk-button-default uk-button-small" href="/admin/settings/contact-data-completion"><span uk-icon="receiver"></span> Adressprüfung konfigurieren</a>';
    echo '</div></div>';

    echo '<div class="uk-grid-medium uk-child-width-1-3@l" uk-grid>';
    $overviewCards = [
        ['/admin/settings/contact-data-completion', 'Adressprüfung', 'Ansprechpartner und Kontaktdaten monatlich auf Pflichtfelder prüfen.', 'receiver'],
        ['/admin/settings/monthly-vat-check', 'UID-Prüfung', 'UID-/VAT-Prüfung über VIES und HMRC konfigurieren und manuelle Läufe starten.', 'check'],
        ['/admin/vat-checks', 'UID-Prüfberichte', 'Ergebnisse, Adressabweichungen und Stammdatenkorrekturen bearbeiten.', 'file-text'],
    ];
    foreach ($overviewCards as $card) {
        echo '<div><a class="uk-card uk-card-default uk-card-body uk-display-block w-card" style="text-decoration:none" href="'.e($card[0]).'"><div class="uk-flex uk-flex-between uk-flex-middle"><h3 class="w-card-title uk-margin-remove">'.e($card[1]).'</h3><span uk-icon="icon:'.e($card[3]).'; ratio:1.2" class="w-muted"></span></div><p class="w-card-subtitle uk-margin-small-top">'.e($card[2]).'</p></a></div>';
    }
    echo '</div>';

    $hasRunningVatJob = false;
    echo '<div id="address-data-quality-status" class="uk-grid-medium uk-child-width-1-2@l w-dashboard-job-grid uk-margin-top" uk-grid>';
    echo '<div><div class="w-section-head"><div><h2 class="uk-margin-remove">UID-Prüfung</h2><div class="w-muted">Letzte Prüfläufe und Fortschritt</div></div><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/monthly-vat-check">Öffnen</a></div>';
    echo '<div class="uk-card uk-card-default w-card w-dashboard-list-card">';
    echo '<div class="uk-card-body uk-padding-small"><div class="w-small w-muted">'.e(wenzel_cron_status_line($cronStatuses['monthly_vat_check'] ?? [])).'</div></div>';
    if ($vatRuns) {
        echo '<div class="w-dashboard-list">';
        foreach ($vatRuns as $run) {
            $status = (string)($run['status'] ?? '');
            $hasRunningVatJob = $hasRunningVatJob || $status === 'running';
            $total = max(0, (int)($run['total_customers'] ?? 0));
            $checked = max(0, (int)($run['checked_customers'] ?? 0));
            if ($total > 0) { $checked = min($checked, $total); }
            $percent = $total > 0 ? min(100, (int)floor(($checked / $total) * 100)) : 100;
            $isRetryPhase = $status === 'running' && $total > 0 && $checked >= $total;
            $actionUrl = $status === 'running' ? '/admin/settings/monthly-vat-check?run='.(int)$run['id'] : '/admin/vat-checks/report?id='.(int)$run['id'];
            $actionLabel = $status === 'running' ? 'Status' : 'Bericht';
            echo '<div class="w-dashboard-list-item" data-vat-run-id="'.(int)$run['id'].'"><div class="w-dashboard-list-main"><strong data-vat-run-month>'.e((string)($run['run_month'] ?? 'UID-/VAT-Prüfung')).'</strong><div class="w-small w-muted" data-vat-progress-text>'.$fmtQuality($checked).' / '.$fmtQuality($total).' Unternehmen geprüft</div><progress class="uk-progress uk-margin-small-top" data-vat-progress-bar value="'.(int)$percent.'" max="100"></progress><div class="w-small w-muted" data-vat-counts>Gültig '.$fmtQuality($run['valid_count'] ?? 0).' · Ungültig '.$fmtQuality($run['invalid_count'] ?? 0).' · Register-Fehler '.$fmtQuality($run['unavailable_count'] ?? 0).'</div><div class="w-small w-muted" data-vat-running-hint'.($isRetryPhase ? '' : ' hidden').'>Register-/Technikfälle werden vom Cron automatisch nachgeprüft.</div></div><div class="w-dashboard-list-status"><span class="uk-label '.e($statusClass($status)).'" data-vat-status>'.e(MonthlyVatCheckService::statusLabel($status)).'</span></div><div class="w-dashboard-list-actions"><a class="uk-button uk-button-default uk-button-small" data-vat-action href="'.e($actionUrl).'">'.e($actionLabel).'</a></div></div>';
        }
        echo '</div>';
    } elseif ($vatStatusMessage !== '') {
        echo '<div class="uk-alert-warning uk-margin-remove" uk-alert>'.e($vatStatusMessage).'</div>';
    } else {
        echo '<div class="w-empty">Noch keine UID-/VAT-Prüfung vorhanden.</div>';
    }
    echo '</div></div>';

    echo '<div><div class="w-section-head"><div><h2 class="uk-margin-remove">BMD-Import</h2><div class="w-muted">BMD-Adressen mit UID</div></div><span class="uk-label w-badge-disabled">deaktiviert</span></div>';
    echo '<div class="uk-card uk-card-default w-card w-dashboard-list-card">';
    echo '<div class="uk-card-body uk-padding-small"><div class="w-small w-muted">'.e(wenzel_cron_status_line($cronStatuses['address0_bmd_import'] ?? [])).'</div></div>';
    if ($bmdRuns) {
        echo '<div class="w-dashboard-list">';
        foreach ($bmdRuns as $run) {
            $status = (string)($run['status'] ?? '');
            $total = max(0, (int)($run['total_candidates'] ?? 0));
            $processed = max(0, (int)($run['processed_candidates'] ?? 0));
            $percent = $total > 0 ? min(100, (int)floor(($processed / $total) * 100)) : 100;
            $fileName = basename((string)($run['source_file'] ?? 'BMD-Liste'));
            echo '<div class="w-dashboard-list-item"><div class="w-dashboard-list-main"><strong>'.e($fileName).'</strong><div class="w-small w-muted">'.$fmtQuality($processed).' / '.$fmtQuality($total).' UID-Adressen verarbeitet</div><progress class="uk-progress uk-margin-small-top" value="'.(int)$percent.'" max="100"></progress><div class="w-small w-muted">Angelegt '.$fmtQuality($run['created_count'] ?? 0).' · Übersprungen '.$fmtQuality($run['skipped_count'] ?? 0).' · Fehler '.$fmtQuality($run['error_count'] ?? 0).'</div></div><div class="w-dashboard-list-status"><span class="uk-label '.e($statusClass($status)).'">'.e($bmdStatusLabel($status)).'</span></div></div>';
        }
        echo '</div>';
    } elseif ($bmdStatusMessage !== '') {
        echo '<div class="uk-alert-warning uk-margin-remove" uk-alert>'.e($bmdStatusMessage).'</div>';
    } else {
        echo '<div class="w-empty">Noch kein BMD-Importlauf vorhanden.</div>';
    }
    echo '</div></div>';
    echo '</div>';

    if ($hasRunningVatJob) {
        echo '<script>(function(){var root=document.getElementById("address-data-quality-status");if(!root)return;var rows=Array.prototype.slice.call(root.querySelectorAll("[data-vat-run-id]"));if(!rows.length)return;var ids=rows.map(function(row){return row.getAttribute("data-vat-run-id");}).filter(Boolean);var byId={};rows.forEach(function(row){byId[row.getAttribute("data-vat-run-id")]=row;});var formatter=new Intl.NumberFormat("de-AT",{maximumFractionDigits:0});var timer=null;var failures=0;function n(value){return formatter.format(Number(value||0));}function setText(row,selector,value){var el=row.querySelector(selector);if(el)el.textContent=value;}function updateRun(run){if(!run||!run.run_id)return;var row=byId[String(run.run_id)];if(!row)return;setText(row,"[data-vat-progress-text]",n(run.checked)+" / "+n(run.total)+" Unternehmen geprüft");var bar=row.querySelector("[data-vat-progress-bar]");if(bar)bar.value=Number(run.percent||0);setText(row,"[data-vat-counts]","Gültig "+n(run.valid)+" · Ungültig "+n(run.invalid)+" · Register-Fehler "+n(run.unavailable));var status=row.querySelector("[data-vat-status]");if(status){status.textContent=run.status_label||run.status||"";status.className="uk-label "+(run.status_class||"w-badge-inactive");}var action=row.querySelector("[data-vat-action]");if(action){if(run.action_url)action.href=run.action_url;if(run.action_label)action.textContent=run.action_label;}var hint=row.querySelector("[data-vat-running-hint]");if(hint){var retry=String(run.status||"")==="running"&&Number(run.total||0)>0&&Number(run.checked||0)>=Number(run.total||0);hint.hidden=!retry;}}function schedule(delay){if(timer)window.clearTimeout(timer);timer=window.setTimeout(tick,delay);}async function tick(){try{var response=await fetch("/admin/dashboard/monthly-vat-progress?ids="+encodeURIComponent(ids.join(",")),{headers:{"Accept":"application/json"},credentials:"same-origin",cache:"no-store"});var data=await response.json();if(!response.ok||!data.ok)throw new Error(data.message||"UID-Status konnte nicht geladen werden.");failures=0;var hasRunning=false;(data.runs||[]).forEach(function(run){updateRun(run);if(String(run.status||"")==="running")hasRunning=true;});if(hasRunning)schedule(5000);}catch(e){failures++;if(failures<5)schedule(8000);}}schedule(5000);})();</script>';
    }
    page_end();\n
