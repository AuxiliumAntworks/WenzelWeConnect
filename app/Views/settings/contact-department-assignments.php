<?php declare(strict_types=1); ?>
<section class="wc-section">
    <div class="wc-section__header"><h3 class="wc-section__heading">Weitere Abteilungen für Disposition &amp; Innendienst</h3></div>
    <div class="wc-section__body">
        <p class="wc-field__help">Die Hauptabteilung bleibt verfügbar. Zusätzlich können je Rolle weitere Abteilungen gewählt werden. Im Angebot wird die verwendete Abteilung ausgewählt. Die entsprechende Rolle muss beim Ansprechpartner aktiviert sein.</p>
        <?php if (!empty($contactDepartmentsReady)): ?>
        <input type="hidden" name="contact_departments_present" value="1">
        <div class="wc-form-grid">
            <?php foreach (\App\Services\ContactDepartmentService::ROLES as $departmentRole => $departmentRoleLabel): ?>
            <fieldset class="uk-fieldset wc-field"><legend><?= e($departmentRoleLabel) ?></legend>
                <?php foreach ($activeDepartments as $department): ?>
                <label class="uk-display-block"><input class="uk-checkbox" type="checkbox" name="contact_departments[<?= e($departmentRole) ?>][]" value="<?= (int)$department['id'] ?>"<?= in_array((int)$department['id'], $contactDepartmentAssignments[$departmentRole] ?? [], true) ? ' checked' : '' ?>> <?= e($department['name']) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <?php endforeach; ?>
        </div>
        <?php else: ?><p class="w-muted">Für zusätzliche Abteilungen ist Migration 352 erforderlich.</p><?php endif; ?>
    </div>
</section>
