<?php
    page_start('Als Benutzer arbeiten', 'Superadmins können ein anderes aktives Nutzerkonto temporär übernehmen.');
    $pageTenantPath = '/system/system/impersonate'; include __DIR__.'/../tenancy/page-tenant-tabs.php';
    $pageTenantField = !empty($pageTenantTabs) ? '<input type="hidden" name="tenant" value="'.(int)$pageTenant.'">' : '';
    echo '<div class="uk-alert-primary" uk-alert><strong>Hinweis:</strong> Die Impersonation ist nur für die aktuelle Session aktiv. Über den Rückweg unten gelangen Sie wieder zu Ihrem eigenen Konto.</div>';
    echo '<div class="uk-card uk-card-default w-card w-table-card"><table class="uk-table uk-table-divider uk-table-hover uk-table-middle"><thead><tr><th>Name</th><th>Benutzername</th><th>E-Mail</th><th>Status</th><th class="uk-text-right">Aktion</th></tr></thead><tbody>';
    foreach (\App\Services\PersonNameService::forList($users) as $user) {
        echo '<tr><td><strong>'.e((string)($user['name'] ?? '')).'</strong><div class="w-small w-muted">'.e((string)($user['email'] ?? '')).'</div></td><td>'.e((string)($user['username'] ?? '')).'</td><td>'.e((string)($user['email'] ?? '')).'</td><td><span class="uk-label w-badge-active">aktiv</span></td><td class="uk-text-right"><form method="post" style="display:inline">'.csrf_field().$pageTenantField.'<input type="hidden" name="user_id" value="'.(int)$user['id'].'"><button class="uk-button uk-button-default uk-button-small"><span uk-icon="sign-in"></span> Als diesen Nutzer arbeiten</button></form></td></tr>';
    }
    if (!$users) { echo '<tr><td colspan="5"><div class="w-empty">Keine aktiven Nutzer verfügbar.</div></td></tr>'; }
    echo '</tbody></table></div>';
    page_end();

