<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('Protokollierung', 'Nachverfolgung von Änderungen: was, wann, wo, wie und durch wen. Der Stand vor dem Speichern dient als Rückgängig-Basis.');
    if (isset($_GET['reverted'])) { echo $_GET['reverted']==='1' ? '<div class="uk-alert-success" uk-alert>Änderung wurde rückgängig gemacht.</div>' : '<div class="uk-alert-danger" uk-alert>Änderung konnte nicht rückgängig gemacht werden. Es fehlt vermutlich der Vorher-Stand des Datensatzes.</div>'; }
    if ($loggingError !== '') { echo '<div class="uk-alert-warning" uk-alert>'.e($loggingError).'</div>'; }
    echo '<div class="w-form-panel w-logging-page"><div class="w-actionbar"><div><h2 class="w-card-title">Aktivitätsprotokoll</h2><p class="w-card-subtitle">Die neuesten Änderungen zuerst – schnell filterbar und mit sicherer Wiederherstellung, sofern ein Vorher-Stand vorhanden ist.</p></div><div class="w-actions"><a class="uk-button uk-button-default" href="/admin/settings/logging"><span uk-icon="refresh"></span> Neueste laden</a></div>';
    echo '</div>';
    echo '<form method="get" class="w-log-filter uk-grid-small uk-flex-middle" uk-grid><input type="hidden" name="per_page" value="'.(int)$perPage.'">';
    echo '<div class="uk-width-expand@m"><label>Suche</label><input class="uk-input" name="q" value="'.e($q).'" placeholder="Benutzer, ID, Tabelle oder URL …"></div>';
    echo '<div class="uk-width-1-5@m"><label>Bereich</label><select class="uk-select" name="entity"><option value="">Alle Bereiche</option>'; foreach($entities as $en){ echo '<option value="'.e((string)$en).'"'.selected($entity,$en).'>'.e((string)$en).'</option>'; } echo '</select></div>';
    echo '<div class="uk-width-1-5@m"><label>Aktion</label><select class="uk-select" name="action"><option value="">Alle Aktionen</option>'; foreach($actions as $ac){ echo '<option value="'.e((string)$ac).'"'.selected($action,$ac).'>'.e((string)$ac).'</option>'; } echo '</select></div>';
    echo '<div class="uk-width-1-6@m"><label>Von</label><input class="uk-input" type="date" name="date_from" value="'.e($dateFrom).'"></div>';
    echo '<div class="uk-width-1-6@m"><label>Bis</label><input class="uk-input" type="date" name="date_to" value="'.e($dateTo).'"></div>';
    echo '<div class="uk-width-auto@m"><label>&nbsp;</label><button class="uk-button w-primary w-log-filter-button"><span uk-icon="search"></span> Filtern</button></div>';
    echo '</form>';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-margin-top"><div class="w-small w-muted">'.count($logs).' Einträge geladen'.($beforeId > 0 ? ' · ältere Ergebnisse' : ' · neuester Stand').'</div><form method="get" class="uk-flex uk-flex-middle" style="gap:8px">';
    foreach (['q'=>$q,'entity'=>$entity,'action'=>$action,'date_from'=>$dateFrom,'date_to'=>$dateTo] as $key=>$value) { if ($value !== '') { echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">'; } }
    echo '<label class="w-small w-muted">Einträge</label><select class="uk-select uk-form-small" name="per_page" onchange="this.form.submit()">'; foreach ([25,50,100] as $size) { echo '<option value="'.$size.'"'.selected($perPage,$size).'>'.$size.'</option>'; } echo '</select></form></div>';
    echo '<div class="uk-card uk-card-default w-card w-table-card w-log-table-card uk-margin-top"><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle w-log-table"><thead><tr><th>Zeitpunkt</th><th>Benutzer</th><th>Bereich</th><th>Aktion</th><th>Datensatz</th><th>Änderungen</th><th class="uk-text-right">Rückgängig</th></tr></thead><tbody>';
    foreach($logs as $log){
        $area = $humanArea($log['entity_type'] ?? '', $log['url'] ?? '', $log['table_name'] ?? '');
        $changes = $buildChanges($log);
        $changeCount = count($changes);
        $canRevert = !empty($log['table_name']) && !empty($log['record_id']) && !empty($log['has_before_data']) && empty($log['reverted_at']) && Auth::can('logging.revert');
        $detailId = 'log-detail-'.(int)$log['id'];
        $userLabel = (string)($log['user_name'] ?: $log['user_email'] ?: 'System');
        echo '<tr class="w-log-row">';
        echo '<td class="w-log-time"><strong>'.e((string)$log['created_at']).'</strong><div class="w-small w-muted">'.e((string)($log['method'] ?: '—')).'</div></td>';
        echo '<td><strong>'.e($userLabel).'</strong><div class="w-small w-muted">'.e((string)($log['user_email'] ?: '')).'</div></td>';
        echo '<td><span class="w-log-area '.e($areaClass($area)).'">'.e($area).'</span><div class="w-small w-muted">'.e((string)($log['entity_type'] ?: '—')).'</div></td>';
        echo '<td><strong>'.e($humanAction($log['event_type'] ?? '')).'</strong><div class="w-small w-muted">'.e((string)($log['event_type'] ?: '—')).'</div></td>';
        echo '<td><strong>'.e($recordLabel($log)).'</strong><div class="w-small w-muted">'.e((string)($log['table_name'] ?: $log['url'] ?: '—')).'</div></td>';
        echo '<td class="w-log-changes">';
        if ($changeCount > 0) {
            echo '<button type="button" class="uk-button uk-button-default uk-button-small w-log-detail-toggle" uk-toggle="target: #'.e($detailId).'"><span uk-icon="list"></span> '.(int)$changeCount.' Änderung'.($changeCount === 1 ? '' : 'en').'</button>';
            echo '<div id="'.e($detailId).'" class="w-log-detail" hidden><div class="w-log-detail-head">Änderungsdetails</div>';
            foreach(array_slice($changes, 0, 20) as $change){
                echo '<div class="w-log-change-item"><div class="w-log-field">'.e((string)$change['field']).'</div><div class="w-log-values"><span>'.e((string)$change['old']).'</span><span class="w-log-arrow">→</span><strong>'.e((string)$change['new']).'</strong></div></div>';
            }
            if ($changeCount > 20) { echo '<div class="w-small w-muted">Weitere Änderungen ausgeblendet.</div>'; }
            echo '<div class="w-log-meta"><span>URL: '.e($safeAuditUrl($log['url'] ?: '—')).'</span><span>IP: '.e((string)($log['ip_address'] ?: '—')).'</span></div></div>';
        } else {
            echo '<span class="w-log-muted-pill">Grundprotokoll</span>';
            echo '<div class="w-small w-muted">'.e($safeAuditUrl($log['url'] ?: '—')).'</div>';
        }
        echo '</td><td class="uk-text-right">';
        if ($canRevert) { echo '<form method="post" class="uk-display-inline" onsubmit="return confirm(\'Diese Änderung wirklich rückgängig machen?\')">'.csrf_field().'<input type="hidden" name="action" value="revert"><input type="hidden" name="log_id" value="'.(int)$log['id'].'"><button class="uk-button uk-button-default uk-button-small w-log-revert"><span uk-icon="history"></span> Wiederherstellen</button></form>'; }
        elseif(!empty($log['reverted_at'])) { echo '<span class="w-log-muted-pill">rückgängig</span>'; } else { echo '<span class="w-small w-muted">Vorher-Stand fehlt</span>'; }
        echo '</td></tr>';
    }
    if(!$logs){ echo '<tr><td colspan="7"><div class="w-empty">Noch keine Protokolle vorhanden.</div></td></tr>'; }
    echo '</tbody></table></div></div>';
    echo '<div class="uk-flex uk-flex-between uk-flex-middle uk-margin-top"><a class="uk-button uk-button-default'.($beforeId <= 0 ? ' uk-disabled' : '').'" href="'.e($loggingUrl(['before_id'=>null])).'"><span uk-icon="chevron-double-left"></span> Neueste</a>';
    if ($hasMoreLogs && $nextBeforeId > 0) { echo '<a class="uk-button w-primary" href="'.e($loggingUrl(['before_id'=>$nextBeforeId])).'">Ältere Einträge <span uk-icon="chevron-right"></span></a>'; }
    else { echo '<span class="w-small w-muted">Keine weiteren Einträge</span>'; }
    echo '</div>';
    echo '<div class="uk-alert-primary uk-margin-top" uk-alert><strong>Hinweis:</strong> Eine Formularspeicherung kann mehrere Feldänderungen enthalten. Der Stand vor dem Speichern wird direkt im Änderungsprotokoll erfasst; ein separater System-Snapshot ist nicht erforderlich.</div>';
    echo '</div>';
    page_end();\n
