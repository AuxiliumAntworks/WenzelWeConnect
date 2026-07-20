<?php\n\nuse App\\Admin\\Ui;\nuse App\\Auth\\Auth;\nuse App\\Core\\Audit;\nuse App\\Core\\Env;\nuse App\\External\\MssqlContacts;\nuse App\\Help\\HelpService;\nuse App\\Services\\Address0ImportAnalysisService;\nuse App\\Services\\BrowserTestAccessService;\nuse App\\Services\\MonthlyVatCheckService;\nuse App\\Services\\MssqlAddressJobService;\nuse App\\Services\\TrustedNetworkService;\n\npage_start('Verbesserungsvorschläge', 'Gesendete Formulare, Screenshots, Zustellung und Bearbeitungsstatus zentral verwalten.');
    if (!db_table_exists($pdo, 'improvement_suggestions')) {
        echo '<div class="uk-alert-warning" uk-alert>Migration <code>215_improvement_suggestions.sql</code> wurde noch nicht ausgeführt.</div>';
        page_end();
    }
    if (!db_column_exists('improvement_suggestions', 'referrer_url')) {
        echo '<div class="uk-alert-warning" uk-alert>Migration <code>218_improvement_suggestion_referrer.sql</code> fehlt. Die vorherige Seite kann noch nicht gespeichert werden.</div>';
    }
    if (!db_column_exists('improvement_suggestions', 'confirmation_sent_at')) {
        echo '<div class="uk-alert-warning" uk-alert>Migration <code>223_improvement_suggestion_submitter_confirmation.sql</code> fehlt. Eingangsbestätigungen können versendet, aber noch nicht protokolliert werden.</div>';
    }
    $status = trim((string)($_GET['status'] ?? ''));
    $category = trim((string)($_GET['category'] ?? ''));
    $q = trim((string)($_GET['q'] ?? ''));
    $where = []; $params = [];
    if (in_array($status, ['new','in_progress','done','rejected'], true)) { $where[] = 'status=:status'; $params[':status']=$status; }
    if (in_array($category, ['improvement','bug','usability','other'], true)) { $where[] = 'category=:category'; $params[':category']=$category; }
    if ($q !== '') { $where[] = '(subject LIKE :q OR description LIKE :q OR user_name LIKE :q OR user_email LIKE :q OR page_url LIKE :q)'; $params[':q']='%'.$q.'%'; }
    $sql = 'SELECT * FROM improvement_suggestions'.($where ? ' WHERE '.implode(' AND ',$where) : '').' ORDER BY created_at DESC LIMIT 250';
    $stmt = $pdo->prepare($sql); $stmt->execute($params); $suggestions = $stmt->fetchAll() ?: [];
    $counts = ['new'=>0,'in_progress'=>0,'done'=>0,'rejected'=>0];
    foreach (($pdo->query('SELECT status, COUNT(*) AS total FROM improvement_suggestions GROUP BY status')->fetchAll() ?: []) as $countRow) { $counts[(string)$countRow['status']] = (int)$countRow['total']; }
    $categoryLabels = ['improvement'=>'Verbesserung','bug'=>'Fehler','usability'=>'Bedienung','other'=>'Sonstiges'];
    $statusLabels = ['new'=>'Neu','in_progress'=>'In Bearbeitung','done'=>'Erledigt','rejected'=>'Abgelehnt'];
    $statusClasses = ['new'=>'uk-label-warning','in_progress'=>'uk-label-primary','done'=>'uk-label-success','rejected'=>'uk-label-danger'];
    echo '<div class="uk-grid-small uk-child-width-1-4@m uk-margin-bottom" uk-grid>';
    foreach ($statusLabels as $statusCode=>$statusLabel) { echo '<div><a class="uk-card uk-card-default uk-card-body w-card uk-display-block uk-link-reset" href="/admin/settings/improvement-suggestions?status='.e($statusCode).'"><div class="w-kpi-label">'.e($statusLabel).'</div><div class="w-kpi-value">'.(int)($counts[$statusCode] ?? 0).'</div></a></div>'; }
    echo '</div><form method="get" class="w-form-panel uk-margin-bottom"><div class="uk-grid-small uk-flex-bottom" uk-grid><div class="uk-width-expand@m"><label>Suche</label><input class="uk-input" name="q" value="'.e($q).'" placeholder="Titel, Inhalt, Benutzer oder Seitenlink"></div><div class="uk-width-1-5@m"><label>Status</label><select class="uk-select" name="status"><option value="">Alle Status</option>';
    foreach ($statusLabels as $code=>$label) { echo '<option value="'.e($code).'"'.selected($status,$code).'>'.e($label).'</option>'; }
    echo '</select></div><div class="uk-width-1-5@m"><label>Kategorie</label><select class="uk-select" name="category"><option value="">Alle Kategorien</option>';
    foreach ($categoryLabels as $code=>$label) { echo '<option value="'.e($code).'"'.selected($category,$code).'>'.e($label).'</option>'; }
    echo '</select></div><div class="uk-width-auto"><button class="uk-button w-primary"><span uk-icon="search"></span> Filtern</button></div><div class="uk-width-auto"><a class="uk-button uk-button-default" href="/admin/settings/improvement-suggestions"><span uk-icon="refresh"></span></a></div></div></form>';
    echo '<div class="uk-card uk-card-default w-card w-table-card"><div class="uk-overflow-auto"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Erfasst</th><th>Vorschlag</th><th>Benutzer</th><th>Status</th><th>Zustellung</th><th>Screenshot</th><th></th></tr></thead><tbody>';
    foreach ($suggestions as $item) {
        $itemStatus = (string)$item['status'];
        $mailSent = !empty($item['notification_sent_at']);
        $hasNotificationColumns = array_key_exists('notification_sent_at', $item);
        $hasConfirmationColumns = array_key_exists('confirmation_sent_at', $item);
        $confirmationSent = !empty($item['confirmation_sent_at']);
        $deliveryState = !$hasNotificationColumns
            ? '<span class="uk-label uk-label-warning">Migration 217 fehlt</span>'
            : '<div class="w-small"><strong>Sysadmin:</strong> '.($mailSent ? '<span class="uk-label uk-label-success">Gesendet</span>' : '<span class="uk-label uk-label-danger">Fehler</span>').'</div>';
        $deliveryState .= !$hasConfirmationColumns
            ? '<div class="w-small uk-margin-small-top"><span class="uk-label uk-label-warning">Migration 223 fehlt</span></div>'
            : '<div class="w-small uk-margin-small-top"><strong>Benutzer:</strong> '.($confirmationSent ? '<span class="uk-label uk-label-success">Gesendet</span>' : '<span class="uk-label uk-label-danger">Fehler</span>').'</div>';
        echo '<tr><td><strong>'.e(date('d.m.Y',strtotime((string)$item['created_at']))).'</strong><div class="w-small w-muted">'.e(date('H:i',strtotime((string)$item['created_at'])).' Uhr').'</div></td><td><strong>#'.(int)$item['id'].' · '.e((string)$item['subject']).'</strong><div class="w-small w-muted">'.e($categoryLabels[(string)$item['category']] ?? (string)$item['category']).' · '.e(mb_substr((string)$item['page_path'],0,90,'UTF-8')).'</div></td><td>'.e((string)($item['user_name'] ?: '—')).'<div class="w-small w-muted">'.e((string)($item['user_email'] ?: '')).'</div></td><td><span class="uk-label '.e($statusClasses[$itemStatus] ?? 'w-badge-inactive').'">'.e($statusLabels[$itemStatus] ?? $itemStatus).'</span></td><td>'.$deliveryState.'</td><td>'.(!empty($item['screenshot_path']) ? '<span class="uk-label w-badge-active">Vorhanden</span>' : '—').'</td><td class="uk-text-right"><a class="uk-button uk-button-default uk-button-small" href="/admin/settings/improvement-suggestions/show?id='.(int)$item['id'].'"><span uk-icon="search"></span> Öffnen</a></td></tr>';
    }
    if (!$suggestions) { echo '<tr><td colspan="7"><div class="w-empty">Keine Verbesserungsvorschläge gefunden.</div></td></tr>'; }
    echo '</tbody></table></div></div>';
    page_end();\n
