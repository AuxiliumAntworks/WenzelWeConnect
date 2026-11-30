<?php
use App\Admin\Ui;
    page_start('Benutzer-Zuordnungen umhängen', 'Datensätze von einem nicht mehr vorhandenen oder falschen Benutzer auf einen aktiven Benutzer übertragen.');
    $pageTenantPath = '/system/users/reassign-records'; include __DIR__.'/../tenancy/page-tenant-tabs.php';
    if (isset($query['reassigned'])) { echo '<div class="uk-alert-success" uk-alert>'.(int)$query['reassigned'].' Zuordnungen wurden übertragen.</div>'; }
    if ($error !== '') { echo '<div class="uk-alert-danger" uk-alert>'.e($error).'</div>'; }
    echo '<div class="wc-card"><div class="wc-card__header"><div><h2 class="wc-card__title">Benutzer ersetzen</h2><p class="wc-card__subtitle">Quell- und Zielbenutzer auswählen und alle fachlichen Zuordnungen übertragen. Rollen und Berechtigungen des Zielbenutzers bleiben unverändert.</p></div><div class="wc-actions">'.Ui::button('Zur Benutzerliste', '/system/users', 'secondary', 'users').'</div></div>';
    echo '<form method="post" class="uk-form-stacked">'.csrf_field().(!empty($pageTenantTabs) ? '<input type="hidden" name="tenant" value="'.(int)$pageTenant.'">' : '').'<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-2-5@m"><label class="uk-form-label">Quell-Benutzer</label><select class="uk-select" name="source_user_id"><option value="0">Quellbenutzer wählen</option>';
    foreach (\App\Services\PersonNameService::forList($sourceUsers) as $userRow) {
        $label = trim((string)($userRow['name'] ?: $userRow['username'] ?: ('Benutzer #'.(int)$userRow['id'])));
        $email = trim((string)($userRow['email'] ?? ''));
        $status = trim((string)($userRow['status'] ?? ''));
        echo '<option value="'.(int)$userRow['id'].'"'.selected($sourceUserId, (int)$userRow['id']).'>'.e($label.($email !== '' ? ' · '.$email : '').($status !== '' ? ' · '.$status : '').' (#'.(int)$userRow['id'].')').'</option>';
    }
    echo '</select></div>';
    echo '<div class="uk-width-2-5@m"><label class="uk-form-label">Ziel-Benutzer</label><select class="uk-select" name="target_user_id"><option value="0">Zielbenutzer wählen</option>';
    foreach (\App\Services\PersonNameService::forList($users) as $userRow) {
        $label = trim((string)($userRow['name'] ?: $userRow['username'] ?: ('Benutzer #'.(int)$userRow['id'])));
        $email = trim((string)($userRow['email'] ?? ''));
        echo '<option value="'.(int)$userRow['id'].'"'.selected($targetUserId, (int)$userRow['id']).'>'.e($label.($email !== '' ? ' · '.$email : '').' (#'.(int)$userRow['id'].')').'</option>';
    }
    echo '</select></div><div class="uk-width-1-5@m uk-flex uk-flex-bottom"><button class="uk-button uk-button-default" type="submit" name="reassign_action" value="preview"><span uk-icon="search"></span> Prüfen</button></div>';
    if ($sourceUserId > 0) {
        $sourceLabel = $sourceUser ? trim((string)($sourceUser['name'] ?: $sourceUser['username'] ?: ('Benutzer #'.$sourceUserId))) : 'Benutzer existiert nicht mehr';
        echo '<div class="uk-width-1-1"><div class="uk-alert-primary" uk-alert>Quelle: <strong>'.e($sourceLabel).'</strong> (#'.(int)$sourceUserId.') · Zu übertragende Treffer: <strong>'.(int)$totalFound.'</strong></div></div>';
    }
    echo '<div class="uk-width-1-1"><div class="uk-overflow-auto"><table class="uk-table uk-table-small uk-table-divider uk-table-middle"><thead><tr><th>Bereich</th><th>Tabelle</th><th>Spalte</th><th class="uk-text-right">Treffer</th></tr></thead><tbody>';
    foreach ($groups as $groupLabel => $groupTargets) {
        echo '<tr><td colspan="4"><strong>'.e($groupLabel).'</strong></td></tr>';
        foreach ($groupTargets as $target) {
            $key = \App\Services\UserReassignmentService::key($target);
            echo '<tr><td>'.e((string)($target['table_label'] ?? $target['table'])).'</td><td><code>'.e((string)$target['table']).'</code></td><td>'.e((string)($target['column_label'] ?? $target['column'])).'<div class="w-small w-muted"><code>'.e((string)$target['column']).'</code></div></td><td class="uk-text-right">'.(int)($counts[$key] ?? 0).'</td></tr>';
        }
    }
    if (!$targets) { echo '<tr><td colspan="4"><div class="w-empty">Keine passenden Benutzer-Zuordnungen gefunden.</div></td></tr>'; }
    echo '</tbody></table></div></div>';
    echo '<div class="uk-width-1-1"><button class="uk-button w-primary" type="submit" name="reassign_action" value="apply" onclick="return confirm(\'Alle gefundenen Zuordnungen wirklich auf den Zielbenutzer übertragen?\');"><span uk-icon="refresh"></span> Alle Zuordnungen übertragen</button></div>';
    echo '</div></form></div>';
    page_end();

