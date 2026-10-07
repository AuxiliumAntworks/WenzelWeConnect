<?php if (!empty($tenantAssignmentData)): ?>
<div class="uk-width-1-1">
    <h3>Mandanten</h3>
    <input type="hidden" name="tenant_assignment_expected" value="<?= e($tenantAssignmentData['expected']) ?>">
    <div class="wc-form-grid" data-user-tenant-assignment data-sysadmin="<?= $tenantAssignmentData['sysadmin'] ? '1' : '0' ?>">
        <div class="wc-field">
            <label id="user-allowed-tenants-label">Zulässige Mandanten</label>
            <div role="group" aria-labelledby="user-allowed-tenants-label">
                <?php foreach ($tenantAssignmentData['tenants'] as $tenant): ?>
                    <label class="uk-display-block"><input class="uk-checkbox" type="checkbox" name="allowed_tenants[]" value="<?= (int)$tenant['id'] ?>"<?= in_array((int)$tenant['id'],$tenantAssignmentData['allowed'],true) ? ' checked' : '' ?>> <?= e($tenant['name']) ?></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="wc-field">
            <label for="user-primary-tenant">Hauptmandant</label>
            <div><select class="wc-select" id="user-primary-tenant" name="primary_tenant_id">
                <option value="0">Bitte auswählen</option>
                <?php foreach ($tenantAssignmentData['tenants'] as $tenant): ?>
                    <option value="<?= (int)$tenant['id'] ?>"<?= (int)$tenant['id']===$tenantAssignmentData['primary'] ? ' selected' : '' ?>><?= e($tenant['name']) ?></option>
                <?php endforeach; ?>
            </select></div>
            <div class="w-small w-muted">Wird bei jeder Anmeldung als Arbeitsmandant vorausgewählt.</div>
        </div>
    </div>
    <?php if ($tenantAssignmentData['sysadmin']): ?><p class="w-small w-muted">Der globale Sysadmin hat unabhängig von Einzelzuordnungen Zugriff auf alle freigegebenen Mandanten.</p><?php endif; ?>
    <?php require __DIR__.'/microsoft-assignment.php'; ?>
</div>
<script src="/assets/admin/user-tenant-assignment.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/user-tenant-assignment.js'),0,16) ?>" defer></script>
<?php endif; ?>
