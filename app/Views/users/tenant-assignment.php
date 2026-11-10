<?php if (!empty($tenantAssignmentData)): ?>
<?php
// Decision 09.11.2026: exactly one tenant per user and the role in that tenant (shared wc-form-grid, two columns).
$assignmentTenant=(int)($tenantAssignmentData['tenant']??0);
$assignmentRole=(int)($tenantAssignmentData['role']??0);
$assignmentRoles=(array)($tenantAssignmentData['roles']??[]);
?>
<div class="uk-width-1-1">
    <h3>Mandant</h3>
    <input type="hidden" name="tenant_assignment_expected" value="<?= e($tenantAssignmentData['expected']) ?>">
    <input type="hidden" name="tenant_role_expected" value="<?= e((string)($tenantAssignmentData['role_expected']??'')) ?>">
    <?php if (!empty($tenantAssignmentData['others'])): ?>
        <div class="wc-alert wc-alert--warning" role="status">Bisher zusätzlich zugeordnet: <?= e(implode(', ',$tenantAssignmentData['others'])) ?>. Beim Speichern bleibt nur der gewählte Mandant aktiv.</div>
    <?php endif; ?>
    <div class="wc-form-grid" data-user-tenant-assignment data-sysadmin="<?= $tenantAssignmentData['sysadmin'] ? '1' : '0' ?>">
        <div class="wc-field">
            <label for="user-tenant">Mandant <span aria-hidden="true">*</span></label>
            <div><select class="wc-select" id="user-tenant" name="tenant_id" aria-required="true" aria-describedby="user-tenant-error">
                <option value="">Bitte auswählen</option>
                <?php foreach ($tenantAssignmentData['tenants'] as $tenant): ?>
                    <option value="<?= (int)$tenant['id'] ?>"<?= (int)$tenant['id']===$assignmentTenant ? ' selected' : '' ?>><?= e($tenant['name']) ?></option>
                <?php endforeach; ?>
            </select></div>
            <p class="wc-field__error" id="user-tenant-error" data-user-tenant-error hidden></p>
        </div>
        <?php if (!$tenantAssignmentData['sysadmin']): ?>
        <div class="wc-field">
            <label for="user-tenant-role">Rolle im Mandanten <span aria-hidden="true">*</span></label>
            <div><select class="wc-select" id="user-tenant-role" name="tenant_role_id" aria-required="true" aria-describedby="user-tenant-role-error">
                <option value="">Bitte auswählen</option>
                <?php foreach ($tenantAssignmentData['tenants'] as $tenant): $tenantRoles=$assignmentRoles[(int)$tenant['id']]??[]; if (!$tenantRoles) continue; ?>
                    <optgroup label="<?= e($tenant['name']) ?>" data-tenant-roles="<?= (int)$tenant['id'] ?>">
                        <?php foreach ($tenantRoles as $tenantRole): ?>
                            <option value="<?= (int)$tenantRole['id'] ?>"<?= (int)$tenantRole['id']===$assignmentRole ? ' selected' : '' ?>><?= e($tenantRole['name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endforeach; ?>
            </select></div>
            <p class="wc-field__error" id="user-tenant-role-error" data-user-tenant-error hidden></p>
        </div>
        <?php endif; ?>
        <?php if (!empty($tenantAssignmentData['microsoftLogin'])): $microsoftLogin=$tenantAssignmentData['microsoftLogin']; $microsoftLoginError=(string)$microsoftLogin['error']; ?>
        <?php // Microsoft-Anmeldekonto (09.11.2026): nur für aktive Sysadmins; leer = Anmeldung mit der E-Mail-Adresse des Benutzers. ?>
        <div class="wc-field<?= $microsoftLoginError!=='' ? ' wc-field--error' : '' ?>">
            <label for="user-microsoft-login">Microsoft-Anmeldekonto</label>
            <div>
                <input type="hidden" name="microsoft_login_account_expected" value="<?= e((string)$microsoftLogin['expected']) ?>">
                <input class="wc-input" type="email" id="user-microsoft-login" name="microsoft_login_account" value="<?= e((string)$microsoftLogin['value']) ?>" maxlength="190" autocomplete="off" spellcheck="false" aria-describedby="<?= $microsoftLoginError!=='' ? 'user-microsoft-login-error' : 'user-microsoft-login-help' ?>"<?= $microsoftLoginError!=='' ? ' aria-invalid="true"' : '' ?>>
            </div>
            <?php if ($microsoftLoginError!==''): ?>
                <p class="wc-field__error" id="user-microsoft-login-error"><?= e($microsoftLoginError) ?></p>
            <?php else: ?>
                <p class="wc-field__help" id="user-microsoft-login-help">Leer: Anmeldung mit der E-Mail-Adresse des Benutzers.</p>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php if ($tenantAssignmentData['sysadmin']): ?><p class="w-small w-muted">Der globale Sysadmin hat unabhängig von Einzelzuordnungen Zugriff auf alle freigegebenen Mandanten; der Mandant ist sein Startmandant.</p><?php endif; ?>
    <?php require __DIR__.'/microsoft-assignment.php'; ?>
</div>
<script src="/assets/admin/user-tenant-assignment.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/user-tenant-assignment.js'),0,16) ?>" defer></script>
<?php endif; ?>
