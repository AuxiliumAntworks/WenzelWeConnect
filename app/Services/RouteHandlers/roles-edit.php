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
    require_login(); Auth::requirePermission('users.manage'); $pdo=Database::pdo(); $id=(int)($_GET['id'] ?? 0);
    $role=['id'=>0,'name'=>'','code'=>'','description'=>'','is_system'=>0]; $rolePerms=[];
    if($id){ $stmt=$pdo->prepare('SELECT * FROM roles WHERE id=:id LIMIT 1'); $stmt->execute([':id'=>$id]); $role=$stmt->fetch() ?: $role; $stmt=$pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id=:id'); $stmt->execute([':id'=>$id]); $rolePerms=array_map('intval', array_column($stmt->fetchAll(), 'permission_id')); }
    if ($id > 0 && strtolower((string)($role['code'] ?? '')) === 'sysadmin' && !current_user_is_sysadmin()) {
        http_response_code(403);
        exit('Die Sysadmin-Rolle darf ausschließlich von einem Sysadmin verwaltet werden.');
    }
    $permissions=$pdo->query('SELECT * FROM permissions ORDER BY category, name')->fetchAll();
    $byCat=[]; foreach($permissions as $perm){ $byCat[(string)$perm['category']][]=$perm; }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        $name=trim((string)($_POST['name'] ?? '')); $code=strtolower(trim((string)($_POST['code'] ?? ''))); $description=trim((string)($_POST['description'] ?? ''));
        $code=preg_replace('/[^a-z0-9_.-]+/', '.', $code); $code=trim((string)$code, '.');
        if (($code === 'sysadmin' || strtolower($name) === 'sysadmin') && !current_user_is_sysadmin()) {
            http_response_code(403);
            exit('Die Sysadmin-Rolle darf ausschließlich von einem Sysadmin verwaltet werden.');
        }
        if($name==='' || $code===''){ page_start('Rolle speichern'); echo '<div class="uk-alert-danger" uk-alert>Name und Code sind Pflichtfelder.</div>'; page_end(); exit; }
        if($id){ $pdo->prepare('UPDATE roles SET name=:name, code=:code, description=:description, updated_at=NOW() WHERE id=:id')->execute([':name'=>$name,':code'=>$code,':description'=>$description,':id'=>$id]); }
        else { $pdo->prepare('INSERT INTO roles (name, code, description, is_system, created_at, updated_at) VALUES (:name,:code,:description,0,NOW(),NOW())')->execute([':name'=>$name,':code'=>$code,':description'=>$description]); $id=(int)$pdo->lastInsertId(); }
        $pdo->prepare('DELETE FROM role_permissions WHERE role_id=:id')->execute([':id'=>$id]);
        foreach(($_POST['permissions'] ?? []) as $pid){ $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (:rid,:pid)')->execute([':rid'=>$id,':pid'=>(int)$pid]); }
        Audit::log('role.saved', current_user_id(), 'role', (string)$id);
        redirect('/admin/roles?saved=1');
    }
    page_start($id?'Rolle bearbeiten':'Rolle anlegen', 'Rollen sauber benennen und Berechtigungen fachlich gruppiert zuweisen.');
    echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.csrf_field().'<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Rollenname</label><input class="uk-input" name="name" value="'.e($role['name']).'" required></div>';
    echo '<div class="uk-width-1-2@m"><label>Code</label><input class="uk-input" name="code" value="'.e($role['code']).'" placeholder="z. B. sales_internal" required><div class="w-small w-muted">Technischer Schlüssel, klein geschrieben. Wird beim Speichern bereinigt.</div></div>';
    echo '<div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" name="description" rows="3">'.e($role['description']).'</textarea></div>';
    echo '<div class="uk-width-1-1"><h3 class="w-card-title">Berechtigungen</h3><p class="w-card-subtitle">Nur aktivierte Rechte werden dieser Rolle zugeordnet. Sysadmin und Superadmin haben unabhängig davon Vollzugriff; technische Systembereiche bleiben dem Sysadmin vorbehalten.</p></div>';
    foreach($byCat as $cat=>$items){
        echo '<div class="uk-width-1-2@m"><div class="uk-card uk-card-default w-card"><h4 class="uk-margin-small-bottom">'.e(permission_category_label($cat)).'</h4>';
        foreach($items as $perm){ echo '<label class="w-permission-row"><input class="uk-checkbox" type="checkbox" name="permissions[]" value="'.(int)$perm['id'].'"'.checked(in_array((int)$perm['id'],$rolePerms,true)).'> <span><strong>'.e($perm['name']).'</strong><small>'.e($perm['code']).'</small></span></label>'; }
        echo '</div></div>';
    }
    echo '</div><div class="uk-margin"><button class="uk-button w-primary"><span uk-icon="check"></span> Speichern</button> <a class="uk-button uk-button-default" href="/admin/roles">Abbrechen</a></div></form>';
    page_end(); exit;

};
