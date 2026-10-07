<?php declare(strict_types=1); $isOrderMail=$contactSection==='order-mail';$failed=$contactFailedPost??[];$failedId=(int)($failed['id']??0); ?>
<div id="departments" class="uk-width-1-1"><div class="w-form-panel">
    <div class="w-actionbar uk-margin-remove"><div><h3 class="w-section-title uk-margin-remove"><?= $isOrderMail?'Auftragsmail je Abteilung':'Abteilungen' ?></h3><p class="w-card-subtitle"><?= $isOrderMail?'Der im Angebot gewählte Disponent bestimmt über seine Abteilung die Auftragsmail dieses Mandanten.':'Gemeinsame Abteilungen für alle Mandanten. Namen, Sortierung und Status gelten global.' ?></p></div></div>
    <div class="uk-overflow-auto uk-margin-small-top"><table class="uk-table uk-table-small uk-table-divider uk-table-middle">
        <thead><tr><th class="uk-width-1-4@m">Abteilung</th><?php if($isOrderMail): ?><th>Auftragsmail</th><?php else: ?><th class="uk-width-1-6@m">Sort.</th><th>Status</th><?php endif; ?><th></th></tr></thead><tbody>
        <?php foreach($departments as $department):
        if($failedId===(int)$department['id']){foreach(['name','sort_order','order_mail_contact_id','version'] as $field)if(is_string($failed[$field]??null))$department[$field]=$failed[$field];if(($failed['action']??'')==='save_department')$department['is_active']=isset($failed['is_active']);}
        ?>
        <tr><td colspan="<?= $isOrderMail?3:4 ?>"><form method="post" class="uk-grid-small uk-flex-middle" uk-grid>
            <?= csrf_field().$contactTenantFields ?><input type="hidden" name="action" value="<?= $isOrderMail?'save_order_mail':'save_department' ?>"><input type="hidden" name="id" value="<?= (int)$department['id'] ?>"><input type="hidden" name="version" value="<?= e($department['version']) ?>">
            <div class="uk-width-1-4@m"><?php if($isOrderMail): ?><strong><?= e($department['name']) ?></strong><?php else: ?><input class="uk-input uk-form-small" name="name" aria-label="Abteilung" value="<?= e($department['name']) ?>" required><?php endif; ?></div>
            <?php if($isOrderMail): ?>
            <div class="uk-width-expand@m"><select class="uk-select uk-form-small" name="order_mail_contact_id" aria-label="<?= e('Auftragsmail für '.$department['name']) ?>"><option value="0">Keine Auftragsmail zugeordnet</option>
                <?php foreach(\App\Services\PersonNameService::forList($orderMailContacts) as $mailContact): ?><option value="<?= (int)$mailContact['id'] ?>"<?= selected((int)($department['order_mail_contact_id']??0),(int)$mailContact['id']) ?>><?= e((\App\Services\PersonNameService::admin($mailContact)?:'Auftragsmail').' · '.$mailContact['email']) ?></option><?php endforeach; ?>
            </select></div>
            <?php else: ?>
            <div class="uk-width-1-6@m"><input class="uk-input uk-form-small" type="number" name="sort_order" aria-label="Sortierung" value="<?= (int)$department['sort_order'] ?>"></div>
            <div class="uk-width-auto@m"><label><input class="uk-checkbox" type="checkbox" name="is_active"<?= checked((bool)$department['is_active']) ?>> aktiv</label></div>
            <?php endif; ?>
            <div class="uk-width-auto@m"><button class="uk-button uk-button-default uk-button-small"><span uk-icon="check"></span> Speichern</button></div>
        </form></td></tr>
        <?php endforeach; ?>
        <?php if(!$departments): ?><tr><td colspan="<?= $isOrderMail?3:4 ?>"><div class="w-empty">Noch keine Abteilung angelegt.</div></td></tr><?php endif; ?>
        </tbody></table></div>
    <?php if(!$isOrderMail): ?>
    <form method="post" class="uk-margin-top">
        <?= csrf_field().$contactTenantFields ?><input type="hidden" name="action" value="save_department"><input type="hidden" name="is_active" value="1">
        <div class="wc-form-grid"><div class="wc-field"><label for="newContactDepartment">Neue Abteilung</label><input id="newContactDepartment" class="uk-input" name="name" value="<?= e($failedId===0&&is_string($failed['name']??null)?$failed['name']:'') ?>" required></div><div class="wc-field"><label for="newContactDepartmentSort">Sort.</label><input id="newContactDepartmentSort" class="uk-input" type="number" name="sort_order" value="<?= $failedId===0?(int)($failed['sort_order']??100):100 ?>"></div></div>
        <div class="w-actions"><button class="uk-button w-primary"><span uk-icon="plus"></span> Anlegen</button></div>
    </form>
    <?php elseif(!$orderMailContacts): ?><div class="uk-alert-warning uk-margin-top" uk-alert>Es gibt noch keinen aktiven Ansprechpartner dieses Mandanten mit der Rolle „Auftragsmail“ und einer E-Mail-Adresse.</div><?php endif; ?>
</div></div>
