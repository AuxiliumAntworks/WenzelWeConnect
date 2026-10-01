<?php
    page_start($id?'Rolle bearbeiten':'Rolle anlegen', 'Rollen sauber benennen und Berechtigungen fachlich gruppiert zuweisen.');
    echo '<form method="post" enctype="multipart/form-data" class="w-form-panel">'.csrf_field().'<div class="uk-grid-small" uk-grid>';
    echo '<div class="uk-width-1-2@m"><label>Rollenname</label><input class="uk-input" name="name" value="'.e($role['name']).'" required></div>';
    echo '<div class="uk-width-1-2@m"><label>Code</label><input class="uk-input" name="code" value="'.e($role['code']).'" placeholder="z. B. sales_internal" required><div class="w-small w-muted">Technischer Schlüssel, klein geschrieben. Wird beim Speichern bereinigt.</div></div>';
    echo '<div class="uk-width-1-1"><label>Beschreibung</label><textarea class="uk-textarea" name="description" rows="3">'.e($role['description']).'</textarea></div>';
    echo '<div class="uk-width-1-1"><h3 class="w-card-title">Berechtigungen</h3><p class="w-card-subtitle">Nur aktivierte Rechte werden dieser Rolle zugeordnet. Sysadmin und Superadmin haben unabhängig davon Vollzugriff; technische Systembereiche bleiben dem Sysadmin vorbehalten.</p></div>';
    $approvalPolicyRecord=$role;$approvalPolicyType='role';require __DIR__.'/approval-requirements.php';
    foreach($byCat as $cat=>$items){
        echo '<div class="uk-width-1-2@m"><div class="uk-card uk-card-default w-card"><h4 class="uk-margin-small-bottom">'.e(\App\Auth\PermissionCategory::label($cat)).'</h4>';
        foreach($items as $perm){ echo '<label class="w-permission-row"><input class="uk-checkbox" type="checkbox" name="permissions[]" value="'.(int)$perm['id'].'"'.checked(in_array((int)$perm['id'],$rolePerms,true)).'> <span><strong>'.e($perm['name']).'</strong><small>'.e($perm['code']).'</small></span></label>'; }
        echo '</div></div>';
    }
    echo '</div><div class="uk-margin"><button class="uk-button w-primary"><span uk-icon="check"></span> Speichern</button> <a class="uk-button uk-button-default" href="/system/roles">Abbrechen</a></div></form>';
    page_end();

