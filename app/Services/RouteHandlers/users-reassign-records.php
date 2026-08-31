<?php

declare(strict_types=1);

use App\Core\Env;
use App\Core\Database;
use App\Core\Audit;
use App\Auth\Auth;
use App\Auth\Totp;
use App\Auth\WebAuthn;
use App\Admin\Layout;
use App\Admin\Ui;
use App\Admin\SuperadminDataDashboard;
use App\External\MssqlContacts;
use App\Services\Address0ImportAnalysisService;
use App\Services\MonthlyVatCheckService;
use App\Services\MssqlAddressJobService;
use App\Services\UserPreferenceService;
use App\Support\CountryNormalizer;
use App\Help\HelpService;

return static function (): void {
    require_login(); Auth::requirePermission('users.manage'); $pdo=Database::pdo();
    $error = '';
    $sourceUserId = (int)($_POST['source_user_id'] ?? $_GET['source_user_id'] ?? 0);
    $targetUserId = (int)($_POST['target_user_id'] ?? $_GET['target_user_id'] ?? 0);
    $targets = wenzel_user_reassignment_targets($pdo);
    $targetMap = [];
    foreach ($targets as $target) { $targetMap[wenzel_user_reassignment_key($target)] = $target; }
    $targetKeys = array_values(array_map(static fn(array $target): string => wenzel_user_reassignment_key($target), $targets));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string)($_POST['reassign_action'] ?? '') === 'apply') {
        try {
            if ($sourceUserId <= 0) { throw new RuntimeException('Bitte einen Quellbenutzer auswählen.'); }
            if ($targetUserId <= 0) { throw new RuntimeException('Bitte einen Zielbenutzer auswählen.'); }
            if ($sourceUserId === $targetUserId) { throw new RuntimeException('Alter und neuer Benutzer müssen unterschiedlich sein.'); }
            if (!$targetKeys) { throw new RuntimeException('Keine übertragbaren Zuordnungen gefunden.'); }
            $sourceCheckStmt = $pdo->prepare('SELECT id FROM users WHERE id=:id LIMIT 1');
            $sourceCheckStmt->execute([':id'=>$sourceUserId]);
            if (!$sourceCheckStmt->fetchColumn()) { throw new RuntimeException('Der Quellbenutzer wurde nicht gefunden.'); }
            $targetStmt = $pdo->prepare("SELECT id FROM users WHERE id=:id AND COALESCE(status,'active')='active' LIMIT 1");
            $targetStmt->execute([':id'=>$targetUserId]);
            if (!$targetStmt->fetchColumn()) { throw new RuntimeException('Der Zielbenutzer ist nicht aktiv.'); }
            $pdo->beginTransaction();
            $changed = 0; $changedTargets = [];
            foreach ($targetKeys as $key) {
                if (!isset($targetMap[$key])) { continue; }
                $affected = wenzel_user_reassignment_update($pdo, $targetMap[$key], $sourceUserId, $targetUserId);
                if ($affected > 0) {
                    $changed += $affected;
                    $changedTargets[$key] = $affected;
                }
            }
            $remainingTargets = [];
            foreach ($targetKeys as $key) {
                if (!isset($targetMap[$key])) { continue; }
                $remaining = wenzel_user_reassignment_count($pdo, $targetMap[$key], $sourceUserId);
                if ($remaining > 0) {
                    $remainingTargets[] = $key.' ('.$remaining.')';
                }
            }
            if ($remainingTargets) {
                throw new RuntimeException('Neuzuordnung unvollständig. Es gibt weiterhin Verweise auf den Quellbenutzer: '.implode(', ', $remainingTargets));
            }
            $pdo->commit();
            Audit::log('user.records_reassigned', current_user_id(), 'user', (string)$sourceUserId, ['target_user_id'=>$targetUserId, 'changed'=>$changed, 'targets'=>$changedTargets]);
            redirect('/admin/users/reassign-records?source_user_id='.$sourceUserId.'&target_user_id='.$targetUserId.'&reassigned='.$changed);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $error = $e->getMessage();
        }
    }
    $sourceUsers = [];
    $users = [];
    try {
        $sourceUsers = $pdo->query("SELECT id,name,username,email,status FROM users ORDER BY FIELD(COALESCE(status,'active'),'active','invited','locked','disabled','inactive','archived'), name, username, id")->fetchAll() ?: [];
        $users = $pdo->query("SELECT id,name,username,email,status FROM users WHERE COALESCE(status,'active')='active' ORDER BY name, username, id")->fetchAll() ?: [];
    } catch (Throwable) { $users = []; }
    $sourceUser = null;
    if ($sourceUserId > 0) {
        try {
            $sourceStmt = $pdo->prepare('SELECT id,name,username,email,status FROM users WHERE id=:id LIMIT 1');
            $sourceStmt->execute([':id'=>$sourceUserId]);
            $sourceUser = $sourceStmt->fetch() ?: null;
        } catch (Throwable) { $sourceUser = null; }
    }
    $counts = [];
    if ($sourceUserId > 0) {
        foreach ($targets as $target) {
            $counts[wenzel_user_reassignment_key($target)] = wenzel_user_reassignment_count($pdo, $target, $sourceUserId);
        }
    }
    $groups = [];
    foreach ($targets as $target) { $groups[(string)($target['group'] ?? 'Weitere')][] = $target; }
    $totalFound = 0;
    foreach ($targetKeys as $key) { $totalFound += (int)($counts[$key] ?? 0); }
    page_start('Benutzer-Zuordnungen umhängen', 'Datensätze von einem nicht mehr vorhandenen oder falschen Benutzer auf einen aktiven Benutzer übertragen.');
    if (isset($_GET['reassigned'])) { echo '<div class="uk-alert-success" uk-alert>'.(int)$_GET['reassigned'].' Zuordnungen wurden übertragen.</div>'; }
    if ($error !== '') { echo '<div class="uk-alert-danger" uk-alert>'.e($error).'</div>'; }
    echo '<div class="wc-card"><div class="wc-card__header"><div><h2 class="wc-card__title">Benutzer ersetzen</h2><p class="wc-card__subtitle">Quell- und Zielbenutzer auswählen und alle fachlichen Zuordnungen übertragen. Rollen und Berechtigungen des Zielbenutzers bleiben unverändert.</p></div><div class="wc-actions">'.Ui::button('Zur Benutzerliste', '/admin/users', 'secondary', 'users').'</div></div>';
    echo '<form method="post" class="uk-form-stacked">'.csrf_field().'<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-2-5@m"><label class="uk-form-label">Quell-Benutzer</label><select class="uk-select" name="source_user_id"><option value="0">Quellbenutzer wählen</option>';
    foreach ($sourceUsers as $userRow) {
        $label = trim((string)($userRow['name'] ?: $userRow['username'] ?: ('Benutzer #'.(int)$userRow['id'])));
        $email = trim((string)($userRow['email'] ?? ''));
        $status = trim((string)($userRow['status'] ?? ''));
        echo '<option value="'.(int)$userRow['id'].'"'.selected($sourceUserId, (int)$userRow['id']).'>'.e($label.($email !== '' ? ' · '.$email : '').($status !== '' ? ' · '.$status : '').' (#'.(int)$userRow['id'].')').'</option>';
    }
    echo '</select></div>';
    echo '<div class="uk-width-2-5@m"><label class="uk-form-label">Ziel-Benutzer</label><select class="uk-select" name="target_user_id"><option value="0">Zielbenutzer wählen</option>';
    foreach ($users as $userRow) {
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
            $key = wenzel_user_reassignment_key($target);
            echo '<tr><td>'.e((string)($target['table_label'] ?? $target['table'])).'</td><td><code>'.e((string)$target['table']).'</code></td><td>'.e((string)($target['column_label'] ?? $target['column'])).'<div class="w-small w-muted"><code>'.e((string)$target['column']).'</code></div></td><td class="uk-text-right">'.(int)($counts[$key] ?? 0).'</td></tr>';
        }
    }
    if (!$targets) { echo '<tr><td colspan="4"><div class="w-empty">Keine passenden Benutzer-Zuordnungen gefunden.</div></td></tr>'; }
    echo '</tbody></table></div></div>';
    echo '<div class="uk-width-1-1"><button class="uk-button w-primary" type="submit" name="reassign_action" value="apply" onclick="return confirm(\'Alle gefundenen Zuordnungen wirklich auf den Zielbenutzer übertragen?\');"><span uk-icon="refresh"></span> Alle Zuordnungen übertragen</button></div>';
    echo '</div></form></div>';
    page_end(); exit;

};
