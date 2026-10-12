<?php declare(strict_types=1);
$hierarchy=$responsibilityMatrix['hierarchy'];
$departmentEditor=null;$contactQuery=$contactQuery??$_GET;
if (($contactQuery['edit']??'')==='department_assignment') foreach ($hierarchy['rows'] as $row) if ((int)$row['department']['id']===(int)($contactQuery['id']??0)) $departmentEditor=$row;
$leaderSelect=static function(int $selectedId) use ($hierarchy): string {
    $html='<label class="wc-leader-choice"><span class="uk-hidden-visually">Bereichsleitung (optional)</span><select class="uk-select" name="lead_contact_ids[]"><option value="">Keine Bereichsleitung</option>';
    foreach ($hierarchy['people'] as $person) $html.='<option data-email="'.e((string)($person['email']??'')).'" data-phone="'.e((string)($person['phone']??'')).'" data-position="'.e((string)($person['function_title']??$person['role_title']??'')).'" value="'.(int)$person['id'].'"'.($selectedId===(int)$person['id']?' selected':'').'>'.e(\App\Services\PersonNameService::admin($person)).'</option>';
    return $html.'</select><button type="button" class="uk-button uk-button-default uk-button-small" data-remove-leader hidden aria-label="Bereichsleitung entfernen">Entfernen</button></label>';
};
?>
<link rel="stylesheet" href="/assets/admin/contact-responsibility-matrix.css?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/contact-responsibility-matrix.css'),0,12)) ?>">
<section class="w-responsibility-matrix">
    <div class="w-actionbar"><div><h3 class="w-section-title">Bereich → Abteilung → Bereichsleitung</h3><p class="w-card-subtitle">Jede Abteilung gehört zu einem Bereich. Die Bereichsleitung wird einmal je Abteilung festgelegt.</p></div><a class="uk-button uk-button-default uk-button-small" href="/system/settings/departments">Abteilung anlegen</a></div>
    <?php if (!$hierarchy['ready']): ?><div class="uk-alert-warning" uk-alert>Für die neue Zuordnung sind die Migrationen 323 und 324 erforderlich. Bestehende Zuordnungen bleiben bis zur Pflege erhalten.</div><?php endif; ?>
    <?php if ($departmentEditor && $hierarchy['ready'] && !empty($departmentEditor['department']['is_active'])): ?>
        <section id="department-assignment-editor" class="wc-section">
            <div class="wc-section__header"><h4 class="wc-section__heading">Zuordnung bearbeiten</h4></div>
            <form method="post" action="/system/settings/responsibilities<?= e($contactTenantSuffix) ?>" class="wc-section__body wc-department-assignment">
                <?= csrf_field().$contactTenantFields ?><input type="hidden" name="action" value="save_department_responsibility"><input type="hidden" name="department_id" value="<?= (int)$departmentEditor['department']['id'] ?>"><input type="hidden" name="version" value="<?= e($departmentEditor['version']) ?>">
                <div class="wc-form-grid">
                    <div class="wc-field wc-form-grid__third"><label for="departmentArea">Bereich</label><select class="uk-select" id="departmentArea" name="area_id" required><option value="">Bereich wählen</option><?php foreach ($hierarchy['areas'] as $area): if (empty($area['is_active'])) continue; ?><option value="<?= (int)$area['id'] ?>"<?= (int)$area['id']===$departmentEditor['area_id']?' selected':'' ?>><?= e($area['name']) ?></option><?php endforeach; ?></select></div>
                    <div class="wc-field wc-form-grid__third"><label for="assignedDepartment">Abteilung</label><input class="uk-input" id="assignedDepartment" value="<?= e($departmentEditor['department']['name']) ?>" readonly></div>
                    <div class="wc-field wc-form-grid__third"><div class="wc-company-picker__label" data-leader-heading>Bereichsleitung (optional)</div><div data-leader-choices><?php foreach ($departmentEditor['leaders'] ?: [['contact_id'=>0]] as $leader) echo $leaderSelect((int)$leader['contact_id']); ?></div><div><button type="button" class="uk-button uk-button-default uk-button-small" data-add-leader hidden>Weitere Bereichsleitung</button></div></div>
                </div>
                <p class="w-small w-muted">Eine Person kann mehrere Abteilungen leiten. Ohne Bereichsleitung erfolgt kein Andruck.</p>
                <?php if ($departmentEditor['legacy_leaders'] && $departmentEditor['leaders']): ?><p class="w-small w-muted">Die angezeigte Leitung stammt aus bisherigen Zuordnungen. Bitte vor dem Speichern prüfen.</p><?php endif; ?>
                <div class="w-actions"><a class="uk-button uk-button-default" href="/system/settings/responsibilities<?= e($contactTenantSuffix) ?>#areas">Schließen</a><button class="uk-button w-primary" type="submit">Zuordnung speichern</button></div>
            </form>
        </section>
    <?php endif; ?>
    <?php if (in_array(0,array_column($hierarchy['rows'],'area_id'),true)): ?><p class="w-small w-muted">Bei bislang ungepflegten Abteilungen gelten die bisherigen Mitarbeiter-Zuordnungen bis zur ersten Speicherung.</p><?php endif; ?>
    <div class="wc-hierarchy-search"><label for="departmentSearch">Abteilung oder Person suchen</label><input class="uk-input" id="departmentSearch" type="search" placeholder="Name eingeben" data-department-search></div>
    <div class="wc-hierarchy-table-wrap">
        <table class="uk-table uk-table-small uk-table-divider wc-hierarchy-table">
            <thead><tr><th>Bereich</th><th>Abteilung</th><th>Bereichsleitung</th><th>Disponenten</th><th>Innendienst</th><th class="wc-hierarchy-actions">Aktion</th></tr></thead>
            <tbody>
            <?php foreach ($hierarchy['rows'] as $row): ?>
                <tr data-department-row>
                    <td data-label="Bereich"><?= e($row['area_name']) ?></td>
                    <td data-label="Abteilung"><strong><?= e($row['department']['name']) ?></strong><?php if (empty($row['department']['is_active'])): ?><span class="w-small w-muted"> · inaktiv</span><?php endif; ?></td>
                    <?php foreach (['leaders'=>'Bereichsleitung','dispatchers'=>'Disponenten','processors'=>'Innendienst'] as $key=>$label): ?>
                        <td data-label="<?= $label ?>"><?php if (!$row[$key]): ?><span class="w-muted"><?= $key==='leaders'?'Nicht zugeordnet – kein Andruck':'Keine Zuordnung in dieser Abteilung' ?></span><?php endif; ?><?php foreach ($row[$key] as $person): ?><div><a href="/system/settings/contacts?<?= e($contactTenantQuery) ?>edit=contact&amp;id=<?= (int)$person['contact_id'] ?>#contact-editor" target="_blank" rel="noopener"><?= e(\App\Services\PersonNameService::admin($person)) ?></a></div><?php endforeach; ?></td>
                    <?php endforeach; ?>
                    <td class="wc-hierarchy-actions" data-label="Aktion" data-row-actions><?php if ($hierarchy['ready'] && !empty($row['department']['is_active'])): ?><a class="uk-button uk-button-default uk-button-small" href="/system/settings/responsibilities?<?= e($contactTenantQuery) ?>edit=department_assignment&amp;id=<?= (int)$row['department']['id'] ?>#department-assignment-editor" title="Bearbeiten" aria-label="<?= e($row['department']['name']) ?> bearbeiten"><?php require dirname(__DIR__).'/shared/icons/pencil.php'; ?></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (!$hierarchy['rows']): ?><p class="w-muted">Noch keine Abteilungen angelegt.</p><?php endif; ?>
        <p class="w-muted" data-department-empty hidden>Keine passende Abteilung gefunden.</p>
    </div>
    <p class="w-small w-muted">Disponenten und Innendienst werden anhand der Hauptabteilung und ihrer zusätzlichen Abteilungszuordnungen angezeigt. Zur Änderung den Namen öffnen.</p>
    <details class="wc-area-maintenance"<?= !empty($editArea)?' open':'' ?>><summary>Bereiche verwalten</summary>
        <form method="post" class="wc-form-grid">
            <?= csrf_field().$contactTenantFields ?><input type="hidden" name="action" value="save_area"><input type="hidden" name="area_metadata_only" value="1"><input type="hidden" name="id" value="<?= (int)$areaForm['id'] ?>">
            <div class="wc-field"><label for="areaName">Bereich</label><input class="uk-input" id="areaName" name="name" value="<?= e($areaForm['name']) ?>" required></div>
            <div class="wc-field"><label for="areaSort">Sortierung</label><input class="uk-input" id="areaSort" name="sort_order" type="number" value="<?= (int)$areaForm['sort_order'] ?>"></div>
            <div><label><input class="uk-checkbox" name="is_active" type="checkbox"<?= !empty($areaForm['is_active'])?' checked':'' ?>> aktiv</label></div>
            <div class="w-actions"><button class="uk-button uk-button-default" type="submit"><?= !empty($editArea)?'Bereich speichern':'Bereich anlegen' ?></button><?php if (!empty($editArea)): ?><a href="/system/settings/responsibilities<?= e($contactTenantSuffix) ?>#areas">Neuer Bereich</a><?php endif; ?></div>
        </form>
        <div class="wc-area-links"><?php foreach ($hierarchy['areas'] as $area): ?><a href="/system/settings/responsibilities?<?= e($contactTenantQuery) ?>edit=area&amp;id=<?= (int)$area['id'] ?>#areas"><?= e($area['name']) ?><?= empty($area['is_active'])?' (inaktiv)':'' ?></a><?php endforeach; ?></div>
    </details>
</section>
<script src="/assets/admin/department-responsibility.js?v=<?= e(substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/department-responsibility.js'),0,12)) ?>" defer></script>
