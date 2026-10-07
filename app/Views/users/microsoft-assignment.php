<?php if (!empty($microsoftAssignmentData)): ?>
<h3>Microsoft-Zuordnung</h3>
<p class="w-small w-muted">Je Mandant das verbundene Microsoft-Konto auswählen. Echte Termine werden dem WeConnect-Kalender, übrige Leads und Wiedervorlagen dem WeLead-Kalender zugeordnet. Das gewählte Postfach gilt für Kalender und Mailimport und darf nur einem Mandanten gehören. Beim Laden werden fehlende Mandantenkalender in diesem Postfach angelegt.</p>
<input type="hidden" name="microsoft_assignment_expected" value="<?= e($microsoftAssignmentData['expected']) ?>">
<div data-user-microsoft-assignment data-user-id="<?= (int)$microsoftAssignmentData['user'] ?>" data-catalog-url="/system/users/microsoft-assignment-catalog">
<?php foreach ($tenantAssignmentData['tenants'] as $tenant):
    $tenantId=(int)$tenant['id'];
    $choice=$microsoftAssignmentData['selection'][$tenantId]??[];
    $oldRows=array_filter($microsoftAssignmentData['rows'],static fn(array $row):bool=>(int)$row['tenant_id']===$tenantId);
    $show=$tenantAssignmentData['sysadmin'] || in_array($tenantId,$tenantAssignmentData['allowed'],true) || !empty($choice);
    $prefix='microsoft_assignment['.$tenantId.']';
?>
<details class="wc-accordion" data-microsoft-tenant="<?= $tenantId ?>" data-has-binding="<?= $choice?'1':'0' ?>"<?= $show?'':' hidden' ?> open>
    <summary class="wc-accordion__summary">
        <span class="wc-accordion__icon" uk-icon="icon: calendar" aria-hidden="true"></span>
        <span class="wc-accordion__title"><?= e($tenant['name']) ?></span>
        <span class="wc-accordion__chevron" uk-icon="icon: chevron-down" aria-hidden="true"></span>
    </summary>
    <div class="wc-accordion__body">
        <div class="wc-form-grid">
            <div class="wc-field">
                <label for="microsoft-connection-<?= $tenantId ?>">Microsoft-Konto</label>
                <div><select class="wc-select" id="microsoft-connection-<?= $tenantId ?>" name="<?= e($prefix) ?>[connection_id]" data-microsoft-connection>
                    <option value="0">Keine Zuordnung</option>
                    <?php if(!empty($choice['connection_id']) && !in_array((int)$choice['connection_id'],array_map(static fn(array $row):int=>(int)$row['id'],$microsoftAssignmentData['connections']),true)): ?>
                    <option value="<?= (int)$choice['connection_id'] ?>" selected>Bisheriges Konto (nicht verfügbar)</option>
                    <?php endif; ?>
                    <?php foreach($microsoftAssignmentData['connections'] as $connection): ?>
                    <option value="<?= (int)$connection['id'] ?>"<?= (int)($choice['connection_id']??0)===(int)$connection['id']?' selected':'' ?>><?= e($connection['display_name'].' · '.$connection['microsoft_email'].($connection['connection_status']==='connected'?'':' (nicht verbunden)')) ?></option>
                    <?php endforeach; ?>
                </select></div>
            </div>
            <?php foreach (['mailbox'=>'Postfach für Kalender und Mailimport','appointments'=>'Termine – WeConnect','leads'=>'Übrige Leads – WeLead'] as $kind=>$label):
                $value=(string)($choice[$kind]??'');$name='';
                foreach ($oldRows as $old) if($old['source_kind']===$kind && ($kind==='mailbox'?(string)$old['mailbox_id']:(string)$old['source_id'])===$value)$name=$old['source_name'];
            ?>
            <div class="wc-field">
                <label for="microsoft-<?= e($kind) ?>-<?= $tenantId ?>"><?= e($label) ?></label>
                <div><select class="wc-select" id="microsoft-<?= e($kind) ?>-<?= $tenantId ?>" name="<?= e($prefix) ?>[<?= e($kind) ?>]" data-microsoft-source="<?= e($kind) ?>" data-needs-load="<?= $value!==''&&$name===''?'1':'0' ?>">
                    <option value=""><?= 'Bitte auswählen' ?></option>
                    <?php if($value!==''): ?><option value="<?= e($value) ?>" selected><?= e($name?:'Auswahl erneut laden') ?></option><?php endif; ?>
                </select></div>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="wc-field__error" data-microsoft-error role="status" hidden></p>
        <button type="button" class="uk-button uk-button-default uk-button-small" data-microsoft-refresh>Kalender und Postfächer laden</button>
    </div>
</details>
<?php endforeach; ?>
</div>
<script src="/assets/admin/user-microsoft-assignment.js?v=<?= substr(hash_file('sha256',dirname(__DIR__,3).'/public/assets/admin/user-microsoft-assignment.js'),0,16) ?>" defer></script>
<?php elseif (!empty($tenantAssignmentData) && empty($id)): ?>
<p class="w-small w-muted">Microsoft-Konten und Kalender können nach dem Anlegen des Benutzers zugeordnet werden.</p>
<?php endif; ?>
