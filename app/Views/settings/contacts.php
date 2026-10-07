<?php

$contactSection = $contactSection ?? 'contacts';
$contactTenantFields = $contactTenantFields ?? '';
$contactTenantQuery = isset($contactTenant) ? 'tenant='.(int)$contactTenant.'&' : '';
$contactTenantSuffix = isset($contactTenant) ? '?tenant='.(int)$contactTenant : '';

$contactPages = ['contacts'=>'Ansprechpartner', 'order-mail'=>'Auftragsmail', 'departments'=>'Abteilungen', 'responsibilities'=>'Verantwortlichkeiten', 'contact-roles'=>'Rollen'];
page_start($contactPages[$contactSection], 'Kontaktdaten und Zuständigkeiten zentral pflegen.'); alert_saved(); if(!empty($_SESSION['contact_save_error'])){ echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gespeichert werden.</strong><br>'.e((string)$_SESSION['contact_save_error']).'</div>'; unset($_SESSION['contact_save_error']); } if(!empty($_SESSION['contact_upload_error'])){ echo '<div class="uk-alert-danger" uk-alert>'.e((string)$_SESSION['contact_upload_error']).'</div>'; unset($_SESSION['contact_upload_error']); } if(!empty($_SESSION['contact_delete_error'])){ echo '<div class="uk-alert-danger" uk-alert><strong>Ansprechpartner konnte nicht gelöscht werden.</strong><br>'.e((string)$_SESSION['contact_delete_error']).'</div>'; unset($_SESSION['contact_delete_error']); } if(!empty($_SESSION['contact_delete_notice'])){ echo '<div class="uk-alert-success" uk-alert>'.e((string)$_SESSION['contact_delete_notice']).'</div>'; unset($_SESSION['contact_delete_notice']); }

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

$contactEditorOpen = $contactEditorOpen ?? (!empty($contactForm['id']) || ($_GET['new'] ?? '') === 'contact' || ($_GET['open'] ?? '') === 'contact' || ($_GET['error'] ?? '') !== '');
?>
<link rel="stylesheet" href="/assets/admin/contact-settings.css?v=3">
<?php if (!empty($contactError)): ?><div class="uk-alert-danger" role="alert"><?= e($contactError) ?></div><?php endif; ?>
<?php if (isset($contactTenant) && in_array($contactSection,['contacts','responsibilities','order-mail'],true)): ?>
<nav class="wc-tabs wc-tenant-switcher uk-margin-bottom" aria-label="Mandant auswählen">
    <?php foreach ($contactTenants as $item): ?><a class="wc-tabs__item" href="<?= e('/system/settings/'.$contactSection.'?tenant='.(int)$item['id']) ?>"<?= (int)$item['id']===$contactTenant?' aria-current="page"':'' ?>><?= e($item['name']) ?></a><?php endforeach; ?>
</nav>
<?php endif; ?>
<div class="wc-contact-settings" data-contact-settings>
    <div class="w-actionbar"><p class="w-card-subtitle">Ansprechpartner und ihre Einstellungen zentral pflegen.</p><a class="uk-button uk-button-default" href="/system/settings"><span uk-icon="arrow-left"></span> Zurück zur Übersicht</a></div>
    <nav class="wc-tabs uk-margin-bottom" aria-label="Kontaktdaten">
        <?php foreach ($contactPages as $slug=>$label): ?>
            <a class="wc-tabs__item" href="/system/settings/<?= e($slug.$contactTenantSuffix) ?>"<?= $slug===$contactSection?' aria-current="page"':'' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($contactSection === 'contacts'): ?>
    <div id="contacts" data-contact-panel="contacts">
        <?php require __DIR__.'/contact-settings-editor.php'; ?>
        <?php require __DIR__.'/contact-settings-person-responsibilities.php'; ?>
        <details id="contact-list" class="wc-contact-list wc-accordion"<?= $contactEditorOpen ? '' : ' open' ?>>
            <summary class="wc-accordion__summary"><span class="wc-accordion__icon" uk-icon="users" aria-hidden="true"></span><span class="wc-accordion__title">Ansprechpartnerliste</span><span class="wc-accordion__chevron" uk-icon="chevron-down" aria-hidden="true"></span></summary>
            <div class="wc-accordion__body">
            <?php require __DIR__.'/contact-settings-list.php'; ?>
            </div>
        </details>
    </div>
    <?php elseif (in_array($contactSection, ['departments', 'order-mail'], true)): ?>
        <?php require __DIR__.'/contact-settings-departments.php'; ?>
    <?php elseif ($contactSection === 'responsibilities'): ?>
        <div id="areas"><?php require __DIR__.'/contact-responsibility-matrix.php'; ?></div>
    <?php elseif ($contactSection === 'contact-roles'): ?>
        <?php require __DIR__.'/contact-settings-roles.php'; ?>
    <?php endif; ?>
</div>
<script src="/assets/admin/contact-settings-tabs.js?v=4" defer></script>
<script src="/assets/admin/contact-settings-list.js?v=1-system1" defer></script>
<link rel="stylesheet" href="/assets/admin/company-picker.css">
<script src="/assets/admin/company-picker.js" defer></script>
<?php page_end(); ?>
