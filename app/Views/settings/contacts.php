<?php

page_start('Wenzel-Ansprechpartner','Wenzel-Ansprechpartner, Bereiche, Rollen und Signaturtexte zentral administrieren.'); alert_saved(); if(!empty($_SESSION['contact_save_error'])){ echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>'.e((string)$_SESSION['contact_save_error']).'</div>'; unset($_SESSION['contact_save_error']); } if(!empty($_SESSION['contact_upload_error'])){ echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['contact_upload_error']).'</div>'; unset($_SESSION['contact_upload_error']); } if(!empty($_SESSION['contact_delete_error'])){ echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gelöscht werden.</strong><br>'.e((string)$_SESSION['contact_delete_error']).'</div>'; unset($_SESSION['contact_delete_error']); } if(!empty($_SESSION['contact_delete_notice'])){ echo '<div class="uk-alert-success" uk-alert>'.e((string)$_SESSION['contact_delete_notice']).'</div>'; unset($_SESSION['contact_delete_notice']); }

$areaForm = $editArea ?: ['id'=>0,'name'=>'','sort_order'=>100,'is_active'=>1];
	    $roleForm = $editRole ?: ['id'=>0,'code'=>'','name'=>'','sort_order'=>100,'is_active'=>1];
    $areaRolesByArea = $responsibilityMatrix['roles_by_area'];
	    $areaNamesById = [];
	    foreach ($contactAreas as $areaRow) { $areaNamesById[(int)($areaRow['id'] ?? 0)] = (string)($areaRow['name'] ?? ''); }
	    $contactAreaResponsibilities = ['area_lead'=>[], 'dispatcher'=>[]];
	    $contactResponsibilityAreaIds = ['area_lead'=>[], 'dispatcher'=>[]];
	    $currentContactIdForAreas = !empty($contactForm['deleted_at']) ? 0 : (int)($contactForm['id'] ?? 0);
	    if ($currentContactIdForAreas > 0) {
	        foreach ($areaRolesByArea as $areaId => $rolesForArea) {
	            foreach (['area_lead','dispatcher'] as $roleCode) {
	                foreach (($rolesForArea[$roleCode] ?? []) as $roleRow) {
	                    if ((int)($roleRow['contact_id'] ?? 0) === $currentContactIdForAreas) {
	                        $areaName = trim((string)($areaNamesById[(int)$areaId] ?? ''));
	                        if ($areaName !== '') { $contactAreaResponsibilities[$roleCode][] = $areaName; }
	                        $contactResponsibilityAreaIds[$roleCode][] = (int)$areaId;
	                    }
	                }
	            }
	        }
	        $contactAreaResponsibilities['area_lead'] = array_values(array_unique($contactAreaResponsibilities['area_lead']));
	        $contactAreaResponsibilities['dispatcher'] = array_values(array_unique($contactAreaResponsibilities['dispatcher']));
	        $contactResponsibilityAreaIds['area_lead'] = array_values(array_unique(array_filter(array_map('intval', $contactResponsibilityAreaIds['area_lead']))));
	        $contactResponsibilityAreaIds['dispatcher'] = array_values(array_unique(array_filter(array_map('intval', $contactResponsibilityAreaIds['dispatcher']))));
	    }
	    $responsibilityPills = static function(array $values): string {
	        if (!$values) { return '<span class="w-muted">keine Zuordnung</span>'; }
	        $html = '';
	        foreach ($values as $value) { $html .= '<span class="w-area-pill">'.e((string)$value).'</span>'; }
	        return $html;
	    };
	    $renderResponsibilityAreaChoices = static function(string $inputName, array $areas, array $selectedAreaIds): string {
	        if (!$areas) { return '<div class="w-empty">Noch keine Bereiche vorhanden.</div>'; }
	        $selectedAreaIds = array_map('intval', $selectedAreaIds);
	        $html = '<div class="w-area-responsibility-choices">';
	        foreach ($areas as $area) {
	            $areaId = (int)($area['id'] ?? 0);
	            if ($areaId <= 0) { continue; }
	            $html .= '<label><input class="uk-checkbox" type="checkbox" name="'.e($inputName).'[]" value="'.$areaId.'"'.(in_array($areaId, $selectedAreaIds, true) ? ' checked' : '').'> <span>'.e((string)($area['name'] ?? '')).'</span></label>';
	        }
	        return $html.'</div>';
	    };

$contactEditorOpen = !empty($contactForm['id']) || ($_GET['new'] ?? '') === 'contact' || ($_GET['open'] ?? '') === 'contact' || ($_GET['error'] ?? '') !== '';
?>
<link rel="stylesheet" href="/assets/admin/contact-settings.css?v=1">
<div class="wc-contact-settings" data-contact-settings>
    <div class="w-actionbar"><p class="w-card-subtitle">Ansprechpartner und ihre Einstellungen zentral pflegen.</p><a class="uk-button uk-button-default" href="/system/settings"><span uk-icon="arrow-left"></span> Zurück zur Übersicht</a></div>
    <nav aria-label="Ansprechpartner-Einstellungen">
        <ul class="uk-tab wc-contact-tabs" data-contact-tabs>
            <li><a id="tab-contacts" href="#contacts" data-contact-tab="contacts"><span uk-icon="users"></span> Ansprechpartner</a></li>
            <li><a id="tab-departments" href="#departments" data-contact-tab="departments"><span uk-icon="mail"></span> Abteilungen &amp; Auftragsmail</a></li>
            <li><a id="tab-areas" href="#areas" data-contact-tab="areas"><span uk-icon="thumbnails"></span> Verantwortlichkeiten</a></li>
            <li><a id="tab-roles" href="#roles" data-contact-tab="roles"><span uk-icon="settings"></span> Rollen</a></li>
        </ul>
    </nav>
    <div id="contacts" data-contact-panel="contacts" aria-labelledby="tab-contacts">
        <?php require __DIR__.'/contact-settings-editor.php'; ?>
        <?php require __DIR__.'/contact-settings-person-responsibilities.php'; ?>
        <details id="contact-list" class="wc-contact-list"<?= $contactEditorOpen ? '' : ' open' ?>>
            <summary>Ansprechpartnerliste</summary>
            <?php require __DIR__.'/contact-settings-list.php'; ?>
        </details>
    </div>
    <section data-contact-panel="departments" aria-labelledby="tab-departments"><?php require __DIR__.'/contact-settings-departments.php'; ?></section>
    <section data-contact-panel="areas" aria-labelledby="tab-areas"><div id="areas"><?php require __DIR__.'/contact-responsibility-matrix.php'; ?></div></section>
    <section data-contact-panel="roles" aria-labelledby="tab-roles"><?php require __DIR__.'/contact-settings-roles.php'; ?></section>
</div>
<script src="/assets/admin/contact-settings-tabs.js?v=2" defer></script>
<script src="/assets/admin/contact-settings-list.js?v=1-system1" defer></script>
<?php page_end(); ?>
