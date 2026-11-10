<?php

use App\Admin\Ui;
use App\Auth\Auth;
use App\Core\Audit;
use App\Core\Env;
use App\External\MssqlContacts;
use App\Help\HelpService;
use App\Services\Address0ImportAnalysisService;
use App\Services\BrowserTestAccessService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\TrustedNetworkService;

$deviceRequestAction = \App\Services\DeviceRegistrationRequestService::mayManage(\App\Core\Database::pdo(), $_SESSION)
    && \App\Services\DeviceRegistrationRequestService::available(\App\Core\Database::pdo())
    ? Ui::button('Geräteanträge', '/system/users/device-requests', 'secondary', 'desktop') : '';

$GLOBALS['wenzel_page_header_aside_html'] = ($GLOBALS['wenzel_page_header_aside_html'] ?? '').$deviceRequestAction;

page_start('Benutzer', 'Admin-Benutzer, Rollen, Ansprechpartner-Verknüpfung, Microsoft-365-Anmeldung und Gerätezugriff zentral verwalten.');
    if (isset($_GET['invite_sent'])) { echo '<div class="uk-alert-success" uk-alert>Einladungsmail wurde versendet.</div>'; }
    if (isset($_GET['invite_failed'])) { echo '<div class="uk-alert-danger" uk-alert>Einladungsmail konnte nicht versendet werden: '.e((string)$_GET['invite_failed']).'</div>'; }
    if (isset($_GET['impersonate_failed'])) { echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_GET['impersonate_failed']).'</div>'; }
    echo '<div class="w-users-page">';
    echo '<section class="wc-card w-users-workspace"><div class="wc-card__header w-users-workspace-head"><div><h2 class="wc-card__title">Benutzerübersicht</h2><p class="wc-card__subtitle">Suchen, filtern und fehlende Rollen, Ansprechpartner oder Sicherheitsmerkmale schnell erkennen.</p></div><div class="wc-actions w-users-primary-actions">'.Ui::button('Zuordnungen umhängen', '/system/users/reassign-records', 'secondary', 'refresh').Ui::button('Rollen', '/system/roles', 'secondary', 'lock').Ui::button('Benutzer anlegen', '/system/users/edit', 'primary', 'plus').'</div></div>';
    echo '<form method="get" class="w-users-filter" aria-label="Benutzer filtern"><div class="w-users-filter-grid'.($tenantOptions !== [] ? ' has-tenant' : '').'">';
    echo '<div class="wc-field"><label class="wc-field__label" for="users-q">Suche</label><input class="wc-input uk-input" id="users-q" name="q" value="'.e($q).'" placeholder="Name, E-Mail, Rolle, Ansprechpartner"></div>';
    echo '<div class="wc-field"><label class="wc-field__label" for="users-status">Status</label><select class="wc-select uk-select" id="users-status" name="status"><option value="">Alle Status</option>'; foreach ($statusOptions as $statusCode) { echo '<option value="'.e($statusCode).'"'.selected($statusFilter, $statusCode).'>'.e($statusLabels[$statusCode] ?? ucfirst((string)$statusCode)).'</option>'; } echo '</select></div>';
    echo '<div class="wc-field"><label class="wc-field__label" for="users-role">Rolle</label><select class="wc-select uk-select" id="users-role" name="role"><option value="0">Alle Rollen</option>'; foreach ($roleOptions as $role) { echo '<option value="'.(int)$role['id'].'"'.selected($roleFilter, (int)$role['id']).'>'.e((string)$role['name']).'</option>'; } echo '</select></div>';
    if ($tenantOptions !== []) { echo '<div class="wc-field"><label class="wc-field__label" for="users-tenant">Mandant</label><select class="wc-select uk-select" id="users-tenant" name="tenant"><option value="0">Alle Mandanten</option>'; foreach ($tenantOptions as $tenantOption) { echo '<option value="'.(int)$tenantOption['id'].'"'.selected($tenantFilter, (int)$tenantOption['id']).'>'.e((string)$tenantOption['name']).'</option>'; } echo '</select></div>'; }
    echo '<div class="w-users-filter-actions"><button class="wc-button wc-button--primary" type="submit"><span aria-hidden="true" uk-icon="search"></span><span>Filtern</span></button><a class="wc-button wc-button--secondary wc-button--icon" href="/system/users" aria-label="Filter zurücksetzen"><span aria-hidden="true" uk-icon="refresh"></span></a></div>';
    echo '</div></form>';
    echo '<div class="w-user-stat-row" aria-label="Benutzer Kennzahlen">';
    echo '<div class="w-user-stat"><span>Gesamt</span><strong>'.(int)$stats['total'].'</strong><small>Benutzerkonten</small></div>';
    echo '<div class="w-user-stat"><span>Angezeigt</span><strong>'.count($users).'</strong><small>nach Filter</small></div>';
    echo '<div class="w-user-stat"><span>Aktiv</span><strong>'.(int)$stats['active'].'</strong><small>'.(int)$stats['inactive'].' nicht aktiv</small></div>';
    if (current_user_is_superadmin()) { echo '<div class="w-user-stat'.($stats['deleted']>0?' is-warning':'').'"><span>Gelöscht</span><strong>'.(int)$stats['deleted'].'</strong><small>deaktiviert / archiviert</small></div>'; }
    echo '<div class="w-user-stat'.($stats['without_contact']>0?' is-warning':'').'"><span>Kontakt fehlt</span><strong>'.(int)$stats['without_contact'].'</strong><small>Ansprechpartner</small></div>';
    echo '<div class="w-user-stat"><span>Geräteprüfung</span><strong>'.(int)$stats['device_authentication_disabled'].'</strong><small>deaktiviert</small></div>';
    echo '</div></section>';
    echo '<style>.w-table-sort{appearance:none;background:transparent;border:0;padding:0;color:inherit;font:inherit;font-weight:700;text-align:left;cursor:pointer}.w-table-sort span{display:inline-block;min-width:1em;margin-left:4px;color:#6b7280}.uk-text-right .w-table-sort{text-align:right}</style>';
    $showTenantColumn = is_array($tenantAssignments ?? null);
    echo '<section class="wc-card w-users-list-card"><div class="wc-card__header"><div><h2 class="wc-card__title">Benutzerliste</h2><p class="wc-card__subtitle">'.count($users).' von '.(int)$stats['total'].' Konten sichtbar · '.(int)$stats['without_role'].' ohne Rolle</p></div></div><div class="wc-table-wrap"><table class="wc-table uk-table uk-table-divider uk-table-hover uk-table-middle w-users-table js-sortable-table'.($showTenantColumn ? ' has-tenant' : '').'"><thead><tr><th><button type="button" class="w-table-sort" data-sort-key="user">Benutzer <span aria-hidden="true"></span></button></th>'.($showTenantColumn ? '<th><button type="button" class="w-table-sort" data-sort-key="tenant">Mandant <span aria-hidden="true"></span></button></th>' : '').'<th><button type="button" class="w-table-sort" data-sort-key="contact">Ansprechpartner <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="roles">Rollen <span aria-hidden="true"></span></button></th><th><button type="button" class="w-table-sort" data-sort-key="status">Status & Sicherheit <span aria-hidden="true"></span></button></th><th class="uk-text-right">Aktionen</th></tr></thead><tbody>';
    foreach(\App\Services\PersonNameService::forList($users) as $u) {
        $isDeletedUser = !empty($u['_is_deleted']);
        $targetIsSysadmin = in_array('sysadmin', array_filter(array_map('trim', explode(',', (string)($u['role_codes'] ?? '')))), true);
        $canManageTarget = !$targetIsSysadmin || current_user_is_sysadmin();
        $name = trim(\App\Services\PersonNameService::admin($u) ?: (string)($u['username'] ?: 'Ohne Namen'));
        $initial = mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1, 'UTF-8'), 'UTF-8');
        $linkedContactName = \App\Services\PersonNameService::admin([
            'first_name' => $u['linked_contact_first_name'] ?? '',
            'last_name' => $u['linked_contact_last_name'] ?? '',
            'name' => $u['linked_contact_name'] ?? '',
        ]);
        $linkedContact = trim((string)($u['linked_contact_name'] ?? '')) !== ''
            ? '<div class="w-user-contact is-linked"><strong>'.e($linkedContactName).'</strong><div class="w-small w-muted">'.e((string)($u['linked_contact_role'] ?: $u['linked_contact_email'] ?: 'verknüpft')).'</div></div>'
            : '<div class="w-user-contact is-missing">'.Ui::badge('Nicht verknüpft', 'warning', 'warning').'</div>';
        $roles = array_filter(array_map('trim', explode(',', (string)($u['roles'] ?? ''))));
        $roleBadges = '';
        foreach ($roles as $roleName) { $roleBadges .= '<span class="wc-badge wc-badge--primary">'.e($roleName).'</span>'; }
        if ($roleBadges === '') { $roleBadges = Ui::badge('Keine Rolle', 'warning', 'warning'); }
        $tenantCell = '';
        $tenantSort = '';
        if ($showTenantColumn) {
            $userId = (int)$u['id'];
            $tenantLines = [];
            foreach ($tenantAssignments['memberships'][$userId] ?? [] as $membership) {
                $tenantLines[] = '<div class="w-user-tenant"><strong>'.e($membership['tenant']).'</strong>'.($membership['roles'] !== [] ? '<div class="w-user-meta">'.e(implode(', ', $membership['roles'])).'</div>' : '').'</div>';
                $tenantSort .= $membership['tenant'].' '.implode(' ', $membership['roles']).' ';
            }
            if ($targetIsSysadmin) {
                $primaryTenant = (string)($tenantAssignments['primary'][$userId] ?? '');
                $tenantCell = Ui::badge('Alle Mandanten (Sysadmin)', 'neutral', 'lock').($primaryTenant !== '' ? '<div class="w-user-meta">Standard: '.e($primaryTenant).'</div>' : '');
                $tenantSort = 'alle mandanten '.$primaryTenant;
            } elseif ($tenantLines !== []) {
                $tenantCell = implode('', $tenantLines);
            } else {
                $tenantCell = Ui::badge('Kein Mandant', 'warning', 'warning');
                $tenantSort = 'kein mandant';
            }
            $tenantCell = '<td><div class="w-user-tenant-list">'.$tenantCell.'</div></td>';
        }
        $replyTo = trim((string)($u['reply_to_email'] ?? ''));
        $mailIdentity = $replyTo !== '' ? 'Reply-To: '.$replyTo : 'Reply-To: Benutzer-E-Mail';
        $deviceSecurity = \App\Services\UserDeviceAuthenticationPolicy::required($u)
            ? Ui::badge('Geräteprüfung extern', 'success', 'lock')
            : Ui::badge('Geräteprüfung deaktiviert', 'warning', 'unlock');
        $email = trim((string)($u['email'] ?? ''));
        $emailHtml = $email !== '' ? '<a class="w-user-mail" href="mailto:'.e($email).'">'.e($email).'</a>' : '<span class="w-user-meta">keine E-Mail</span>';
        $impersonateButton = '';
        if (!$isDeletedUser && $canManageTarget && current_user_is_superadmin() && (int)$u['id'] !== (int)current_user_id()) {
            $impersonateButton = '<form method="post" action="/system/system/impersonate" class="w-user-action-form">'.csrf_field().'<input type="hidden" name="user_id" value="'.(int)$u['id'].'"><button class="wc-button wc-button--secondary wc-button--small" type="submit" onclick="return confirm(\'Als diesen Benutzer arbeiten?\');"><span aria-hidden="true" uk-icon="sign-in"></span><span>Als Nutzer</span></button></form>';
        }
        $managementActions = $canManageTarget
            ? '<a class="wc-button wc-button--secondary wc-button--small" href="/system/users/edit?id='.(int)$u['id'].'"><span aria-hidden="true" uk-icon="pencil"></span><span>Bearbeiten</span></a>'.($isDeletedUser?'':$impersonateButton.'<form method="post" action="/system/users/invite?id='.(int)$u['id'].'" class="w-user-action-form">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$u['id'].'"><input type="hidden" name="user_id" value="'.(int)$u['id'].'"><button class="wc-button wc-button--secondary wc-button--small" type="submit" onclick="return confirm(\'Einladungsmail an diesen Benutzer senden?\');"><span aria-hidden="true" uk-icon="mail"></span><span>Einladung</span></button></form>')
            : Ui::badge('Nur Sysadmin', 'neutral', 'lock');
        echo '<tr data-sort-user="'.e(mb_strtolower($name)).'" data-sort-contact="'.e(mb_strtolower($linkedContactName)).'" '.($showTenantColumn ? ' data-sort-tenant="'.e(mb_strtolower(trim($tenantSort))).'"' : '').' data-sort-roles="'.e(mb_strtolower((string)($u['roles'] ?? ''))).'" data-sort-status="'.e($isDeletedUser?'gelöscht':mb_strtolower((string)($u['status'] ?? ''))).'"><td><div class="w-user-main"><div class="w-user-avatar" aria-hidden="true">'.e($initial).'</div><div class="w-user-identity"><strong>'.e($name).'</strong><div class="w-user-meta">'.e((string)($u['username'] ?: 'kein Benutzername')).'</div>'.$emailHtml.'</div></div></td>'.$tenantCell.'<td>'.$linkedContact.'<div class="w-user-meta">'.e($mailIdentity).'</div></td><td><div class="w-user-role-list">'.$roleBadges.'</div></td><td><div class="w-user-status-stack">'.$statusBadge($isDeletedUser?'deleted':(string)$u['status']).'<div class="w-user-security">'.$deviceSecurity.'<span class="w-user-meta">Login: '.e((string)($u['last_login_at'] ?: '—')).'</span></div></div></td><td><div class="wc-actions w-user-actions">'.$managementActions.'</div></td></tr>';
    }
    if (!$users) echo '<tr><td colspan="'.($showTenantColumn ? 6 : 5).'">'.Ui::emptyState('Keine Benutzer gefunden', 'Bitte Filter anpassen oder einen neuen Benutzer anlegen.', 'users').'</td></tr>';
    echo '</tbody></table></div></section></div>';
    echo '<script>(function(){document.querySelectorAll(".js-sortable-table").forEach(table=>{const tbody=table.tBodies&&table.tBodies[0];if(!tbody)return;table.querySelectorAll("[data-sort-key]").forEach(btn=>{btn.addEventListener("click",()=>{const key=btn.dataset.sortKey||"";const current=btn.dataset.sortDirection==="asc"?"asc":(btn.dataset.sortDirection==="desc"?"desc":"");const dir=current==="asc"?"desc":"asc";table.querySelectorAll("[data-sort-key]").forEach(other=>{other.dataset.sortDirection="";const marker=other.querySelector("span");if(marker)marker.textContent="";});btn.dataset.sortDirection=dir;const marker=btn.querySelector("span");if(marker)marker.textContent=dir==="asc"?"▲":"▼";const prop="sort"+key.charAt(0).toUpperCase()+key.slice(1);const rows=[...tbody.querySelectorAll("tr")];rows.sort((a,b)=>{const av=(a.dataset[prop]||"").toLocaleLowerCase();const bv=(b.dataset[prop]||"").toLocaleLowerCase();const cmp=av.localeCompare(bv,"de",{numeric:true,sensitivity:"base"});return dir==="asc"?cmp:-cmp;});rows.forEach(row=>tbody.appendChild(row));});});});})();</script>';
    page_end();
